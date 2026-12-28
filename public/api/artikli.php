<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/helpers/api.php';
require_once __DIR__ . '/../../src/models/artikli.php';
require_once __DIR__ . '/../../config/db.php';

zahtevaj_get();

try {
    $seznam = [];
    foreach (aktivni_artikli(db()) as $artikel) {
        $seznam[] = artikel_za_api($artikel);
    }
    poslji_json(['artikli' => $seznam]);
} catch (RuntimeException $e) {
    error_log('API – seznam artiklov: ' . $e->getMessage());
    poslji_json(['napaka' => 'Artiklov trenutno ni mogoče naložiti.'], 500);
}
