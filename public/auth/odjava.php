<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/helpers/auth.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Connection: close');

auth_start_session();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $csrf = $_POST['csrf_token'] ?? null;
    if (!csrf_verify(is_string($csrf) ? $csrf : null)) {
        auth_deny_access(403, 'Neveljaven varnostni žeton za odjavo.');
    }
}

$wasStaff = in_array((int) ($_SESSION['id_vloge'] ?? 0), [ROLE_ADMIN, ROLE_PRODAJALEC], true);

logout_user();

if ($wasStaff) {
    header('Clear-Site-Data: "cookies"');
    header('Location: ' . public_url('auth/prijava.php?odjava=osebje'));
    exit;
}

header('Location: ' . public_url('index.php'));
exit;
