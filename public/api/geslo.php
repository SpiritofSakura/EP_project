<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/api.php';
require_once __DIR__ . '/../../src/helpers/auth.php';

zahtevaj_post();

$pdo = db();

try {
    $user = current_user($pdo);
} catch (PDOException $e) {
    error_log('API – geslo (seja): ' . $e->getMessage());
    poslji_json(['napaka' => 'Stanja prijave trenutno ni mogoče preveriti.'], 500);
}

if ($user === null || (int) $user['id_vloge'] !== ROLE_STRANKA) {
    poslji_json(['napaka' => 'Za spremembo gesla se morate prijaviti kot stranka.'], 401);
}

$telo = preberi_json_telo();
$trenutno = (string) ($telo['trenutno_geslo'] ?? '');
$novo = (string) ($telo['novo_geslo'] ?? '');
$potrdi = (string) ($telo['potrdi_geslo'] ?? '');

if ($trenutno === '') {
    poslji_json(['napaka' => 'Vnesite trenutno geslo.'], 400);
}
if (mb_strlen($novo, 'UTF-8') < 8) {
    poslji_json(['napaka' => 'Novo geslo mora imeti vsaj 8 znakov.'], 400);
}
if (strlen($novo) > 72) {
    poslji_json(['napaka' => 'Novo geslo sme imeti največ 72 bajtov.'], 400);
}
if ($novo !== $potrdi) {
    poslji_json(['napaka' => 'Novo geslo in potrditev gesla se ne ujemata.'], 400);
}
if ($trenutno === $novo) {
    poslji_json(['napaka' => 'Novo geslo mora biti drugačno od trenutnega.'], 400);
}

$userId = (int) $user['id_uporabnika'];

try {
    $stmt = $pdo->prepare('SELECT geslo_hash FROM uporabnik WHERE id_uporabnika = :id LIMIT 1');
    $stmt->execute([':id' => $userId]);
    $hash = $stmt->fetchColumn();

    if (!is_string($hash) || !password_verify($trenutno, $hash)) {
        poslji_json(['napaka' => 'Trenutno geslo ni pravilno.'], 400);
    }

    $upd = $pdo->prepare('UPDATE uporabnik SET geslo_hash = :hash WHERE id_uporabnika = :id');
    $upd->execute([
        ':hash' => hash_password($novo),
        ':id' => $userId,
    ]);

    session_regenerate_id(true);

    poslji_json([
        'ok' => true,
        'sporocilo' => 'Geslo je bilo uspešno spremenjeno.',
    ]);
} catch (PDOException $e) {
    error_log('API – geslo (POST): ' . $e->getMessage());
    poslji_json(['napaka' => 'Gesla trenutno ni mogoče spremeniti.'], 500);
}
