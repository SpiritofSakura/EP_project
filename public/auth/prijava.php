<?php
declare(strict_types=1);
<<<<<<< HEAD
ini_set('pcre.jit', '0');
if(session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/db.php';

if(isset($_SESSION['id_uporabnika']) && (int) ($_SESSION['id_vloge'] ?? 0) === 3) {
    header('Location: ../index.php');
    exit;
}

$napakaBaze = false;
$napakaPrijave = '';
$email = '';

if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $geslo = (string) ($_POST['geslo'] ?? '');
    
    if($email === '' || $geslo === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $napakaPrijave = 'Vnesite veljaven e-poštni naslov in geslo.';
    } else {
        try {
            //TODO (uskaljevanje z MATIJO): ko bodo pripravljeni skupne auth funkcije
            //in imena $_SESSION ključev, ta del se po potrebi zamenja z n Matijevim klicom.
            $stm = db()->prepare('
                SELECT id_uporabnika, id_vloge, ime, priimek, email, geslo_hash
                FROM uporabnik
                WHERE email = :email AND id_vloge = 3 AND aktiven = 1
                LIMIT 1
            ');
            $stm->execute([':email' => $email]);
            $uporabnik = $stm->fetch(PDO::FETCH_OBJ) ?: null;
            
            if($uporabnik !== null && password_verify($geslo, (string) $uporabnik->geslo_hash)) {
                session_regenerate_id(true);
                
                $_SESSION['id_uporabnika'] = (int) $uporabnik->id_uporabnika;
                $_SESSION['id_vloge'] = (int) $uporabnik->id_vloge;
                $_SESSION['ime'] = (string) $uporabnik->ime;
                $_SESSION['priimek'] = (string) $uporabnik->priimek;
                
                header('Location: ../index.php');
                exit;
            }
            $napakaPrijave = 'Napačen e-poštni naslov ali geslo.';
        } catch (PDOException $e){
            error_log('Napaka pri prijavi stranke: ' . $e->getMessage());
            $napakaBaze = true;
        }
    }
}

$pageTitle = 'Prijava – TMG power';
require_once __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="auth-page">
    <div class="auth-card">
        <h1>Prijava</h1>
        <p class="auth-subtitle">Prijavite se v svoj račun stranke.</p>
        
        <?php if($napakaBaze): ?>
            <p class="empty-msg">Prijave trenutno ni mogoče izvesti. Poskusite znova pozneje.</p>
        <?php else: ?>
            <?php if ($napakaPrijave !== ''): ?>
                <div class="auth-error"><?= htmlspecialchars($napakaPrijave, ENT_QUOTES, 'UTF-8')?></div>
            <?php endif; ?>
                
                <form method="post" action="prijava.php" class="auth-form">
                    <div class="form-group">
                        <label for="email">E-pošta</label>
                        <input type="email" id="email" name="email" maxlength="255" autocomplete="email" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" required>                       
                    </div>
                    
                    <div class="form-group">
                        <label for="geslo">Geslo</label>
                        <input type="password" id="geslo" name="geslo" autocomplete="current-password" required>
                        <label class="show-password">
                        <input type="checkbox" onclick="document.getElementById('geslo').type = this.checked ? 'text' : 'password'">
                            Prikaži geslo
                        </label>
                    </div>
                    
                    <button type="submit" class="btn-details btn-submit"> Prijavi se</button>
                </form>
            <p class="auth-footer-link">Še nimate računa? <a href="registracija.php">Registrirajte se</a></p>
          <?php endif; ?>     
    </div>
</section>

<?php require_once __DIR__ . '/../../src/views/layout/footer.php'; ?>
=======

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/auth.php';

auth_start_session();
$pdo = db();

$existingUser = current_user($pdo);
if ($existingUser !== null) {
    header('Location: ' . redirect_for_role((int) $existingUser['id_vloge']));
    exit;
}

$error = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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

$certDetected = get_client_cert_fingerprint() !== null;
$pageTitle = 'Prijava | TMG power - EP Fitnes';

require __DIR__ . '/../../src/views/layout/header.php';
?>

<section style="max-width: 440px; margin: 2rem auto;">
    <h1>Prijava</h1>

    <?php if ($error !== null): ?>
        <div style="background: #fee2e2; color: #991b1b; padding: .75rem 1rem; border-radius: 6px; margin-bottom: 1rem;">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <form method="post" action="">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div style="margin-bottom: 1rem;">
            <label for="email" style="display: block; font-weight: 600; margin-bottom: .35rem;">E-poštni naslov</label>
            <input type="email" id="email" name="email" value="<?= e($email) ?>" required autocomplete="email"
                   style="width: 100%; padding: .6rem; box-sizing: border-box;">
        </div>

        <div style="margin-bottom: 1rem;">
            <label for="password" style="display: block; font-weight: 600; margin-bottom: .35rem;">Geslo</label>
            <input type="password" id="password" name="password" required autocomplete="current-password"
                   style="width: 100%; padding: .6rem; box-sizing: border-box;">
        </div>

        <button type="submit" style="width: 100%; padding: .75rem; cursor: pointer;">Prijava</button>
    </form>

    <p style="margin-top: 1rem; font-size: .9rem; color: #475569;">
        Osebni certifikat X.509:
        <strong><?= $certDetected ? 'Zaznan (veljaven)' : 'Ni predložen (prijava za stranke)' ?></strong>
    </p>

    <p style="margin-top: .75rem;">
        Še nimate računa? <a href="registracija.php">Registracija</a>
    </p>
</section>

<?php
if (file_exists(__DIR__ . '/../../src/views/footer.php')) {
    require __DIR__ . '/../../src/views/layout/footer.php';
} else {
    echo "</main></body></html>";
}
>>>>>>> origin/develop
