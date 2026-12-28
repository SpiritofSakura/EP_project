<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/helpers/auth.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if ( ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) === 'POST' ) {
    $csrf = $_POST['csrf_token'] ?? null;
    if ( ! csrf_verify( is_string( $csrf ) ? $csrf : null ) ) {
        auth_deny_access( 403, 'Neveljaven varnostni žeton za odjavo.' );
    }
}

logout_user();
header( 'Location: ' . public_url( 'index.php' ) );
exit;
