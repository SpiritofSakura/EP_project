<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/auth.php';
require_once __DIR__ . '/../../src/helpers/users.php';

$pdo = db();
$customer = require_role($pdo, [ROLE_STRANKA]);
$idUporabnika = (int) $customer['id_uporabnika'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? null;
    if (!csrf_verify(is_string($csrf) ? $csrf : null)) {
        auth_deny_access(403, 'Neveljaven varnostni žeton obrazca.');
    }

    $akcija = is_string($_POST['akcija'] ?? null) ? trim($_POST['akcija']) : '';

    if ($akcija === 'posodobi_profil') {
        $ime = is_string($_POST['ime'] ?? null) ? trim($_POST['ime']) : '';
        $priimek = is_string($_POST['priimek'] ?? null) ? trim($_POST['priimek']) : '';
        $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        $ulica = is_string($_POST['ulica'] ?? null) ? trim($_POST['ulica']) : '';
        $hisnaStevilka = is_string($_POST['hisna_stevilka'] ?? null) ? trim($_POST['hisna_stevilka']) : '';
        $postnaStevilka = is_string($_POST['postna_stevilka'] ?? null) ? trim($_POST['postna_stevilka']) : '';

        $naslovVnos = [
            'ulica' => $ulica,
            'hisna_stevilka' => $hisnaStevilka,
            'postna_stevilka' => $postnaStevilka,
        ];

        try {
            $rezultat = user_update_own_profile(
                $pdo,
                $customer,
                $ime,
                $priimek,
                $email,
                $naslovVnos
            );

            if ($rezultat['ok']) {
                $_SESSION['ime'] = $ime;
                unset($_SESSION['profil_stari_vnos']);

                $_SESSION['profil_uspeh'] = $rezultat['email_changed']
                    ? 'Podatki profila so bili shranjeni. E-poštni naslov je bil spremenjen in je označen kot nepotrjen.'
                    : 'Podatki profila in naslov za dostavo so bili uspešno shranjeni.';
            } else {
                $_SESSION['profil_napaka'] = (string) ($rezultat['error'] ?? 'Podatkov ni bilo mogoče shraniti.');
                $_SESSION['profil_stari_vnos'] = [
                    'ime' => $ime,
                    'priimek' => $priimek,
                    'email' => $email,
                    'ulica' => $ulica,
                    'hisna_stevilka' => $hisnaStevilka,
                    'postna_stevilka' => $postnaStevilka,
                ];
            }
        } catch (Throwable $e) {
            error_log('Napaka pri posodabljanju profila: ' . $e->getMessage());
            $_SESSION['profil_napaka'] = 'Podatkov trenutno ni bilo mogoče shraniti. Poskusite znova pozneje.';
            $_SESSION['profil_stari_vnos'] = [
                'ime' => $ime,
                'priimek' => $priimek,
                'email' => $email,
                'ulica' => $ulica,
                'hisna_stevilka' => $hisnaStevilka,
                'postna_stevilka' => $postnaStevilka,
            ];
        }

        header('Location: profil.php', true, 303);
        exit;
    }

    if ($akcija === 'spremeni_geslo') {
        $trenutnoGeslo = is_string($_POST['trenutno_geslo'] ?? null) ? $_POST['trenutno_geslo'] : '';
        $novoGeslo = is_string($_POST['novo_geslo'] ?? null) ? $_POST['novo_geslo'] : '';
        $potrdiGeslo = is_string($_POST['potrdi_geslo'] ?? null) ? $_POST['potrdi_geslo'] : '';

        try {
            $rezultat = user_change_own_password(
                $pdo,
                $idUporabnika,
                $trenutnoGeslo,
                $novoGeslo,
                $potrdiGeslo
            );

            if ($rezultat['ok']) {
                $_SESSION['geslo_uspeh'] = 'Geslo je bilo uspešno spremenjeno.';
            } else {
                $_SESSION['geslo_napaka'] = (string) ($rezultat['error'] ?? 'Gesla ni bilo mogoče spremeniti.');
            }
        } catch (Throwable $e) {
            error_log('Napaka pri spremembi gesla: ' . $e->getMessage());
            $_SESSION['geslo_napaka'] = 'Gesla trenutno ni bilo mogoče spremeniti. Poskusite znova pozneje.';
        }

        header('Location: profil.php#geslo');
        exit;
    }

    header('Location: profil.php');
    exit;
}

