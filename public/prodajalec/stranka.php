<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/helpers/prodajalec.php';
require_once __DIR__ . '/../../src/helpers/users.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($id === false || ($id !== null && $id < 1)) {
    auth_deny_access(400, 'Neveljaven ID stranke.');
}

// Brez ID-ja odpremo prazen obrazec za novo stranko.
$stranka = null;
if ($id !== null) {
    $stranka = user_find_with_address($pdo, $id);
    if (!$stranka || (int) $stranka['id_vloge'] !== ROLE_STRANKA) {
        auth_deny_access(404, 'Stranka ne obstaja.');
    }
}

$ime = $stranka['ime'] ?? '';
$priimek = $stranka['priimek'] ?? '';
$email = $stranka['email'] ?? '';
$naslov = $stranka['naslov'] ?? ['ulica' => '', 'hisna_stevilka' => '', 'postna_stevilka' => ''];
$napaka = '';
$napakaGesla = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && filter_input(INPUT_POST, 'obrazec') === 'geslo') {
    if ($id === null) {
        auth_deny_access(400, 'Izberite obstoječo stranko.');
    }

    $novoGeslo = (string) filter_input(INPUT_POST, 'novo_geslo');
    $ponovitev = (string) filter_input(INPUT_POST, 'ponovitev');
    if ($novoGeslo !== $ponovitev) {
        $napakaGesla = 'Vneseni gesli se ne ujemata.';
    } else {
        $rezultat = user_staff_set_password($pdo, $prodajalec, $id, $novoGeslo);
        if ($rezultat['ok']) {
            $_SESSION['obvestilo_stranke'] = 'Geslo stranke je spremenjeno.';
            header('Location: stranke.php', true, 303);
            exit;
        }
        $napakaGesla = $rezultat['error'];
    }
    http_response_code(422);
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ime = trim((string) filter_input(INPUT_POST, 'ime'));
    $priimek = trim((string) filter_input(INPUT_POST, 'priimek'));
    $email = trim((string) filter_input(INPUT_POST, 'email'));
    $naslov = [
        'ulica' => trim((string) filter_input(INPUT_POST, 'ulica')),
        'hisna_stevilka' => trim((string) filter_input(INPUT_POST, 'hisna_stevilka')),
        'postna_stevilka' => trim((string) filter_input(INPUT_POST, 'postna_stevilka')),
    ];

    if ($id === null) {
        $geslo = (string) filter_input(INPUT_POST, 'geslo');
        $rezultat = user_staff_create_customer($pdo, $prodajalec, $ime, $priimek, $email, $geslo, $naslov, false);
    } else {
        $podatki = ['ime' => $ime, 'priimek' => $priimek, 'email' => $email];
        $rezultat = user_staff_update($pdo, $prodajalec, $id, $podatki, $naslov);
    }

    if ($rezultat['ok']) {
        $_SESSION['obvestilo_stranke'] = $id === null ? 'Stranka je dodana.' : 'Podatki stranke so shranjeni.';
        header('Location: stranke.php', true, 303);
        exit;
    }
    $napaka = $rezultat['error'];
    http_response_code(422);
}

$poste = user_list_postal_codes($pdo);
$pageTitle = $id === null ? 'Dodaj stranko' : 'Uredi stranko';
require __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="seller-catalog seller-edit">
    <p class="product-back"><a href="stranke.php">&larr; Nazaj na stranke</a></p>
    <h1 class="page-title"><?= e($pageTitle) ?></h1>
    <?php if ($napaka): ?>
        <p class="auth-error" role="alert"><?= e($napaka) ?></p>
    <?php endif; ?>

    <form method="post" class="auth-card auth-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <?php require __DIR__ . '/../../src/views/prodajalec/osebni-podatki.php'; ?>
        <?php if ($id === null): ?>
            <div class="form-group">
                <label for="geslo">Začetno geslo (vsaj 8 znakov)</label>
                <input id="geslo" name="geslo" type="password" minlength="8" autocomplete="new-password" required>
            </div>
        <?php endif; ?>
        <div class="form-row">
            <div class="form-group">
                <label for="ulica">Ulica</label>
                <input id="ulica" name="ulica" value="<?= e($naslov['ulica']) ?>" maxlength="100" required>
            </div>
            <div class="form-group">
                <label for="hisna_stevilka">Hišna številka</label>
                <input id="hisna_stevilka" name="hisna_stevilka" value="<?= e($naslov['hisna_stevilka']) ?>" maxlength="15" required>
            </div>
        </div>
        <div class="form-group">
            <label for="postna_stevilka">Pošta</label>
            <select id="postna_stevilka" name="postna_stevilka" required>
                <option value="">Izberite pošto</option>
                <?php foreach ($poste as $posta): ?>
                    <?php $stevilka = (string) $posta['postna_stevilka']; ?>
                    <option value="<?= e($stevilka) ?>"<?= $stevilka === $naslov['postna_stevilka'] ? ' selected' : '' ?>>
                        <?= e($stevilka . ' ' . $posta['naziv']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn-details btn-submit"><?= $id === null ? 'Dodaj stranko' : 'Shrani spremembe' ?></button>
    </form>

    <?php if ($id !== null): ?>
        <form method="post" class="auth-card auth-form">
            <h2>Sprememba gesla stranke</h2>
            <?php if ($napakaGesla): ?>
                <p class="auth-error" role="alert"><?= e($napakaGesla) ?></p>
            <?php endif; ?>
            <input type="hidden" name="obrazec" value="geslo">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <div class="form-group">
                <label for="novo_geslo">Novo geslo (vsaj 8 znakov)</label>
                <input id="novo_geslo" name="novo_geslo" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
            </div>
            <div class="form-group">
                <label for="ponovitev">Ponovite novo geslo</label>
                <input id="ponovitev" name="ponovitev" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
            </div>
            <button class="btn-details btn-submit">Spremeni geslo stranke</button>
        </form>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../../src/views/layout/footer.php'; ?>
