<?php
declare(strict_types=1);

ini_set('pcre.jit', '0');

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/auth.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

auth_start_session();

// Če je osebje že prijavljeno, ga preusmeri na zaščiteno pot (kjer Apache in require_role preverita certifikat)
$sessionRole = isset($_SESSION['id_uporabnika'], $_SESSION['id_vloge'])
    ? (int) $_SESSION['id_vloge']
    : null;
if (in_array($sessionRole, [ROLE_ADMIN, ROLE_PRODAJALEC], true)) {
    header('Location: ' . redirect_for_role($sessionRole));
    exit;
}

$error = null;
$showLogoutToast = (($_GET['odjava'] ?? '') === 'osebje');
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

$pageTitle = 'Prijava – TMG power';
require __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="auth-page">
    <div class="auth-card">
        <h1>Prijava</h1>
        <p class="auth-subtitle">Prijava za stranke z e-pošto in geslom.</p>

        <?php if ($showLogoutToast): ?>
            <div id="logout-toast" role="status" aria-live="polite" style="position:fixed; top:1.25rem; left:50%; transform:translateX(-50%); background:#1e293b; color:#fff; padding:0.7rem 1.25rem; border-radius:8px; box-shadow:0 8px 24px rgba(0,0,0,0.2); z-index:9999; font-size:0.95rem; transition:opacity 0.35s ease, transform 0.35s ease;">
                Uspešno ste se odjavili.
            </div>
            <script>
                (function () {
                    if (window.history && window.history.replaceState) {
                        window.history.replaceState(null, '', window.location.pathname);
                    }
                    const toast = document.getElementById('logout-toast');
                    if (!toast) return;
                    setTimeout(function () {
                        toast.style.opacity = '0';
                        toast.style.transform = 'translate(-50%, -8px)';
                        setTimeout(function () { toast.remove(); }, 350);
                    }, 2000);
                })();
            </script>
        <?php endif; ?>

        <?php if ($napakaBaze): ?>
            <p class="empty-msg" role="alert">Prijave trenutno ni mogoče izvesti. Poskusite znova pozneje.</p>
        <?php else: ?>
            <?php if ($error !== null): ?>
                <div class="auth-error" role="alert"><?= e($error) ?></div>
                <?php if (!empty($result['email_nepotrjen'])): ?>
                    <p class="auth-subtitle"><a href="ponovno-poslji-potrditev.php">Pošlji novo povezavo za potrditev e-pošte</a></p>
                <?php endif; ?>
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

            <hr style="margin: 1.5rem 0; opacity: 0.25;">

            <div style="text-align: center;">
                <p class="auth-subtitle" style="margin-bottom: 0.75rem;">Administrator ali prodajalec?</p>
                <a href="prijava-osebje.php" class="btn-details" style="display: inline-block; width: 100%; text-align: center; box-sizing: border-box;">
                    Prijava za osebje (certifikat X.509)
                </a>
            </div>

            <p class="auth-footer-link">Še nimate računa? <a href="registracija.php">Registrirajte se</a></p>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../../src/views/layout/footer.php'; ?>
