<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/auth.php';

// Vsaka prodajalčeva stran najprej preveri prijavo in vlogo.
$pdo = db();
$prodajalec = require_role($pdo, [ROLE_PRODAJALEC]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $zeton = (string) filter_input(INPUT_POST, 'csrf_token');
    if (!csrf_verify($zeton)) {
        auth_deny_access(403, 'Varnostni žeton je neveljaven. Osvežite stran in poskusite znova.');
    }
}

function cena_v_evrih($cena): string
{
    return number_format((float) $cena, 2, ',', '.') . ' €';
}
