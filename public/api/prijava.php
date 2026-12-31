<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/api.php';
require_once __DIR__ . '/../../src/helpers/auth.php';

zahtevaj_post();

$telo = preberi_json_telo();
$email = trim((string) ($telo['email'] ?? ''));
$geslo = (string) ($telo['geslo'] ?? '');

if ($email === '' || $geslo === '') {
    poslji_json(['napaka' => 'Vnesite e-poštni naslov in geslo.'], 400);
}

try {
    $rezultat = attempt_login(db(), $email, $geslo);
} catch (PDOException $e) {
    error_log('API – prijava: ' . $e->getMessage());
    poslji_json(['napaka' => 'Prijave trenutno ni mogoče izvesti.'], 500);
}

if (!$rezultat['ok'] || $rezultat['user'] === null) {
    poslji_json(['napaka' => (string) ($rezultat['error'] ?? 'Prijava ni uspela.')], 401);
}

if ((int) $rezultat['user']['id_vloge'] !== ROLE_STRANKA) {
    logout_user();
    poslji_json(['napaka' => 'Mobilna aplikacija je namenjena samo strankam.'], 403);
}

poslji_json([
    'ok' => true,
    'uporabnik' => uporabnik_za_api($rezultat['user']),
]);
