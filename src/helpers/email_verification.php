<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mailer.php';

const EMAIL_TOKEN_TTL_MINUTES = 1440; // 24 ur
const EMAIL_RESEND_COOLDOWN_MINUTES = 1; // 60 sekund med ponovnimi pošiljanji

function email_verification_build_url(string $rawToken): string
{
    $appUrl = rtrim(mailer_env('APP_URL'), '/');
    if ($appUrl === '') {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $appUrl = 'https://' . $host;
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $pos = strpos($script, '/public/');
        if ($pos !== false) {
            $appUrl .= substr($script, 0, $pos + 7);
        }
    }

    return $appUrl . '/auth/potrdi-email.php?zeton=' . urlencode($rawToken);
}

/**
 * Ustvari nov potrditveni žeton, ga shrani kot SHA-256 v potrditveni_zeton in pošlje e-mail.
 *
 * @return array{ok: bool, error: ?string}
 */
function email_verification_issue_and_send(PDO $pdo, int $userId, string $email, string $ime): array
{
    if ($userId <= 0) {
        return ['ok' => false, 'error' => 'Neveljaven uporabnik.'];
    }

    $rawToken = bin2hex(random_bytes(32)); // 64 hex znakov za povezavo
    $tokenHash = hash('sha256', $rawToken); // 64 malih hex znakov za bazo

    $pdo->beginTransaction();
    try {
        // Med zahtevo za pošiljanje in izdajo žetona se naslov lahko spremeni.
        $racun = $pdo->prepare('SELECT email FROM uporabnik WHERE id_uporabnika = ? FOR UPDATE');
        $racun->execute([$userId]);
        $trenutniEmail = $racun->fetchColumn();
        if (!$trenutniEmail || strcasecmp($trenutniEmail, trim($email)) !== 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Preverite trenutni e-poštni naslov računa.'];
        }
        // Razveljavi morebitne prejšnje neuporabljene žetone istega uporabnika
        $invalidate = $pdo->prepare(
            'UPDATE potrditveni_zeton
             SET uporabljen = 1
             WHERE id_uporabnika = :id_uporabnika
               AND uporabljen = 0'
        );
        $invalidate->execute([':id_uporabnika' => $userId]);

        $insert = $pdo->prepare(
            'INSERT INTO potrditveni_zeton (id_uporabnika, zeton, potece_ob, uporabljen)
             VALUES (:id_uporabnika, :zeton, DATE_ADD(NOW(), INTERVAL ' . EMAIL_TOKEN_TTL_MINUTES . ' MINUTE), 0)'
        );
        $insert->execute([
            ':id_uporabnika' => $userId,
            ':zeton' => $tokenHash,
        ]);
        $tokenId = (int) $pdo->lastInsertId();

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $verifyUrl = email_verification_build_url($rawToken);
    $safeName = e(trim($ime) !== '' ? $ime : 'stranka');
    $safeUrl = e($verifyUrl);

    $subject = 'Potrditev e-poštnega naslova – TMG power';

    $textBody = "Pozdravljeni {$ime},\n\n"
        . "hvala za registracijo v spletni trgovini TMG power.\n"
        . "Za potrditev vašega e-poštnega naslova odprite spodnjo povezavo (velja 24 ur):\n\n"
        . "{$verifyUrl}\n\n"
        . "Če registracije niste opravili vi, lahko to sporočilo prezrete.\n\n"
        . "Lep pozdrav,\nEkipa TMG power";

    $htmlBody = <<<HTML
<!DOCTYPE html>
<html lang="sl">
<head><meta charset="UTF-8"></head>
<body style="font-family: Arial, sans-serif; color: #1e293b; line-height: 1.5; margin: 0; padding: 24px; background: #f8fafc;">
  <div style="max-width: 520px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 24px;">
    <h2 style="margin-top: 0; color: #0f172a;">Potrditev e-poštnega naslova</h2>
    <p>Pozdravljeni {$safeName},</p>
    <p>hvala za registracijo v spletni trgovini <strong>TMG power</strong>. Za aktivacijo prijave potrdite svoj e-poštni naslov s klikom na spodnji gumb:</p>
    <p style="margin: 24px 0;">
      <a href="{$safeUrl}" style="display: inline-block; background: #1d4ed8; color: #ffffff; text-decoration: none; padding: 12px 22px; border-radius: 6px; font-weight: 600;">
        Potrdi e-poštni naslov
      </a>
    </p>
    <p style="font-size: 13px; color: #475569;">Povezava je veljavna <strong>24 ur</strong>. Če gumb ne deluje, kopirajte naslov v brskalnik:<br>
      <a href="{$safeUrl}" style="color: #1d4ed8; word-break: break-all;">{$safeUrl}</a>
    </p>
    <p style="font-size: 12px; color: #64748b; margin-bottom: 0;">Če registracije niste opravili vi, lahko to sporočilo prezrete.</p>
  </div>
</body>
</html>
HTML;

    $sent = smtp_send_mail($email, $subject, $htmlBody, $textBody);
    if (!$sent['ok']) {
        // Označi neposlan žeton kot uporabljen, da ne blokira takojšnjega ponovnega poskusa
        $markUsed = $pdo->prepare('UPDATE potrditveni_zeton SET uporabljen = 1 WHERE id_zetona = :id');
        $markUsed->execute([':id' => $tokenId]);
        return $sent;
    }

    return ['ok' => true, 'error' => null];
}

/**
 * Potrdi žeton in nastavi email_potrjen = 1 v eni transakciji.
 *
 * @return array{ok: bool, error: ?string}
 */
function email_verification_confirm_token(PDO $pdo, string $rawToken): array
{
    $rawToken = strtolower(trim($rawToken));
    if (preg_match('/\A[0-9a-f]{64}\z/', $rawToken) !== 1) {
        return ['ok' => false, 'error' => 'Potrditvena povezava ni veljavna.'];
    }

    $tokenHash = hash('sha256', $rawToken);

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT z.id_zetona, z.id_uporabnika, z.uporabljen,
                    (z.potece_ob >= NOW()) AS je_veljaven,
                    u.aktiven
             FROM potrditveni_zeton z
             JOIN uporabnik u ON u.id_uporabnika = z.id_uporabnika
             WHERE z.zeton = :zeton
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute([':zeton' => $tokenHash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Potrditvena povezava ni veljavna.'];
        }

        if ((int) $row['uporabljen'] === 1) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Ta potrditvena povezava je bila že uporabljena ali razveljavljena.'];
        }

        if ((int) $row['je_veljaven'] !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Potrditvena povezava je potekla. Zahtevajte novo povezavo.'];
        }

        if ((int) $row['aktiven'] !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Uporabniški račun ni aktiven.'];
        }

        $userId = (int) $row['id_uporabnika'];

        $markTokens = $pdo->prepare(
            'UPDATE potrditveni_zeton
             SET uporabljen = 1
             WHERE id_uporabnika = :id_uporabnika
               AND uporabljen = 0'
        );
        $markTokens->execute([':id_uporabnika' => $userId]);

        $markUser = $pdo->prepare(
            'UPDATE uporabnik
             SET email_potrjen = 1
             WHERE id_uporabnika = :id_uporabnika'
        );
        $markUser->execute([':id_uporabnika' => $userId]);

        $pdo->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Ponovno pošlje potrditveni e-mail (brez razkrivanja obstoja računa).
 *
 * @return array{ok: bool, error: ?string}
 */
function email_verification_resend_for_email(PDO $pdo, string $email): array
{
    $email = trim(mb_strtolower($email, 'UTF-8'));
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return ['ok' => false, 'error' => 'Vnesite veljaven e-poštni naslov.'];
    }

    $stmt = $pdo->prepare(
        'SELECT id_uporabnika, ime, email, id_vloge, email_potrjen, aktiven
         FROM uporabnik
         WHERE email = :email
         LIMIT 1'
    );
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    // Zaščita pred naštevanjem računov: ne razkrivamo, ali e-naslov obstaja ali je že potrjen
    if (
        !$user ||
        (int) $user['id_vloge'] !== ROLE_STRANKA ||
        (int) $user['aktiven'] !== 1 ||
        (int) $user['email_potrjen'] === 1
    ) {
        return ['ok' => true, 'error' => null];
    }

    $userId = (int) $user['id_uporabnika'];

    // Omeji ponovno pošiljanje na 1x na minuto
    $cooldownMinutes = EMAIL_TOKEN_TTL_MINUTES - EMAIL_RESEND_COOLDOWN_MINUTES;
    $check = $pdo->prepare(
        'SELECT 1
         FROM potrditveni_zeton
         WHERE id_uporabnika = :id_uporabnika
           AND uporabljen = 0
           AND potece_ob > DATE_ADD(NOW(), INTERVAL ' . $cooldownMinutes . ' MINUTE)
         LIMIT 1'
    );
    $check->execute([':id_uporabnika' => $userId]);
    if ($check->fetchColumn()) {
        return ['ok' => true, 'error' => null];
    }

    return email_verification_issue_and_send($pdo, $userId, (string) $user['email'], (string) $user['ime']);
}