$profilUspeh = null;
if (isset($_SESSION['profil_uspeh']) && is_string($_SESSION['profil_uspeh'])) {
    $profilUspeh = $_SESSION['profil_uspeh'];
    unset($_SESSION['profil_uspeh']);
}

$profilNapaka = null;
if (isset($_SESSION['profil_napaka']) && is_string($_SESSION['profil_napaka'])) {
    $profilNapaka = $_SESSION['profil_napaka'];
    unset($_SESSION['profil_napaka']);
}

$stariVnos = null;
if (isset($_SESSION['profil_stari_vnos']) && is_array($_SESSION['profil_stari_vnos'])) {
    $stariVnos = $_SESSION['profil_stari_vnos'];
    unset($_SESSION['profil_stari_vnos']);
}

$gesloUspeh = null;
if (isset($_SESSION['geslo_uspeh']) && is_string($_SESSION['geslo_uspeh'])) {
    $gesloUspeh = $_SESSION['geslo_uspeh'];
    unset($_SESSION['geslo_uspeh']);
}

$gesloNapaka = null;
if (isset($_SESSION['geslo_napaka']) && is_string($_SESSION['geslo_napaka'])) {
    $gesloNapaka = $_SESSION['geslo_napaka'];
    unset($_SESSION['geslo_napaka']);
}

$uporabnik = null;
$poste = [];
$napakaBaze = false;

try {
    $uporabnik = user_find_with_address($pdo, $idUporabnika);
    $poste = user_list_postal_codes($pdo);
} catch (PDOException $e) {
    error_log('Napaka pri branju profila stranke: ' . $e->getMessage());
    $napakaBaze = true;
}

$naslov = is_array($uporabnik['naslov'] ?? null) ? $uporabnik['naslov'] : null;

$vrednosti = [
    'ime' => (string) ($stariVnos['ime'] ?? ($uporabnik['ime'] ?? '')),
    'priimek' => (string) ($stariVnos['priimek'] ?? ($uporabnik['priimek'] ?? '')),
    'email' => (string) ($stariVnos['email'] ?? ($uporabnik['email'] ?? '')),
    'ulica' => (string) ($stariVnos['ulica'] ?? ($naslov['ulica'] ?? '')),
    'hisna_stevilka' => (string) ($stariVnos['hisna_stevilka'] ?? ($naslov['hisna_stevilka'] ?? '')),
    'postna_stevilka' => (string) ($stariVnos['postna_stevilka'] ?? ($naslov['postna_stevilka'] ?? '')),
];

