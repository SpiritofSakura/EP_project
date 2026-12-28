<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/certs.php';

$pdo = db();
$admin = require_role( $pdo, [ROLE_ADMIN] );

$ime = '';
$priimek = '';
$email = '';
$fingerprint = '';
$error = null;

if ( ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) === 'POST' ) {
    $csrf = $_POST['csrf_token'] ?? null;

    $ime = (string) ( $_POST['ime'] ?? '' );
    $priimek = (string) ( $_POST['priimek'] ?? '' );
    $email = (string) ( $_POST['email'] ?? '' );
    $password = (string) ( $_POST['password'] ?? '' );
    $confirmPassword = (string) ( $_POST['confirm_password'] ?? '' );
    $fingerprint = (string) ( $_POST['fingerprint'] ?? '' );

    if ( ! csrf_verify( is_string( $csrf ) ? $csrf : null ) ) {
        $error = 'Neveljaven varnostni žeton obrazca. Osvežite stran in poskusite znova.';
    } elseif ( $password !== $confirmPassword ) {
        $error = 'Geslo in potrditev gesla se ne ujemata.';
    } else {
        $result = user_staff_create_seller_with_cert(
            $pdo,
            $admin,
            $ime,
            $priimek,
            $email,
            $password,
            $fingerprint
        );
        if ( $result['ok'] && $result['id_uporabnika'] !== null ) {
            $_SESSION['admin_flash'] = [
                'type' => 'success',
                'text' => 'Račun prodajalca je bil uspešno ustvarjen.',
            ];
            header( 'Location: prodajalec.php?id=' . (int) $result['id_uporabnika'] );
            exit;
        }
        $error = $result['error'] ?? 'Računa prodajalca ni bilo mogoče ustvariti.';
    }
}

$pageTitle = 'Nov prodajalec | Administrator | TMG power - EP Fitnes';

require __DIR__ . '/../../src/views/layout/header.php';
?>

<section style="max-width: 720px; margin: 2rem auto;">
    <p style="margin-bottom: 1rem;">
        <a href="prodajalci.php">&larr; Nazaj na seznam prodajalcev</a>
        &nbsp;|&nbsp;
        <a href="index.php">Administratorska plošča</a>
    </p>

    <h1>Dodaj novega prodajalca</h1>
    <p style="color: #475569; margin-bottom: 1.25rem;">
        Nov račun bo ustvarjen izključno z vlogo <strong>prodajalec</strong> in statusom <strong>aktiven</strong>. Za prijavo bo prodajalec potreboval še aktiven osebni certifikat X.509.
    </p>

    <?php if ( $error !== null ): ?>
        <div role="alert" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: .75rem 1rem; border-radius: 6px; margin-bottom: 1.25rem;">
            <?= e( $error ) ?>
        </div>
    <?php endif; ?>

    <form method="post" action="prodajalec-nov.php" style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 1.25rem; background: #fff;">
        <input type="hidden" name="csrf_token" value="<?= e( csrf_token() ) ?>">

        <div style="margin-bottom: 1rem;">
            <label for="ime" style="display: block; font-weight: 600; margin-bottom: .35rem;">Ime</label>
            <input type="text" id="ime" name="ime" value="<?= e( $ime ) ?>" maxlength="50" required autocomplete="off"
                   style="width: 100%; padding: .6rem; box-sizing: border-box;">
        </div>

        <div style="margin-bottom: 1rem;">
            <label for="priimek" style="display: block; font-weight: 600; margin-bottom: .35rem;">Priimek</label>
            <input type="text" id="priimek" name="priimek" value="<?= e( $priimek ) ?>" maxlength="50" required autocomplete="off"
                   style="width: 100%; padding: .6rem; box-sizing: border-box;">
        </div>

        <div style="margin-bottom: 1rem;">
            <label for="email" style="display: block; font-weight: 600; margin-bottom: .35rem;">E-poštni naslov</label>
            <input type="email" id="email" name="email" value="<?= e( $email ) ?>" maxlength="255" required autocomplete="off"
                   style="width: 100%; padding: .6rem; box-sizing: border-box;">
        </div>

        <div style="margin-bottom: 1rem;">
            <label for="password" style="display: block; font-weight: 600; margin-bottom: .35rem;">Začetno geslo</label>
            <input type="password" id="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password"
                   style="width: 100%; padding: .6rem; box-sizing: border-box;">
        </div>

        <div style="margin-bottom: 1rem;">
            <label for="confirm_password" style="display: block; font-weight: 600; margin-bottom: .35rem;">Potrditev gesla</label>
            <input type="password" id="confirm_password" name="confirm_password" minlength="8" maxlength="72" required autocomplete="new-password"
                   style="width: 100%; padding: .6rem; box-sizing: border-box;">
        </div>

        <div style="margin-bottom: 1.25rem;">
            <label for="fingerprint" style="display: block; font-weight: 600; margin-bottom: .35rem;">Začetni certifikat X.509 — SHA-256 prstni odtis (neobvezno)</label>
            <input type="text" id="fingerprint" name="fingerprint" value="<?= e( $fingerprint ) ?>" maxlength="128" autocomplete="off"
                   placeholder="64 znakov (0-9, a-f), npr. iz izpisa openssl"
                   style="width: 100%; padding: .6rem; box-sizing: border-box; font-family: monospace;">
            <small style="display: block; margin-top: .3rem; color: #64748b;">
                Dvopičja in presledki se ob shranjevanju samodejno odstranijo. Certifikat lahko dodate tudi kasneje na pregledu prodajalca.
            </small>
        </div>

        <button type="submit" style="padding: .65rem 1.25rem; background: #0f172a; color: #fff; border: none; border-radius: 6px; cursor: pointer; font-weight: 600;">
            Ustvari prodajalca
        </button>
    </form>
</section>

<?php
$footerPath = __DIR__ . '/../../src/views/layout/footer.php';
if ( is_file( $footerPath ) ) {
    require $footerPath;
} else {
    echo '</main></body></html>';
}
