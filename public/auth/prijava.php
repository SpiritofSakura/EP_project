<?php
declare(strict_types=1);

ini_set('pcre.jit', '0');

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/auth.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

auth_start_session();
$pdo = db();

$existingUser = current_user( $pdo );
if ( $existingUser !== null ) {
    header( 'Location: ' . redirect_for_role( (int) $existingUser['id_vloge'] ) );
    exit;
}

$error = null;
$email = '';

if ( ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) === 'POST' ) {
    $email = trim( (string) ( $_POST['email'] ?? '' ) );
    $password = (string) ( $_POST['password'] ?? '' );
    $csrf = $_POST['csrf_token'] ?? null;

    if ( ! csrf_verify( is_string( $csrf ) ? $csrf : null ) ) {
        $error = 'Neveljaven varnostni žeton obrazca. Osvežite stran in poskusite znova.';
    } else {
        $result = attempt_login( $pdo, $email, $password );
        if ( $result['ok'] && $result['user'] !== null ) {
            header( 'Location: ' . redirect_for_role( (int) $result['user']['id_vloge'] ) );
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

    <?php if ( $error !== null ): ?>
        <div role="alert" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: .75rem 1rem; border-radius: 6px; margin-bottom: 1rem;">
            <?= e( (string) $error ) ?>
        </div>
    <?php endif; ?>

    <form method="post" action="">
        <input type="hidden" name="csrf_token" value="<?= e( csrf_token() ) ?>">

        <div style="margin-bottom: 1rem;">
            <label for="email" style="display: block; font-weight: 600; margin-bottom: .35rem;">E-poštni naslov</label>
            <input type="email" id="email" name="email" value="<?= e( $email ) ?>" maxlength="255" required autocomplete="email"
                   style="width: 100%; padding: .6rem; box-sizing: border-box;">
        </div>

        <div style="margin-bottom: 1rem;">
            <label for="password" style="display: block; font-weight: 600; margin-bottom: .35rem;">Geslo</label>
            <input type="password" id="password" name="password" required autocomplete="current-password"
                   style="width: 100%; padding: .6rem; box-sizing: border-box;">
            <label class="show-password" style="display: inline-flex; align-items: center; gap: .4rem; margin-top: .45rem; font-size: .9rem; cursor: pointer;">
                <input type="checkbox" onclick="document.getElementById('password').type = this.checked ? 'text' : 'password';">
                Prikaži geslo
            </label>
        </div>

        <button type="submit" style="width: 100%; padding: .75rem; cursor: pointer; font-weight: 600;">Prijava</button>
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
$footerPath = __DIR__ . '/../../src/views/layout/footer.php';
if ( is_file( $footerPath ) ) {
    require $footerPath;
} else {
    echo '</main></body></html>';
}
