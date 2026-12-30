<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/auth.php';
require_once __DIR__ . '/../../src/helpers/api.php';
require_once __DIR__ . '/../../src/models/narocila.php';

zahtevaj_get();
if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
    poslji_json(['napaka' => 'Za pregled nakupov je potrebna povezava HTTPS.'], 403);
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 4294967295],
]);
if ($id === false || ($id === null && array_key_exists('id', $_GET))) {
    poslji_json(['napaka' => 'Neveljavna številka naročila.'], 400);
}

try {
    $pdo = db();
    $stranka = current_user($pdo);
    if ($stranka === null) {
        poslji_json(['napaka' => 'Za pregled nakupov se prijavite.'], 401);
    }
    if ((int) $stranka['id_vloge'] !== ROLE_STRANKA) {
        poslji_json(['napaka' => 'Zgodovina nakupov je na voljo strankam.'], 403);
    }
    $idStranke = (int) $stranka['id_uporabnika'];
    $nakupi = nakupi_stranke($pdo, $idStranke, $id);
    if ($id === null) {
        poslji_json(['nakupi' => $nakupi]);
    }
    if (!$nakupi) {
        poslji_json(['napaka' => 'Naročilo ni na voljo.'], 404);
    }

    $nakup = $nakupi[0];
    $nakup['postavke'] = postavke_narocila($pdo, $id);
    poslji_json(['nakup' => $nakup]);
} catch (RuntimeException $e) {
    error_log('API – nakupi stranke: ' . $e->getMessage());
    poslji_json(['napaka' => 'Nakupov trenutno ni mogoče naložiti.'], 500);
}
