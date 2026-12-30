<?php
declare(strict_types=1);
ini_set('pcre.jit', '0');

const ROLE_ADMIN = 1;
const ROLE_PRODAJALEC = 2;
const ROLE_STRANKA = 3;

const SESSION_IDLE_TIMEOUT = 1800; // 30 minut neaktivnosti
const AUTH_REQUIRE_EMAIL_VERIFICATION = true; // 1. faza: potrditev e-pošte je razširjena storitev

function auth_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function hash_password(string $password): string
{
    return password_hash($password, PASSWORD_DEFAULT);
}

function public_url(string $path = ''): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $pos = strpos($script, '/public/');
    $base = ($pos !== false) ? substr($script, 0, $pos + 7) : '';

    return $base . '/' . ltrim($path, '/');
}

function csrf_token(): string
{
    auth_start_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_verify(?string $token): bool
{
    auth_start_session();
    if (empty($_SESSION['csrf_token']) || !is_string($token)) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $token);
}

function auth_wants_json(): bool
{
    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
    $requestedWith = (string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');

    return stripos($accept, 'application/json') !== false
        || strcasecmp($requestedWith, 'XMLHttpRequest') === 0;
}

function auth_deny_access(int $statusCode, string $message, ?string $redirectUrl = null): never
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    http_response_code($statusCode);

    if ($statusCode === 302 && $redirectUrl !== null) {
        header('Location: ' . $redirectUrl);
        exit;
    }

    if (auth_wants_json()) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => false,
            'error' => $message,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    header('Content-Type: text/plain; charset=utf-8');
    exit($message);
}

function get_client_cert_fingerprint(): ?string
{
    if (($_SERVER['SSL_CLIENT_VERIFY'] ?? '') !== 'SUCCESS') {
        return null;
    }

    $pem = $_SERVER['SSL_CLIENT_CERT'] ?? '';
    if ($pem === '') {
        return null;
    }

    $fingerprint = @openssl_x509_fingerprint($pem, 'sha256');
    if (!is_string($fingerprint)) {
        return null;
    }

    $fingerprint = strtolower($fingerprint);

    return preg_match('/\A[0-9a-f]{64}\z/', $fingerprint) === 1 ? $fingerprint : null;
}

/**
 * Vrne SHA-256 prstni odtis in osnovne atribute predloženega veljavnega certifikata X.509.
 *
 * @return ?array{fingerprint: string, cn: string, email: string}
 */
function get_client_cert_metadata(): ?array
{
    $fingerprint = get_client_cert_fingerprint();
    if ($fingerprint === null) {
        return null;
    }

    $pem = (string) ($_SERVER['SSL_CLIENT_CERT'] ?? '');
    $parsed = $pem !== '' ? @openssl_x509_parse($pem) : false;
    $subject = (is_array($parsed) && isset($parsed['subject']) && is_array($parsed['subject']))
        ? $parsed['subject']
        : [];

    $cnRaw = $subject['CN'] ?? ($_SERVER['SSL_CLIENT_S_DN_CN'] ?? '');
    $emailRaw = $subject['emailAddress'] ?? ($_SERVER['SSL_CLIENT_S_DN_Email'] ?? '');

    $cn = is_array($cnRaw) ? (string) reset($cnRaw) : (string) $cnRaw;
    $email = is_array($emailRaw) ? (string) reset($emailRaw) : (string) $emailRaw;

    return [
        'fingerprint' => $fingerprint,
        'cn' => trim($cn),
        'email' => trim($email),
    ];
}

function has_valid_staff_certificate(PDO $pdo, int $userId): bool
{
    $fingerprint = get_client_cert_fingerprint();
    if ($fingerprint === null) {
        return false;
    }

    $stmt = $pdo->prepare(
        'SELECT 1
         FROM certifikat
         WHERE id_uporabnika = :id_uporabnika
           AND fingerprint = :fingerprint
           AND aktiven = 1
         LIMIT 1'
    );
    $stmt->execute([
        ':id_uporabnika' => $userId,
        ':fingerprint' => $fingerprint,
    ]);

    return (bool) $stmt->fetchColumn();
}

/**
 * Poišče račun osebja izključno po predloženem veljavnem certifikatu X.509 (brez vnosa e-pošte).
 *
 * @return array{ok: bool, error: ?string, user: ?array<string, mixed>, cert: ?array{fingerprint: string, cn: string, email: string}}
 */
