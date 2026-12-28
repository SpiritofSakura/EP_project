<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/users.php';

$pdo = db();
$admin = require_role( $pdo, [ROLE_ADMIN] );
$certFingerprint = get_client_cert_fingerprint() ?? '';

$flash = null;
if ( isset( $_SESSION['admin_flash'] ) && is_array( $_SESSION['admin_flash'] ) ) {
    $flash = $_SESSION['admin_flash'];
    unset( $_SESSION['admin_flash'] );
}

$ime = (string) $admin['ime'];
$priimek = (string) $admin['priimek'];
$email = (string) $admin['email'];

$generalError = null;
$profileError = null;
$passwordError = null;

if ( ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) === 'POST' ) {
    $csrf = $_POST['csrf_token'] ?? null;

    if ( ! csrf_verify( is_string( $csrf ) ? $csrf : null ) ) {
        $generalError = 'Neveljaven varnostni žeton obrazca. Osvežite stran in poskusite znova.';
    } else {
        $action = (string) ( $_POST['action'] ?? '' );

        if ( $action === 'update_profile' ) {
            $ime = (string) ( $_POST['ime'] ?? '' );
            $priimek = (string) ( $_POST['priimek'] ?? '' );
            $email = (string) ( $_POST['email'] ?? '' );

            $result = user_update_own_profile( $pdo, $admin, $ime, $priimek, $email, null );
            if ( $result['ok'] ) {
                $_SESSION['admin_flash'] = [
                    'type' => 'success',
                    'text' => 'Osebni podatki so bili uspešno posodobljeni.',
                ];
                header( 'Location: profil.php', true, 303 );
                exit;
            }
            $profileError = $result['error'] ?? 'Podatkov ni bilo mogoče shraniti.';
        } elseif ( $action === 'change_password' ) {
            $currentPassword = (string) ( $_POST['current_password'] ?? '' );
            $newPassword = (string) ( $_POST['new_password'] ?? '' );
            $confirmPassword = (string) ( $_POST['confirm_password'] ?? '' );

            $result = user_change_own_password(
                $pdo,
                (int) $admin['id_uporabnika'],
                $currentPassword,
                $newPassword,
                $confirmPassword
            );
            if ( $result['ok'] ) {
                $_SESSION['admin_flash'] = [
                    'type' => 'success',
                    'text' => 'Geslo je bilo uspešno spremenjeno.',
                ];
                header( 'Location: profil.php' );
                exit;
            }
            $passwordError = $result['error'] ?? 'Gesla ni bilo mogoče spremeniti.';
        } else {
            $generalError = 'Neznano dejanje obrazca.';
        }
    }
}

$pageTitle = 'Moj profil | Administrator | TMG power - EP Fitnes';

require __DIR__ . '/../../src/views/layout/header.php';
?>

