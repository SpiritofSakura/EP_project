<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 4294967295],
]);
if (!$id) {
    http_response_code(400);
    exit;
}

try {
    $stmt = db()->prepare('
        SELECT s.podatki, s.mime_tip
        FROM slika_artikla s
        JOIN artikel a ON a.id_artikla = s.id_artikla
        WHERE s.id_slike = :id AND a.aktiven = 1
    ');
    $stmt->execute(['id' => $id]);
    $slika = $stmt->fetch();
} catch (RuntimeException $e) {
    error_log('Napaka pri branju slike artikla: ' . $e->getMessage());
    http_response_code(500);
    exit;
}

if (!$slika || !in_array($slika['mime_tip'], ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $slika['mime_tip']);
header('X-Content-Type-Options: nosniff');
echo $slika['podatki'];
