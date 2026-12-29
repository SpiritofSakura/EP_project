<?php
declare(strict_types=1);
ini_set('pcre.jit', '0');

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/auth.php';
require_once __DIR__ . '/../../src/helpers/users.php';
require_once __DIR__ . '/../../src/helpers/captcha.php';
require_once __DIR__ . '/../../src/helpers/email_verification.php';

auth_start_session();

$pdo = db();
$napakaBaze = false;
$napaka = '';
$uspeh = false;
$mailNapaka = '';

$ime = '';
$priimek = '';
$email = '';
$ulica = '';
$hisnaStevilka = '';
$postnaStevilka = '';
$poste = [];

try {
    $poste = $pdo->query('SELECT postna_stevilka, naziv FROM posta ORDER BY postna_stevilka ASC')
                 ->fetchAll(PDO::FETCH_OBJ);
} catch (PDOException $e) {
    error_log('Napaka pri branju pošt: ' . $e->getMessage());
    $napakaBaze = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? null;
    if (!csrf_verify(is_string($csrf) ? $csrf : null)) {
        auth_deny_access(403, 'Neveljaven varnostni žeton obrazca.');
    }

    if (!$napakaBaze) {
        $ime = trim((string) ($_POST['ime'] ?? ''));
        $priimek = trim((string) ($_POST['priimek'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $geslo = (string) ($_POST['geslo'] ?? '');
        $gesloPotrdi = (string) ($_POST['geslo_potrdi'] ?? '');
        $ulica = trim((string) ($_POST['ulica'] ?? ''));
        $hisnaStevilka = trim((string) ($_POST['hisna_stevilka'] ?? ''));
        $postnaStevilka = trim((string) ($_POST['postna_stevilka'] ?? ''));
        $captchaInput = (string) ($_POST['captcha'] ?? '');

        if (!captcha_verify($captchaInput)) {
            $napaka = 'Varnostna koda (CAPTCHA) ni pravilna ali je potekla. Poskusite znova.';
        } else {
            try {
                $rezultat = user_register_customer(
                    $pdo,
                    $ime,
                    $priimek,
                    $email,
                    $geslo,
                    $gesloPotrdi,
                    [
                        'ulica' => $ulica,
                        'hisna_stevilka' => $hisnaStevilka,
                        'postna_stevilka' => $postnaStevilka,
                    ]
                );

                if ($rezultat['ok']) {
                    $uspeh = true;
                    $newUserId = (int) ($rezultat['id_uporabnika'] ?? $rezultat['user']['id_uporabnika'] ?? 0);
                    $mailRes = email_verification_issue_and_send($pdo, $newUserId, $email, $ime);
                    if (!$mailRes['ok']) {
                        $mailNapaka = (string) ($mailRes['error'] ?? 'Potrditvenega e-poštnega sporočila ni bilo mogoče poslati.');
                    }
                } else {
                    $napaka = (string) ($rezultat['error'] ?? 'Registracije ni bilo mogoče izvesti.');
                }
            } catch (PDOException $e) {
                error_log('Napaka pri registraciji: ' . $e->getMessage());
                $napakaBaze = true;
            }
        }
    }
}

$pageTitle = 'Registracija – TMG power';
require_once __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="auth-page">
    <div class="auth-card">
        <h1>Registracija</h1>
        <p class="auth-subtitle">Ustvarite račun stranke.</p>

        <?php if ($napakaBaze): ?>
            <p class="empty-msg">Registracije trenutno ni mogoče izvesti. Poskusite znova pozneje.</p>
        <?php elseif ($uspeh): ?>
            <div class="auth-success">
                <?php if ($mailNapaka === ''): ?>
                    <p>Registracija je bila uspešna. Na naslov <strong><?= e($email) ?></strong> smo poslali potrditveno povezavo.</p>
                    <p style="font-size: 0.9rem; color: #475569;">Pred prvo prijavo kliknite povezavo v e-pošti (preverite tudi neželeno pošto). Če je ne prejmete, jo lahko <a href="ponovno-poslji-potrditev.php">ponovno pošljete</a>.</p>
                <?php else: ?>
                    <p>Račun je ustvarjen, vendar potrditvenega e-poštnega sporočila trenutno ni bilo mogoče poslati: <?= e($mailNapaka) ?></p>
                    <a href="ponovno-poslji-potrditev.php" class="btn-details btn-submit">Ponovno pošlji potrditveni e-mail</a>
                <?php endif; ?>
                <a href="prijava.php" class="btn-details btn-submit" style="margin-top: 0.5rem;">Naprej na prijavo</a>
            </div>
        <?php else: ?>
            <?php if ($napaka !== ''): ?>
                <p class="form-error" role="alert"><?= e($napaka) ?></p>
            <?php endif; ?>

            <form method="post" action="registracija.php" class="auth-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                <div class="form-row">
                    <div class="form-group">
                        <label for="ime">Ime</label>
                        <input type="text" id="ime" name="ime" maxlength="50" value="<?= e($ime) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="priimek">Priimek</label>
                        <input type="text" id="priimek" name="priimek" maxlength="50" value="<?= e($priimek) ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="email">E-pošta</label>
                    <input type="email" id="email" name="email" maxlength="255" value="<?= e($email) ?>" required>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="geslo">Geslo</label>
                        <input type="password" id="geslo" name="geslo" minlength="8" maxlength="72" required>
                    </div>
                    <div class="form-group">
                        <label for="geslo_potrdi">Potrdi geslo</label>
                        <input type="password" id="geslo_potrdi" name="geslo_potrdi" minlength="8" maxlength="72" required>
                    </div>
                </div>

                <label class="show-password">
                    <input type="checkbox" onclick="const t = this.checked ? 'text' : 'password'; document.getElementById('geslo').type = t; document.getElementById('geslo_potrdi').type = t;">
                    Prikaži geslo
                </label>

                <div class="form-row">
                    <div class="form-group">
                        <label for="ulica">Ulica</label>
                        <input type="text" id="ulica" name="ulica" maxlength="100" value="<?= e($ulica) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="hisna_stevilka">Hišna številka</label>
                        <input type="text" id="hisna_stevilka" name="hisna_stevilka" maxlength="15" value="<?= e($hisnaStevilka) ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="postna_stevilka">Pošta</label>
                    <select id="postna_stevilka" name="postna_stevilka" required>
                        <option value="">Izberite pošto</option>
                        <?php foreach ($poste as $p): $st = (string) $p->postna_stevilka; ?>
                            <option value="<?= e($st) ?>" <?= $postnaStevilka === $st ? 'selected' : '' ?>>
                                <?= e($st . ' ' . (string) $p->naziv) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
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

                <button type="submit" class="btn-details btn-submit">Registriraj se</button>
            </form>

            <p class="auth-footer-link">Že imate račun? <a href="prijava.php">Prijavite se</a></p>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/../../src/views/layout/footer.php'; ?>