<section style="max-width: 720px; margin: 2rem auto;">
    <p style="margin-bottom: 1rem;">
        <a href="index.php">&larr; Nazaj na administratorsko ploščo</a>
    </p>

    <h1>Moj profil in geslo</h1>

    <div id="sporocilo-admin-profila" data-osvezi-dodatek>
    <?php if ( $flash !== null && isset( $flash['text'] ) ): ?>
        <?php $isSuccess = ( $flash['type'] ?? '' ) === 'success'; ?>
        <div role="status" style="background: <?= $isSuccess ? '#dcfce7' : '#fee2e2' ?>; color: <?= $isSuccess ? '#166534' : '#991b1b' ?>; border: 1px solid <?= $isSuccess ? '#bbf7d0' : '#fecaca' ?>; padding: .75rem 1rem; border-radius: 6px; margin-bottom: 1.25rem;">
            <?= e( (string) $flash['text'] ) ?>
        </div>
    <?php endif; ?>

    <?php if ( $generalError !== null ): ?>
        <div role="alert" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: .75rem 1rem; border-radius: 6px; margin-bottom: 1.25rem;">
            <?= e( $generalError ) ?>
        </div>
    <?php endif; ?>

    </div>

    <div id="osebni-podatki-admina" tabindex="-1" data-osvezi style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 1.25rem; margin-bottom: 1.5rem;">
        <h2 style="margin-top: 0; font-size: 1.15rem;">Urejanje osebnih podatkov</h2>

        <?php if ( $profileError !== null ): ?>
            <div role="alert" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: .75rem 1rem; border-radius: 6px; margin-bottom: 1rem;">
                <?= e( $profileError ) ?>
            </div>
        <?php endif; ?>

        <form method="post" action="profil.php" data-ajax>
            <input type="hidden" name="csrf_token" value="<?= e( csrf_token() ) ?>">
            <input type="hidden" name="action" value="update_profile">

            <div style="margin-bottom: 1rem;">
                <label for="ime" style="display: block; font-weight: 600; margin-bottom: .35rem;">Ime</label>
                <input type="text" id="ime" name="ime" value="<?= e( $ime ) ?>" maxlength="50" required autocomplete="given-name"
                       style="width: 100%; padding: .6rem; box-sizing: border-box;">
            </div>

            <div style="margin-bottom: 1rem;">
                <label for="priimek" style="display: block; font-weight: 600; margin-bottom: .35rem;">Priimek</label>
                <input type="text" id="priimek" name="priimek" value="<?= e( $priimek ) ?>" maxlength="50" required autocomplete="family-name"
                       style="width: 100%; padding: .6rem; box-sizing: border-box;">
            </div>

            <div style="margin-bottom: 1rem;">
                <label for="email" style="display: block; font-weight: 600; margin-bottom: .35rem;">E-poštni naslov</label>
                <input type="email" id="email" name="email" value="<?= e( $email ) ?>" maxlength="255" required autocomplete="email"
                       style="width: 100%; padding: .6rem; box-sizing: border-box;">
            </div>

            <p style="font-size: .88rem; color: #475569; margin-bottom: 1rem;">
                Vloga (<strong>Administrator</strong>), status računa in povezani certifikat X.509 se na tem obrazcu ne spreminjajo.<br>
                Prstni odtis certifikata: <code style="word-break: break-all;"><?= e( $certFingerprint ) ?></code>
            </p>

            <button type="submit" id="shrani-osebne-podatke" style="padding: .65rem 1.25rem; cursor: pointer; font-weight: 600;">Shrani podatke</button>
        </form>
    </div>

    <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 1.25rem; margin-bottom: 1.5rem;">
        <h2 style="margin-top: 0; font-size: 1.15rem;">Sprememba gesla</h2>

        <?php if ( $passwordError !== null ): ?>
            <div role="alert" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: .75rem 1rem; border-radius: 6px; margin-bottom: 1rem;">
                <?= e( $passwordError ) ?>
            </div>
        <?php endif; ?>

        <form method="post" action="profil.php">
            <input type="hidden" name="csrf_token" value="<?= e( csrf_token() ) ?>">
            <input type="hidden" name="action" value="change_password">

            <div style="margin-bottom: 1rem;">
                <label for="current_password" style="display: block; font-weight: 600; margin-bottom: .35rem;">Trenutno geslo</label>
                <input type="password" id="current_password" name="current_password" required autocomplete="current-password"
                       style="width: 100%; padding: .6rem; box-sizing: border-box;">
            </div>

            <div style="margin-bottom: 1rem;">
                <label for="new_password" style="display: block; font-weight: 600; margin-bottom: .35rem;">Novo geslo</label>
                <input type="password" id="new_password" name="new_password" minlength="8" maxlength="72" required autocomplete="new-password"
                       style="width: 100%; padding: .6rem; box-sizing: border-box;">
            </div>

            <div style="margin-bottom: 1rem;">
                <label for="confirm_password" style="display: block; font-weight: 600; margin-bottom: .35rem;">Potrditev novega gesla</label>
                <input type="password" id="confirm_password" name="confirm_password" minlength="8" maxlength="72" required autocomplete="new-password"
                       style="width: 100%; padding: .6rem; box-sizing: border-box;">
            </div>

            <p style="font-size: .88rem; color: #475569; margin-bottom: 1rem;">
                Geslo mora imeti najmanj 8 znakov in največ 72 bajtov ter mora biti drugačno od trenutnega.
            </p>

            <button type="submit" style="padding: .65rem 1.25rem; cursor: pointer; font-weight: 600;">Spremeni geslo</button>
        </form>
    </div>

    <form method="post" action="../auth/odjava.php">
        <input type="hidden" name="csrf_token" value="<?= e( csrf_token() ) ?>">
        <button type="submit" style="padding: .6rem 1.2rem; cursor: pointer;">Odjava</button>
    </form>
</section>

<?php
$footerPath = __DIR__ . '/../../src/views/layout/footer.php';
if ( is_file( $footerPath ) ) {
    require $footerPath;
} else {
    echo '</main></body></html>';
}