function find_staff_by_client_certificate(PDO $pdo): array
{
    $cert = get_client_cert_metadata();
    if ($cert === null) {
        return [
            'ok' => false,
            'error' => 'Osebni certifikat X.509 ni predložen ali ni veljaven.',
            'user' => null,
            'cert' => null,
        ];
    }

    $stmt = $pdo->prepare(
        'SELECT u.id_uporabnika, u.id_vloge, u.ime, u.priimek, u.email, u.email_potrjen, u.aktiven,
                c.aktiven AS cert_aktiven
         FROM certifikat c
         INNER JOIN uporabnik u ON u.id_uporabnika = c.id_uporabnika
         WHERE c.fingerprint = :fingerprint
         LIMIT 1'
    );
    $stmt->execute([':fingerprint' => $cert['fingerprint']]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row || !in_array((int) $row['id_vloge'], [ROLE_ADMIN, ROLE_PRODAJALEC], true)) {
        return [
            'ok' => false,
            'error' => 'Predloženi osebni certifikat ni povezan z nobenim računom osebja.',
            'user' => null,
            'cert' => $cert,
        ];
    }

    if ((int) $row['cert_aktiven'] !== 1) {
        return [
            'ok' => false,
            'error' => 'Predloženi osebni certifikat je deaktiviran.',
            'user' => null,
            'cert' => $cert,
        ];
    }

    if ((int) $row['aktiven'] !== 1) {
        return [
            'ok' => false,
            'error' => 'Uporabniški račun je deaktiviran.',
            'user' => null,
            'cert' => $cert,
        ];
    }

    unset($row['cert_aktiven']);

    return [
        'ok' => true,
        'error' => null,
        'user' => $row,
        'cert' => $cert,
    ];
}

/**
 * Prijava osebja (administrator ali prodajalec) z osebnim certifikatom X.509 in geslom (brez e-pošte).
 *
 * @return array{ok: bool, error: ?string, user: ?array<string, mixed>}
 */
function attempt_staff_cert_login(PDO $pdo, string $password): array
{
    auth_start_session();

    if ($password === '') {
        return ['ok' => false, 'error' => 'Vnesite geslo.', 'user' => null];
    }

    $cert = get_client_cert_metadata();
    if ($cert === null) {
        return [
            'ok' => false,
            'error' => 'Za prijavo osebja je zahtevan veljaven osebni certifikat X.509 prek HTTPS.',
            'user' => null,
        ];
    }

    $stmt = $pdo->prepare(
        'SELECT u.id_uporabnika, u.id_vloge, u.ime, u.priimek, u.email, u.geslo_hash, u.email_potrjen, u.aktiven,
                c.aktiven AS cert_aktiven
         FROM certifikat c
         INNER JOIN uporabnik u ON u.id_uporabnika = c.id_uporabnika
         WHERE c.fingerprint = :fingerprint
         LIMIT 1'
    );
    $stmt->execute([':fingerprint' => $cert['fingerprint']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || !in_array((int) $user['id_vloge'], [ROLE_ADMIN, ROLE_PRODAJALEC], true)) {
        return [
            'ok' => false,
            'error' => 'Predloženi osebni certifikat ni povezan z nobenim računom osebja.',
            'user' => null,
        ];
    }

    if ((int) $user['cert_aktiven'] !== 1) {
        return ['ok' => false, 'error' => 'Predloženi osebni certifikat je deaktiviran.', 'user' => null];
    }

    if ((int) $user['aktiven'] !== 1) {
        return ['ok' => false, 'error' => 'Uporabniški račun je deaktiviran.', 'user' => null];
    }

    $storedHash = (string) $user['geslo_hash'];
    if (!password_verify($password, $storedHash)) {
        return ['ok' => false, 'error' => 'Napačno geslo.', 'user' => null];
    }

    $roleId = (int) $user['id_vloge'];
    $userId = (int) $user['id_uporabnika'];

    if (password_needs_rehash($storedHash, PASSWORD_DEFAULT)) {
        $rehashStmt = $pdo->prepare(
            'UPDATE uporabnik SET geslo_hash = :geslo_hash WHERE id_uporabnika = :id_uporabnika'
        );
        $rehashStmt->execute([
            ':geslo_hash' => hash_password($password),
            ':id_uporabnika' => $userId,
        ]);
    }

    unset($user['geslo_hash'], $user['cert_aktiven']);

    session_regenerate_id(true);
    $_SESSION['id_uporabnika'] = $userId;
    $_SESSION['id_vloge'] = $roleId;
    $_SESSION['ime'] = (string) $user['ime'];
    $_SESSION['ime_priimek'] = $user['ime'] . ' ' . $user['priimek'];
    $_SESSION['last_activity'] = time();

    return ['ok' => true, 'error' => null, 'user' => $user];
}

/**
 * @return array{ok: bool, error: ?string, user: ?array<string, mixed>, email_nepotrjen?: bool}
 */
function attempt_login(PDO $pdo, string $email, string $password, ?int $zahtevanaVloga = null): array
{
    auth_start_session();

    $email = trim(function_exists('mb_strtolower') ? mb_strtolower($email, 'UTF-8') : strtolower($email));
    if ($email === '' || $password === '') {
        return ['ok' => false, 'error' => 'Vnesite e-poštni naslov in geslo.', 'user' => null];
    }

    $stmt = $pdo->prepare(
        'SELECT id_uporabnika, id_vloge, ime, priimek, email, geslo_hash, email_potrjen, aktiven
         FROM uporabnik
         WHERE email = :email
         LIMIT 1'
    );
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $storedHash = $user ? (string) $user['geslo_hash'] : '';
    if (!$user || !password_verify($password, $storedHash)) {
        return ['ok' => false, 'error' => 'Napačen e-poštni naslov ali geslo.', 'user' => null];
    }

    if ((int) $user['aktiven'] !== 1) {
        return ['ok' => false, 'error' => 'Uporabniški račun je deaktiviran.', 'user' => null];
    }

    $roleId = (int) $user['id_vloge'];
    $userId = (int) $user['id_uporabnika'];
    if ($zahtevanaVloga !== null && $roleId !== $zahtevanaVloga) {
        return ['ok' => false, 'error' => 'Napačen e-poštni naslov ali geslo.', 'user' => null];
    }

    if (AUTH_REQUIRE_EMAIL_VERIFICATION && $roleId === ROLE_STRANKA && (int) $user['email_potrjen'] !== 1) {
        return [
            'ok' => false,
            'error' => 'Pred prijavo morate potrditi svoj e-poštni naslov.',
            'email_nepotrjen' => true,
            'user' => null,
        ];
    }

    if (in_array($roleId, [ROLE_ADMIN, ROLE_PRODAJALEC], true)) {
        if (!has_valid_staff_certificate($pdo, $userId)) {
            return [
                'ok' => false,
                'error' => 'Za prijavo osebja uporabite gumb »Prijava za osebje« z veljavnim osebnim certifikatom X.509.',
                'user' => null,
            ];
        }
    }

    if (password_needs_rehash($storedHash, PASSWORD_DEFAULT)) {
        $rehashStmt = $pdo->prepare(
            'UPDATE uporabnik SET geslo_hash = :geslo_hash WHERE id_uporabnika = :id_uporabnika'
        );
        $rehashStmt->execute([
            ':geslo_hash' => hash_password($password),
            ':id_uporabnika' => $userId,
        ]);
    }

    unset($user['geslo_hash']);

    session_regenerate_id(true);
    $_SESSION['id_uporabnika'] = $userId;
    $_SESSION['id_vloge'] = $roleId; // int, ker header.php preverja z ===
    $_SESSION['ime'] = (string) $user['ime'];
    $_SESSION['ime_priimek'] = $user['ime'] . ' ' . $user['priimek'];
    $_SESSION['last_activity'] = time();

    return ['ok' => true, 'error' => null, 'user' => $user];
}

function logout_user(): void
{
    auth_start_session();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'] ?: '/',
            'domain' => $params['domain'] ?? '',
            'secure' => (bool) ($params['secure'] ?? false),
            'httponly' => (bool) ($params['httponly'] ?? true),
            'samesite' => $params['samesite'] ?: 'Lax',
        ]);
    }

    session_destroy();
}

