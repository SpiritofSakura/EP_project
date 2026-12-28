<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/helpers/prodajalec.php';
require_once __DIR__ . '/../../src/helpers/users.php';

// Profil vedno pripada prijavljenemu prodajalcu.
$ime = $prodajalec['ime'];
$priimek = $prodajalec['priimek'];
$email = $prodajalec['email'];
$napaka = '';
$obrazec = filter_input(INPUT_POST, 'obrazec');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($obrazec === 'podatki') {
        $ime = trim((string) filter_input(INPUT_POST, 'ime'));
        $priimek = trim((string) filter_input(INPUT_POST, 'priimek'));
        $email = trim((string) filter_input(INPUT_POST, 'email'));
        $rezultat = user_update_own_profile($pdo, $prodajalec, $ime, $priimek, $email);
    } elseif ($obrazec === 'geslo') {
        $trenutno = (string) filter_input(INPUT_POST, 'trenutno_geslo');
        $novo = (string) filter_input(INPUT_POST, 'novo_geslo');
        $ponovitev = (string) filter_input(INPUT_POST, 'ponovitev');
        $rezultat = user_change_own_password($pdo, (int) $prodajalec['id_uporabnika'], $trenutno, $novo, $ponovitev);
    } else {
        auth_deny_access(400, 'Neveljaven obrazec.');
    }

    if ($rezultat['ok']) {
        $_SESSION['obvestilo_profila'] = $obrazec === 'geslo' ? 'Geslo je spremenjeno.' : 'Podatki so shranjeni.';
        header('Location: profil.php', true, 303);
        exit;
    }
    $napaka = $rezultat['error'];
    http_response_code(422);
}

$obvestilo = $_SESSION['obvestilo_profila'] ?? '';
unset($_SESSION['obvestilo_profila']);
$pageTitle = 'Moj profil – TMG power';
require __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="seller-catalog seller-edit">
    <h1 class="page-title">Moj profil</h1>
    <div id="sporocilo-profila" data-osvezi-dodatek>
        <?php if ($obvestilo): ?>
            <p class="auth-success" role="status"><?= e($obvestilo) ?></p>
        <?php endif; ?>
    </div>

    <form method="post" class="auth-card auth-form" id="osebni-podatki-prodajalca" tabindex="-1" data-osvezi data-ajax>
        <h2>Osebni podatki</h2>
        <?php if ($napaka && $obrazec === 'podatki'): ?>
            <p class="auth-error" role="alert"><?= e($napaka) ?></p>
        <?php endif; ?>
        <input type="hidden" name="obrazec" value="podatki">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <?php require __DIR__ . '/../../src/views/prodajalec/osebni-podatki.php'; ?>
        <button class="btn-details btn-submit" id="shrani-osebne-podatke">Shrani podatke</button>
    </form>

    <form method="post" class="auth-card auth-form">
        <h2>Sprememba gesla</h2>
        <?php if ($napaka && $obrazec === 'geslo'): ?>
            <p class="auth-error" role="alert"><?= e($napaka) ?></p>
        <?php endif; ?>
        <input type="hidden" name="obrazec" value="geslo">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="form-group">
            <label for="trenutno_geslo">Trenutno geslo</label>
            <input id="trenutno_geslo" name="trenutno_geslo" type="password" autocomplete="current-password" required>
        </div>
        <div class="form-group">
            <label for="novo_geslo">Novo geslo (vsaj 8 znakov)</label>
            <input id="novo_geslo" name="novo_geslo" type="password" minlength="8" autocomplete="new-password" required>
        </div>
        <div class="form-group">
            <label for="ponovitev">Ponovite novo geslo</label>
            <input id="ponovitev" name="ponovitev" type="password" minlength="8" autocomplete="new-password" required>
        </div>
        <button class="btn-details btn-submit">Spremeni geslo</button>
    </form>
</section>

<?php require __DIR__ . '/../../src/views/layout/footer.php'; ?>
