<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/api.php';
require_once __DIR__ . '/../../src/helpers/auth.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    poslji_json(['napaka' => 'Dovoljeni sta samo metodi GET in POST.'], 405);
}

$pdo = db();

try {
    $user = current_user($pdo);
} catch (PDOException $e) {
    error_log('API – profil (seja): ' . $e->getMessage());
    poslji_json(['napaka' => 'Stanja prijave trenutno ni mogoče preveriti.'], 500);
}

if ($user === null || (int) $user['id_vloge'] !== ROLE_STRANKA) {
    poslji_json(['napaka' => 'Za dostop do profila se morate prijaviti kot stranka.'], 401);
}

$userId = (int) $user['id_uporabnika'];

$naloziProfil = static function (PDO $pdo, int $uid): ?array {
    $stmt = $pdo->prepare(
        'SELECT u.id_uporabnika, u.id_vloge, u.ime, u.priimek, u.email,
                n.ulica, n.hisna_stevilka, n.postna_stevilka,
                p.naziv AS posta_naziv
         FROM uporabnik u
         LEFT JOIN naslov_stranke n ON n.id_uporabnika = u.id_uporabnika
         LEFT JOIN posta p ON p.postna_stevilka = n.postna_stevilka
         WHERE u.id_uporabnika = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $uid]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }

    return [
        'id_uporabnika' => (int) $row['id_uporabnika'],
        'id_vloge' => (int) $row['id_vloge'],
        'ime' => (string) $row['ime'],
        'priimek' => (string) $row['priimek'],
        'email' => (string) $row['email'],
        'ulica' => (string) ($row['ulica'] ?? ''),
        'hisna_stevilka' => (string) ($row['hisna_stevilka'] ?? ''),
        'postna_stevilka' => (string) ($row['postna_stevilka'] ?? ''),
        'posta_naziv' => (string) ($row['posta_naziv'] ?? ''),
    ];
};

if ($method === 'GET') {
    try {
        $profil = $naloziProfil($pdo, $userId);
        if ($profil === null) {
            poslji_json(['napaka' => 'Profil ni bil najden.'], 404);
        }

        $poste = $pdo->query('SELECT postna_stevilka, naziv FROM posta ORDER BY postna_stevilka ASC')
                     ->fetchAll(PDO::FETCH_ASSOC);

        poslji_json([
            'ok' => true,
            'profil' => $profil,
            'poste' => $poste,
        ]);
    } catch (PDOException $e) {
        error_log('API – profil (GET): ' . $e->getMessage());
        poslji_json(['napaka' => 'Profila trenutno ni mogoče naložiti.'], 500);
    }
}

// POST – posodobitev profila in naslova
$telo = preberi_json_telo();
$ime = trim((string) ($telo['ime'] ?? ''));
$priimek = trim((string) ($telo['priimek'] ?? ''));
$email = trim(mb_strtolower((string) ($telo['email'] ?? ''), 'UTF-8'));
$ulica = trim((string) ($telo['ulica'] ?? ''));
$hisnaStevilka = trim((string) ($telo['hisna_stevilka'] ?? ''));
$postnaStevilka = trim((string) ($telo['postna_stevilka'] ?? ''));

if ($ime === '' || mb_strlen($ime, 'UTF-8') > 50) {
    poslji_json(['napaka' => 'Vnesite veljavno ime (največ 50 znakov).'], 400);
}
if ($priimek === '' || mb_strlen($priimek, 'UTF-8') > 50) {
    poslji_json(['napaka' => 'Vnesite veljaven priimek (največ 50 znakov).'], 400);
}
if ($email === '' || mb_strlen($email, 'UTF-8') > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    poslji_json(['napaka' => 'Vnesite veljaven e-poštni naslov.'], 400);
}
if ($ulica === '' || mb_strlen($ulica, 'UTF-8') > 100) {
    poslji_json(['napaka' => 'Vnesite veljavno ulico (največ 100 znakov).'], 400);
}
if ($hisnaStevilka === '' || mb_strlen($hisnaStevilka, 'UTF-8') > 15) {
    poslji_json(['napaka' => 'Vnesite veljavno hišno številko (največ 15 znakov).'], 400);
}
if ($postnaStevilka === '' || mb_strlen($postnaStevilka, 'UTF-8') > 10) {
    poslji_json(['napaka' => 'Izberite veljavno poštno številko.'], 400);
}

try {
    $checkEmail = $pdo->prepare(
        'SELECT 1 FROM uporabnik WHERE email = :email AND id_uporabnika <> :id LIMIT 1'
    );
    $checkEmail->execute([':email' => $email, ':id' => $userId]);
    if ($checkEmail->fetchColumn()) {
        poslji_json(['napaka' => 'Ta e-poštni naslov že uporablja drug račun.'], 409);
    }

    $checkPosta = $pdo->prepare('SELECT 1 FROM posta WHERE postna_stevilka = :posta LIMIT 1');
    $checkPosta->execute([':posta' => $postnaStevilka]);
    if (!$checkPosta->fetchColumn()) {
        poslji_json(['napaka' => 'Izbrana poštna številka ne obstaja.'], 400);
    }

    $pdo->beginTransaction();

    $updUser = $pdo->prepare(
        'UPDATE uporabnik
         SET ime = :ime, priimek = :priimek, email = :email
         WHERE id_uporabnika = :id'
    );
    $updUser->execute([
        ':ime' => $ime,
        ':priimek' => $priimek,
        ':email' => $email,
        ':id' => $userId,
    ]);

    $updNaslov = $pdo->prepare(
        'INSERT INTO naslov_stranke (id_uporabnika, ulica, hisna_stevilka, postna_stevilka)
         VALUES (:id, :ulica, :hisna, :posta)
         ON DUPLICATE KEY UPDATE
            ulica = VALUES(ulica),
            hisna_stevilka = VALUES(hisna_stevilka),
            postna_stevilka = VALUES(postna_stevilka)'
    );
    $updNaslov->execute([
        ':id' => $userId,
        ':ulica' => $ulica,
        ':hisna' => $hisnaStevilka,
        ':posta' => $postnaStevilka,
    ]);

    $pdo->commit();

    $_SESSION['ime_priimek'] = $ime . ' ' . $priimek;

    $profil = $naloziProfil($pdo, $userId);
    poslji_json([
        'ok' => true,
        'sporocilo' => 'Profil je bil uspešno posodobljen.',
        'profil' => $profil,
        'uporabnik' => [
            'id_uporabnika' => $profil['id_uporabnika'],
            'ime' => $profil['ime'],
            'priimek' => $profil['priimek'],
            'email' => $profil['email'],
            'id_vloge' => $profil['id_vloge'],
        ],
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('API – profil (POST): ' . $e->getMessage());
    poslji_json(['napaka' => 'Profila trenutno ni mogoče posodobiti.'], 500);
}
