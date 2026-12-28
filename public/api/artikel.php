<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/helpers/api.php';
require_once __DIR__ . '/../../src/models/artikli.php';
require_once __DIR__ . '/../../config/db.php';

zahtevaj_get();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 4294967295],
]);
if (!$id) {
    poslji_json(['napaka' => 'Vnesite veljaven ID artikla.'], 400);
}

try {
    $artikel = aktivni_artikel(db(), $id);
    if ($artikel === null) {
        poslji_json(['napaka' => 'Artikel ni na voljo.'], 404);
    }

    $podatki = artikel_za_api($artikel);
    $podatki['opis'] = $artikel->opis;
    poslji_json(['artikel' => $podatki]);
} catch (RuntimeException $e) {
    error_log('API – podrobnosti artikla: ' . $e->getMessage());
    poslji_json(['napaka' => 'Artikla trenutno ni mogoče naložiti.'], 500);
}