function current_user(PDO $pdo): ?array
{
    auth_start_session();

    $userId = isset($_SESSION['id_uporabnika']) ? (int) $_SESSION['id_uporabnika'] : 0;
    if ($userId <= 0) {
        return null;
    }

    $lastActivity = isset($_SESSION['last_activity']) ? (int) $_SESSION['last_activity'] : 0;
    if ($lastActivity > 0 && (time() - $lastActivity) > SESSION_IDLE_TIMEOUT) {
        logout_user();
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT id_uporabnika, id_vloge, ime, priimek, email, email_potrjen, aktiven
         FROM uporabnik
         WHERE id_uporabnika = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || (int) $user['aktiven'] !== 1) {
        logout_user();
        return null;
    }

    $roleId = (int) $user['id_vloge'];

    if (AUTH_REQUIRE_EMAIL_VERIFICATION && $roleId === ROLE_STRANKA && (int) $user['email_potrjen'] !== 1) {
        logout_user();
        return null;
    }

    if (in_array($roleId, [ROLE_ADMIN, ROLE_PRODAJALEC], true) && !has_valid_staff_certificate($pdo, $userId)) {
        logout_user();
        return null;
    }

    $_SESSION['id_vloge'] = $roleId;
    $_SESSION['ime'] = (string) $user['ime'];
    $_SESSION['ime_priimek'] = $user['ime'] . ' ' . $user['priimek'];
    $_SESSION['last_activity'] = time();

    return $user;
}

function require_login(PDO $pdo, ?string $loginUrl = null): array
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    $user = current_user($pdo);
    if ($user === null) {
        $target = $loginUrl ?? public_url('auth/prijava.php');
        if (auth_wants_json()) {
            auth_deny_access(401, 'Zahteva je avtenticirana prijava.');
        }
        auth_deny_access(302, 'Preusmeritev na prijavo.', $target);
    }

    return $user;
}

function require_role(PDO $pdo, array $allowedRoles, ?string $loginUrl = null): array
{
    $user = require_login($pdo, $loginUrl);

    if (!in_array((int) $user['id_vloge'], $allowedRoles, true)) {
        auth_deny_access(403, 'Dostop zavrnjen (403).');
    }

    return $user;
}

function redirect_for_role(int $roleId): string
{
    return match ($roleId) {
        ROLE_ADMIN => public_url('admin/index.php'),
        ROLE_PRODAJALEC => public_url('prodajalec/index.php'),
        default => public_url('index.php'),
    };
}
