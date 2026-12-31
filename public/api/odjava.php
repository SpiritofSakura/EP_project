<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/helpers/api.php';
require_once __DIR__ . '/../../src/helpers/auth.php';

zahtevaj_post();
logout_user();

poslji_json([
    'ok' => true,
    'sporocilo' => 'Uspešno ste se odjavili.',
]);