$pageTitle = 'Moj profil – TMG power';
require_once __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="cart-page">
    <div class="cart-header">
        <h1>Moj profil</h1>
        <a href="../index.php" class="btn-details">← Nazaj na katalog</a>
    </div>

    <?php if ($napakaBaze || $uporabnik === null): ?>
        <p class="empty-msg">Profila trenutno ni mogoče prikazati. Poskusite znova pozneje.</p>
    <?php else: ?>
        <div class="profile-grid">
            <div class="profile-card" id="osebni-podatki-stranke" tabindex="-1" data-osvezi>
                <h2>Osebni podatki in naslov za dostavo</h2>

                <?php if ($profilUspeh !== null): ?>
                    <div class="checkout-notice checkout-notice-success" role="status">
                        <?= e($profilUspeh) ?>
                    </div>
                <?php endif; ?>

                <?php if ($profilNapaka !== null): ?>
                    <div class="checkout-notice checkout-notice-error" role="alert">
                        <?= e($profilNapaka) ?>
                    </div>
                <?php endif; ?>

                <?php if ($naslov === null): ?>
                    <div class="checkout-notice checkout-notice-warning">
                        Naslov za dostavo še ni vpisan. Izpolnite spodnja polja, da boste lahko oddali naročilo.
                    </div>
                <?php endif; ?>

                <form method="post" action="profil.php" class="auth-form" data-ajax>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="akcija" value="posodobi_profil">

                    <div class="form-row">
                        <div class="form-group">
                            <label for="profil-ime">Ime</label>
                            <input
                                type="text"
                                id="profil-ime"
                                name="ime"
                                value="<?= e($vrednosti['ime']) ?>"
                                maxlength="50"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="profil-priimek">Priimek</label>
                            <input
                                type="text"
                                id="profil-priimek"
                                name="priimek"
                                value="<?= e($vrednosti['priimek']) ?>"
                                maxlength="50"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="profil-email">E-poštni naslov</label>
                        <input
                            type="email"
                            id="profil-email"
                            name="email"
                            value="<?= e($vrednosti['email']) ?>"
                            maxlength="255"
                            required
                        >
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="profil-ulica">Ulica</label>
                            <input
                                type="text"
                                id="profil-ulica"
                                name="ulica"
                                value="<?= e($vrednosti['ulica']) ?>"
                                maxlength="100"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="profil-hisna">Hišna številka</label>
                            <input
                                type="text"
                                id="profil-hisna"
                                name="hisna_stevilka"
                                value="<?= e($vrednosti['hisna_stevilka']) ?>"
                                maxlength="15"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="profil-posta">Pošta</label>
                        <select id="profil-posta" name="postna_stevilka" required>
                            <option value="">-- Izberite pošto --</option>
                            <?php foreach ($poste as $p): ?>
                                <?php
                                $ps = (string) $p['postna_stevilka'];
                                $nazivPoste = (string) $p['naziv'];
                                ?>
                                <option value="<?= e($ps) ?>" <?= $vrednosti['postna_stevilka'] === $ps ? 'selected' : '' ?>>
                                    <?= e($ps . ' ' . $nazivPoste) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" class="btn-details btn-submit">Shrani spremembe</button>
                </form>
            </div>

            <div class="profile-card" id="geslo">
                <h2>Sprememba gesla</h2>

                <?php if ($gesloUspeh !== null): ?>
                    <div class="checkout-notice checkout-notice-success" role="status">
                        <?= e($gesloUspeh) ?>
                    </div>
                <?php endif; ?>

                <?php if ($gesloNapaka !== null): ?>
                    <div class="checkout-notice checkout-notice-error" role="alert">
                        <?= e($gesloNapaka) ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="profil.php" class="auth-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="akcija" value="spremeni_geslo">

                    <div class="form-group">
                        <label for="trenutno-geslo">Trenutno geslo</label>
                        <input
                            type="password"
                            id="trenutno-geslo"
                            name="trenutno_geslo"
                            autocomplete="current-password"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="novo-geslo">Novo geslo</label>
                        <input
                            type="password"
                            id="novo-geslo"
                            name="novo_geslo"
                            minlength="8"
                            autocomplete="new-password"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="potrdi-geslo">Potrditev novega gesla</label>
                        <input
                            type="password"
                            id="potrdi-geslo"
                            name="potrdi_geslo"
                            minlength="8"
                            autocomplete="new-password"
                            required
                        >
                    </div>

                    <label class="show-password">
                        <input
                            type="checkbox"
                            onchange="document.querySelectorAll('#geslo input[type=password], #geslo input[data-pw]').forEach(function(el){ el.dataset.pw = '1'; el.type = this.checked ? 'text' : 'password'; }, this)"
                        >
                        Prikaži gesla
                    </label>

                    <button type="submit" class="btn-details btn-submit">Spremeni geslo</button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../../src/views/layout/footer.php'; ?>

