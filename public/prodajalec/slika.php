<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/helpers/prodajalec.php';
require_once __DIR__ . '/../../src/helpers/slike.php';
require_once __DIR__ . '/../../src/models/slike.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(400);
    exit;
}

// Prodajalec lahko vidi slike deaktiviranih artiklov med urejanjem.
try {
    prikazi_sliko(preberi_sliko_artikla($pdo, $id, false));
} catch (PDOException $e) {
    error_log('Napaka pri predogledu slike: ' . $e->getMessage());
    http_response_code(500);
}
