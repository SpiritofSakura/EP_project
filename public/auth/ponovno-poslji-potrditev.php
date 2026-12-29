<?php
declare(strict_types=1);
ini_set('pcre.jit', '0');

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/auth.php';
require_once __DIR__ . '/../../src/helpers/captcha.php';
require_once __DIR__ . '/../../src/helpers/email_verification.php';

auth_start_session();

$email = '';
$napaka = '';
$poslano = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? null;
    if (!csrf_verify(is_string($csrf) ? $csrf : null)) {
        auth_deny_access(403, 'Neveljaven varnostni žeton obrazca.');
    }

    $email = trim((string) ($_POST['email'] ?? ''));
    $captchaInput = (string) ($_POST['captcha'] ?? '');

    if (!captcha_verify($captchaInput)) {
        $napaka = 'Varnostna koda (CAPTCHA) ni pravilna ali je potekla. Poskusite znova.';
    } else {
        try {
            $res = email_verification_resend_for_email(db(), $email);
            if ($res['ok']) {
                $poslano = true;
            } else {
                $napaka = (string) ($res['error'] ?? 'Pošiljanje potrditvenega e-poštnega sporočila ni uspelo.');
            }
        } catch (PDOException $e) {
            error_log('Napaka pri ponovnem pošiljanju potrditve: ' . $e->getMessage());
            $napaka = 'Storitev trenutno ni na voljo. Poskusite znova pozneje.';
        }
    }
}

$pageTitle = 'Ponovno pošiljanje potrditve – TMG power';
require_once __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="auth-page">
    <div class="auth-card">
        <h1>Ponovna potrditev e-pošte</h1>
        <p class="auth-subtitle">Vnesite svoj e-poštni naslov za novo potrditveno povezavo.</p>

        <?php if ($poslano): ?>
            <div class="auth-success">
                <p>Če obstaja nepotrjen račun stranke s tem e-poštnim naslovom, smo poslali novo potrditveno povezavo (preverite tudi mapo z neželeno pošto).</p>
                <a href="prijava.php" class="btn-details btn-submit">Nazaj na prijavo</a>
            </div>
        <?php else: ?>
            <?php if ($napaka !== ''): ?>
                <p class="form-error" role="alert"><?= e($napaka) ?></p>
            <?php endif; ?>

            <form method="post" action="ponovno-poslji-potrditev.php" class="auth-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                <div class="form-group">
                    <label for="email">E-pošta</label>
                    <input type="email" id="email" name="email" maxlength="255" value="<?= e($email) ?>" required>
                </div>

                <div class="form-group">
                    <label for="captcha">Varnostna koda (CAPTCHA)</label>
                    <div style="display: flex; align-items: center; gap: 0.75rem; margin-bottom: 0.5rem; flex-wrap: wrap;">
                        <img id="captcha-img"
                             src="captcha.php?r=<?= time() ?>"
                             alt="Varnostna koda CAPTCHA"
                             width="220"
                             height="64"
                             style="border-radius: 8px; display: block;">
                        <button type="button"
                                onclick="document.getElementById('captcha-img').src = 'captcha.php?r=' + Date.now(); const c = document.getElementById('captcha'); c.value = ''; c.focus();"
                                style="padding: 0.5rem 0.75rem; cursor: pointer; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff;">
                            ↻ Nova koda
                        </button>
                    </div>
                    <input type="text"
                           id="captcha"
                           name="captcha"
                           maxlength="6"
                           autocomplete="off"
                           spellcheck="false"
                           placeholder="Prepišite 6 znakov s slike"
                           style="text-transform: uppercase;"
                           required>
                </div>

                <button type="submit" class="btn-details btn-submit">Pošlji novo povezavo</button>
            </form>

            <p class="auth-footer-link"><a href="prijava.php">Nazaj na prijavo</a></p>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/../../src/views/layout/footer.php'; ?>
