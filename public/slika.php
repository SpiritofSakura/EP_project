<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../src/models/slike.php';
require_once __DIR__ . '/../src/helpers/slike.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 4294967295],
]);
if (!$id) {
    http_response_code(400);
    exit;
}

try {
    prikazi_sliko(preberi_sliko_artikla(db(), $id));
} catch (RuntimeException $e) {
    error_log('Napaka pri branju slike artikla: ' . $e->getMessage());
    http_response_code(500);
}
