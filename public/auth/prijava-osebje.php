<?php
declare(strict_types=1);

ini_set('pcre.jit', '0');

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/auth.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

auth_start_session();
$error = null;
$napakaBaze = false;
$staffUser = null;
$certMeta = null;

try {
    $pdo = db();
    $existingUser = current_user($pdo);
    if ($existingUser !== null) {
        header('Location: ' . redirect_for_role((int) $existingUser['id_vloge']));
        exit;
    }

    $lookup = find_staff_by_client_certificate($pdo);
    $certMeta = $lookup['cert'];
    if ($lookup['ok'] && $lookup['user'] !== null) {
        $staffUser = $lookup['user'];
    } else {
        $error = $lookup['error'];
    }

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $staffUser !== null) {
        $password = (string) ($_POST['password'] ?? '');
        $csrf = $_POST['csrf_token'] ?? null;

        if (!csrf_verify(is_string($csrf) ? $csrf : null)) {
            $error = 'Neveljaven varnostni žeton obrazca. Osvežite stran in poskusite znova.';
        } else {
            $result = attempt_staff_cert_login($pdo, $password);
            if ($result['ok'] && $result['user'] !== null) {
                header('Location: ' . redirect_for_role((int) $result['user']['id_vloge']));
                exit;
            }
            $error = $result['error'];
        }
    }
} catch (RuntimeException $e) {
    error_log('Napaka pri prijavi osebja: ' . $e->getMessage());
    http_response_code(500);
    $napakaBaze = true;
}

$vlogaNaziv = null;
if ($staffUser !== null) {
    $vlogaNaziv = ((int) $staffUser['id_vloge'] === ROLE_ADMIN) ? 'Administrator' : 'Prodajalec';
}

$pageTitle = 'Prijava za osebje – TMG power';
require __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="auth-page">
    <div class="auth-card">
        <h1>Prijava za osebje</h1>
        <p class="auth-subtitle">Identiteta je prepoznana iz vašega osebnega certifikata X.509.</p>

        <?php if ($napakaBaze): ?>
            <p class="empty-msg" role="alert">Prijave trenutno ni mogoče izvesti. Poskusite znova pozneje.</p>
        <?php else: ?>
            <?php if ($error !== null): ?>
                <div class="auth-error" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <?php if ($staffUser !== null): ?>
                <div style="padding: 0.85rem 1rem; border: 1px solid rgba(128,128,128,0.3); border-radius: 8px; margin-bottom: 1.25rem;">
                    <div><strong><?= e((string) $staffUser['ime'] . ' ' . (string) $staffUser['priimek']) ?></strong> (<?= e((string) $vlogaNaziv) ?>)</div>
                    <div style="font-size: 0.9rem; opacity: 0.85;"><?= e((string) $staffUser['email']) ?></div>
                    <?php if ($certMeta !== null && $certMeta['cn'] !== ''): ?>
                        <div style="font-size: 0.82rem; opacity: 0.7; margin-top: 0.25rem;">
                            Certifikat: <?= e($certMeta['cn']) ?>
                        </div>
                    <?php endif; ?>
                </div>

                <form method="post" action="prijava-osebje.php" class="auth-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                    <div class="form-group">
                        <label for="password">Geslo</label>
                        <input type="password" id="password" name="password" autocomplete="current-password" autofocus required>
                        <label class="show-password">
                            <input type="checkbox" onclick="document.getElementById('password').type = this.checked ? 'text' : 'password'">
                            Prikaži geslo
                        </label>
                    </div>

                    <button type="submit" class="btn-details btn-submit">Prijavi se kot <?= e((string) $vlogaNaziv) ?></button>
                </form>
            <?php endif; ?>

            <p class="auth-footer-link"><a href="prijava.php">← Nazaj na prijavo za stranke</a></p>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../../src/views/layout/footer.php'; ?>
