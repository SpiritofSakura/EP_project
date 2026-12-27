<?php
declare(strict_types=1);

const ROLE_ADMIN = 1;
const ROLE_PRODAJALEC = 2;
const ROLE_STRANKA = 3;

function auth_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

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
    return preg_match('/^[0-9a-f]{64}$/', $fingerprint) === 1 ? $fingerprint : null;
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
 * @return array{ok: bool, error: ?string, user: ?array<string, mixed>}
 */
function attempt_login(PDO $pdo, string $email, string $password): array
{
    auth_start_session();

    $email = trim(mb_strtolower($email));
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

    if (!$user || !password_verify($password, (string) $user['geslo_hash'])) {
        return ['ok' => false, 'error' => 'Napačen e-poštni naslov ali geslo.', 'user' => null];
    }

    if ((int) $user['aktiven'] !== 1) {
        return ['ok' => false, 'error' => 'Uporabniški račun je deaktiviran.', 'user' => null];
    }

    $roleId = (int) $user['id_vloge'];
    $userId = (int) $user['id_uporabnika'];

    if ($roleId === ROLE_STRANKA && (int) $user['email_potrjen'] !== 1) {
        return [
            'ok' => false,
            'error' => 'Pred prvo prijavo morate potrditi svoj e-poštni naslov.',
            'user' => null,
        ];
    }

    if (in_array($roleId, [ROLE_ADMIN, ROLE_PRODAJALEC], true)) {
        if (!has_valid_staff_certificate($pdo, $userId)) {
            return [
                'ok' => false,
                'error' => 'Za prijavo osebja je zahtevan veljaven in aktiven osebni certifikat X.509 prek HTTPS.',
                'user' => null,
            ];
        }
    }

    session_regenerate_id(true);
    $_SESSION['id_uporabnika'] = $userId;
    $_SESSION['id_vloge'] = $roleId; // int, ker header.php preverja z ===
    $_SESSION['ime_priimek'] = $user['ime'] . ' ' . $user['priimek'];

    return ['ok' => true, 'error' => null, 'user' => $user];
}

function logout_user(): void
{
    auth_start_session();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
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

    if ($roleId === ROLE_STRANKA && (int) $user['email_potrjen'] !== 1) {
        logout_user();
        return null;
    }

    if (in_array($roleId, [ROLE_ADMIN, ROLE_PRODAJALEC], true) && !has_valid_staff_certificate($pdo, $userId)) {
        logout_user();
        return null;
    }

    $_SESSION['id_vloge'] = $roleId;
    return $user;
}

function require_role(PDO $pdo, array $allowedRoles, string $loginUrl = '../auth/prijava.php'): array
{
    $user = current_user($pdo);
    if ($user === null) {
        header('Location: ' . $loginUrl);
        exit;
    }

    if (!in_array((int) $user['id_vloge'], $allowedRoles, true)) {
        http_response_code(403);
        exit('Dostop zavrnjen (403): nimate ustreznih pravic.');
    }

    return $user;
}

function redirect_for_role(int $roleId): string
{
    return match ($roleId) {
        ROLE_ADMIN => '../admin/index.php',
        ROLE_PRODAJALEC => '../prodajalec/index.php',
        default => '../index.php',
    };
}