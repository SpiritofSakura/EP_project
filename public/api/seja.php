<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/auth.php';
require_once __DIR__ . '/../../src/helpers/api.php';

// Mobilna aplikacija uporablja isto prijavo in sejo kot trgovina.
if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
    poslji_json(['napaka' => 'Za prijavo je potrebna povezava HTTPS.'], 403);
}

$metoda = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($metoda === 'GET') {
    try {
        $user = current_user(db());
    } catch (PDOException $e) {
        error_log('API – seja: ' . $e->getMessage());
        poslji_json(['napaka' => 'Stanja prijave trenutno ni mogoče preveriti.'], 500);
    }

    $jeStranka = ($user !== null && (int) $user['id_vloge'] === ROLE_STRANKA);

    poslji_json([
        'csrf_token' => csrf_token(),
        'prijavljen' => $jeStranka,
        'uporabnik' => $jeStranka ? uporabnik_za_api($user) : null,
    ]);
}

if ($metoda !== 'POST') {
    header('Allow: GET, POST');
    poslji_json(['napaka' => 'Dovoljeni sta metodi GET in POST.'], 405);
}

if (!csrf_verify(filter_input(INPUT_POST, 'csrf_token') ?: null)) {
    poslji_json(['napaka' => 'Seja je potekla. Poskusite znova.'], 403);
}

$dejanje = filter_input(INPUT_POST, 'dejanje');
if ($dejanje === 'odjava') {
    logout_user();
    poslji_json(['ok' => true]);
}
if ($dejanje !== 'prijava') {
    poslji_json(['napaka' => 'Neveljavno dejanje.'], 400);
}

$email = (string) filter_input(INPUT_POST, 'email');
$geslo = (string) filter_input(INPUT_POST, 'geslo');
try {
    $rezultat = attempt_login(db(), $email, $geslo, ROLE_STRANKA);
    if (!$rezultat['ok']) {
        poslji_json(['napaka' => $rezultat['error']], 401);
    }
    poslji_json(['ok' => true]);
} catch (RuntimeException $e) {
    error_log('API – prijava stranke: ' . $e->getMessage());
    poslji_json(['napaka' => 'Prijava trenutno ni mogoča.'], 500);
}
