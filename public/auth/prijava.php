<?php
declare(strict_types=1);

ini_set('pcre.jit', '0');

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/auth.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

auth_start_session();
$error = null;
$email = '';
$napakaBaze = false;

try {
    $pdo = db();
    $existingUser = current_user($pdo);
    if ($existingUser !== null) {
        header('Location: ' . redirect_for_role((int) $existingUser['id_vloge']));
        exit;
    }

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $csrf = $_POST['csrf_token'] ?? null;

        if (!csrf_verify(is_string($csrf) ? $csrf : null)) {
            $error = 'Neveljaven varnostni žeton obrazca. Osvežite stran in poskusite znova.';
        } else {
            $result = attempt_login($pdo, $email, $password);
            if ($result['ok'] && $result['user'] !== null) {
                header('Location: ' . redirect_for_role((int) $result['user']['id_vloge']));
                exit;
            }
            $error = $result['error'];
        }
    }
} catch (RuntimeException $e) {
    error_log('Napaka pri prijavi: ' . $e->getMessage());
    http_response_code(500);
    $napakaBaze = true;
}

$certDetected = get_client_cert_fingerprint() !== null;
$pageTitle = 'Prijava – TMG power';
require __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="auth-page">
    <div class="auth-card">
        <h1>Prijava</h1>
        <p class="auth-subtitle">
            Osebni certifikat X.509:
            <strong><?= $certDetected ? 'Zaznan (veljaven)' : 'Ni predložen (prijava za stranke)' ?></strong>
        </p>

        <?php if ($napakaBaze): ?>
            <p class="empty-msg" role="alert">Prijave trenutno ni mogoče izvesti. Poskusite znova pozneje.</p>
        <?php else: ?>
            <?php if ($error !== null): ?>
                <div class="auth-error" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" action="prijava.php" class="auth-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div class="form-group">
                    <label for="email">E-pošta</label>
                    <input type="email" id="email" name="email" maxlength="255" autocomplete="email" value="<?= e($email) ?>" required>
                </div>

                <div class="form-group">
                    <label for="password">Geslo</label>
                    <input type="password" id="password" name="password" autocomplete="current-password" required>
                    <label class="show-password">
                        <input type="checkbox" onclick="document.getElementById('password').type = this.checked ? 'text' : 'password'">
                        Prikaži geslo
                    </label>
                </div>

                <button type="submit" class="btn-details btn-submit">Prijavi se</button>
            </form>
            <p class="auth-footer-link">Še nimate računa? <a href="registracija.php">Registrirajte se</a></p>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../../src/views/layout/footer.php'; ?>
