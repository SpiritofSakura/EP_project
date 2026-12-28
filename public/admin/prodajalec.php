<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/certs.php';

$pdo = db();
$admin = require_role( $pdo, [ROLE_ADMIN] );

$rawId = $_GET['id'] ?? '';
if ( ! is_string( $rawId ) || preg_match( '/\A[1-9]\d*\z/', $rawId ) !== 1 ) {
    auth_deny_access( 400, 'Neveljaven identifikator prodajalca.' );
}

$sellerId = filter_var( $rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]] );
if ( $sellerId === false ) {
    auth_deny_access( 400, 'Neveljaven identifikator prodajalca.' );
}

$seller = user_find_by_id( $pdo, $sellerId );
if ( $seller === null || (int) $seller['id_vloge'] !== ROLE_PRODAJALEC ) {
    auth_deny_access( 404, 'Račun prodajalca ne obstaja.' );
}

$flash = null;
if ( isset( $_SESSION['admin_flash'] ) && is_array( $_SESSION['admin_flash'] ) ) {
    $flash = $_SESSION['admin_flash'];
    unset( $_SESSION['admin_flash'] );
}

$editIme = (string) $seller['ime'];
$editPriimek = (string) $seller['priimek'];
$editEmail = (string) $seller['email'];
$editEmailVerified = (int) $seller['email_potrjen'] === 1;
$certInput = '';

$generalError = null;
$profileError = null;
$statusError = null;
$passwordError = null;
$certError = null;

if ( ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) === 'POST' ) {
    $csrf = $_POST['csrf_token'] ?? null;

    if ( ! csrf_verify( is_string( $csrf ) ? $csrf : null ) ) {
        $generalError = 'Neveljaven varnostni žeton obrazca. Osvežite stran in poskusite znova.';
    } else {
        $action = (string) ( $_POST['action'] ?? '' );

        if ( $action === 'update_seller' ) {
            $editIme = (string) ( $_POST['ime'] ?? '' );
            $editPriimek = (string) ( $_POST['priimek'] ?? '' );
            $editEmail = (string) ( $_POST['email'] ?? '' );
            $editEmailVerified = isset( $_POST['email_potrjen'] );

            if ( mb_strlen( trim( $editIme ), 'UTF-8' ) > 50 ) {
                $profileError = 'Vnesite veljavno ime (največ 50 znakov).';
            } elseif ( mb_strlen( trim( $editPriimek ), 'UTF-8' ) > 50 ) {
                $profileError = 'Vnesite veljaven priimek (največ 50 znakov).';
            } else {
                $result = user_staff_update(
                    $pdo,
                    $admin,
                    $sellerId,
                    [
                        'ime' => $editIme,
                        'priimek' => $editPriimek,
                        'email' => $editEmail,
                        'email_potrjen' => $editEmailVerified ? 1 : 0,
                    ],
                    null
                );
                if ( $result['ok'] ) {
                    $_SESSION['admin_flash'] = [
                        'type' => 'success',
                        'text' => 'Podatki prodajalca so bili posodobljeni.',
                    ];
                    header( 'Location: prodajalec.php?id=' . $sellerId );
                    exit;
                }
                $profileError = $result['error'] ?? 'Podatkov prodajalca ni bilo mogoče shraniti.';
            }
        } elseif ( $action === 'set_active' ) {
            $rawActive = $_POST['active'] ?? '';
            if ( $rawActive !== '0' && $rawActive !== '1' ) {
                $statusError = 'Neveljavna vrednost statusa računa.';
            } else {
                $newActive = ( $rawActive === '1' );
                $result = user_staff_set_active( $pdo, $admin, $sellerId, $newActive );
                if ( $result['ok'] ) {
                    $_SESSION['admin_flash'] = [
                        'type' => 'success',
                        'text' => $newActive
                            ? 'Račun prodajalca je bil ponovno aktiviran.'
                            : 'Račun prodajalca je bil deaktiviran (mehki izbris).',
                    ];
                    header( 'Location: prodajalec.php?id=' . $sellerId );
                    exit;
                }
                $statusError = $result['error'] ?? 'Statusa računa ni bilo mogoče spremeniti.';
            }
        } elseif ( $action === 'set_password' ) {
            $newPassword = (string) ( $_POST['new_password'] ?? '' );
            $confirmPassword = (string) ( $_POST['confirm_password'] ?? '' );

            if ( $newPassword !== $confirmPassword ) {
                $passwordError = 'Novo geslo in potrditev gesla se ne ujemata.';
            } else {
                $result = user_staff_set_password( $pdo, $admin, $sellerId, $newPassword );
                if ( $result['ok'] ) {
                    $_SESSION['admin_flash'] = [
                        'type' => 'success',
                        'text' => 'Geslo prodajalca je bilo uspešno ponastavljeno.',
                    ];
                    header( 'Location: prodajalec.php?id=' . $sellerId );
                    exit;
                }
                $passwordError = $result['error'] ?? 'Gesla ni bilo mogoče ponastaviti.';
            }
        } elseif ( $action === 'add_cert' ) {
            $certInput = (string) ( $_POST['fingerprint'] ?? '' );
            $certActive = isset( $_POST['cert_active'] );

            $result = cert_add_for_seller( $pdo, $admin, $sellerId, $certInput, $certActive );
            if ( $result['ok'] ) {
                $_SESSION['admin_flash'] = [
                    'type' => 'success',
                    'text' => 'Certifikat X.509 je bil uspešno dodan prodajalcu.',
                ];
                header( 'Location: prodajalec.php?id=' . $sellerId );
                exit;
            }
            $certError = $result['error'] ?? 'Certifikata ni bilo mogoče dodati.';
        } elseif ( $action === 'set_cert_active' ) {
            $rawCertId = $_POST['id_certifikata'] ?? '';
            $rawActive = $_POST['active'] ?? '';

            if ( ! is_string( $rawCertId ) || preg_match( '/\A[1-9]\d*\z/', $rawCertId ) !== 1 ) {
                $certError = 'Neveljaven identifikator certifikata.';
            } elseif ( $rawActive !== '0' && $rawActive !== '1' ) {
                $certError = 'Neveljavna vrednost statusa certifikata.';
            } else {
                $certId = (int) $rawCertId;
                $newActive = ( $rawActive === '1' );
                $result = cert_set_active_for_seller( $pdo, $admin, $sellerId, $certId, $newActive );
                if ( $result['ok'] ) {
                    $_SESSION['admin_flash'] = [
                        'type' => 'success',
                        'text' => $newActive
                            ? 'Certifikat X.509 je bil aktiviran.'
                            : 'Certifikat X.509 je bil deaktiviran.',
                    ];
                    header( 'Location: prodajalec.php?id=' . $sellerId );
                    exit;
                }
                $certError = $result['error'] ?? 'Statusa certifikata ni bilo mogoče spremeniti.';
            }
        } else {
            $generalError = 'Neznano dejanje obrazca.';
        }
    }

    $seller = user_find_by_id( $pdo, $sellerId ) ?? $seller;
}

$certificates = cert_list_for_user( $pdo, $sellerId );
$activeCertCount = 0;
foreach ( $certificates as $cert ) {
    if ( (int) $cert['aktiven'] === 1 ) {
        $activeCertCount++;
    }
}

$isActive = (int) $seller['aktiven'] === 1;
$isEmailVerified = (int) $seller['email_potrjen'] === 1;
$canLogin = $isActive && $activeCertCount > 0;

$pageTitle = 'Urejanje prodajalca | Administrator | TMG power - EP Fitnes';

require __DIR__ . '/../../src/views/layout/header.php';
?>

<section style="max-width: 860px; margin: 2rem auto;">
    <p style="margin-bottom: 1rem;">
        <a href="prodajalci.php">&larr; Nazaj na seznam prodajalcev</a>
        &nbsp;|&nbsp;
        <a href="index.php">Administratorska plošča</a>
    </p>

    <h1><?= e( (string) $seller['ime'] . ' ' . (string) $seller['priimek'] ) ?></h1>

    <div id="sporocila-prodajalca" data-osvezi-dodatek>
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

    <div id="stanje-prodajalca" tabindex="-1" data-osvezi style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 1.25rem; margin-bottom: 1.5rem;">
        <h2 style="margin-top: 0; font-size: 1.15rem;">Pregled stanja računa</h2>
        <dl style="display: grid; grid-template-columns: max-content 1fr; gap: .6rem 1.5rem; margin: 0;">
            <dt style="font-weight: 600;">ID uporabnika:</dt>
            <dd style="margin: 0;"><?= $sellerId ?></dd>

            <dt style="font-weight: 600;">Vloga:</dt>
            <dd style="margin: 0;">Prodajalec</dd>

            <dt style="font-weight: 600;">Status računa:</dt>
            <dd style="margin: 0;">
                <?php if ( $isActive ): ?>
                    <span style="display: inline-block; padding: .18rem .55rem; font-size: .82rem; font-weight: 600; border-radius: 999px; background: #dcfce7; color: #166534; border: 1px solid #bbf7d0;">Aktiven</span>
                <?php else: ?>
                    <span style="display: inline-block; padding: .18rem .55rem; font-size: .82rem; font-weight: 600; border-radius: 999px; background: #fee2e2; color: #991b1b; border: 1px solid #fecaca;">Deaktiviran</span>
                <?php endif; ?>
            </dd>

            <dt style="font-weight: 600;">E-pošta potrjena:</dt>
            <dd style="margin: 0;"><?= $isEmailVerified ? 'Da' : 'Ne' ?></dd>

            <dt style="font-weight: 600;">Aktivni certifikati:</dt>
            <dd style="margin: 0;"><?= $activeCertCount ?> / <?= count( $certificates ) ?></dd>

            <dt style="font-weight: 600;">Možnost prijave:</dt>
            <dd style="margin: 0;">
                <?= $canLogin ? 'Omogočena (aktiven račun in aktiven certifikat X.509)' : 'Onemogočena (potreben je aktiven račun in vsaj en aktiven certifikat X.509)' ?>
            </dd>
        </dl>

        <?php if ( $statusError !== null ): ?>
            <div role="alert" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: .75rem 1rem; border-radius: 6px; margin-top: 1rem;">
                <?= e( $statusError ) ?>
            </div>
        <?php endif; ?>

        <form method="post" action="prodajalec.php?id=<?= $sellerId ?>" data-ajax style="margin-top: 1rem;">
            <input type="hidden" name="csrf_token" value="<?= e( csrf_token() ) ?>">
            <input type="hidden" name="action" value="set_active">
            <input type="hidden" name="active" value="<?= $isActive ? '0' : '1' ?>">
            <?php if ( $isActive ): ?>
                <button type="submit" id="preklopi-status-prodajalca" style="padding: .55rem 1rem; background: #991b1b; color: #fff; border: none; border-radius: 6px; cursor: pointer; font-weight: 600;">
                    Deaktiviraj račun
                </button>
                <span style="font-size: .86rem; color: #64748b; margin-left: .5rem;">
                    Račun ostane v bazi (brez brisanja), aktivna seja pa se takoj prekine.
                </span>
            <?php else: ?>
                <button type="submit" id="preklopi-status-prodajalca" style="padding: .55rem 1rem; background: #166534; color: #fff; border: none; border-radius: 6px; cursor: pointer; font-weight: 600;">
                    Ponovno aktiviraj račun
                </button>
            <?php endif; ?>
        </form>
    </div>

    <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 1.25rem; margin-bottom: 1.5rem; background: #fff;">
        <h2 style="margin-top: 0; font-size: 1.15rem;">Urejanje podatkov prodajalca</h2>

        <?php if ( $profileError !== null ): ?>
            <div role="alert" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: .75rem 1rem; border-radius: 6px; margin-bottom: 1rem;">
                <?= e( $profileError ) ?>
            </div>
        <?php endif; ?>

        <form method="post" action="prodajalec.php?id=<?= $sellerId ?>">
            <input type="hidden" name="csrf_token" value="<?= e( csrf_token() ) ?>">
            <input type="hidden" name="action" value="update_seller">

            <div style="margin-bottom: 1rem;">
                <label for="ime" style="display: block; font-weight: 600; margin-bottom: .35rem;">Ime</label>
                <input type="text" id="ime" name="ime" value="<?= e( $editIme ) ?>" maxlength="50" required
                       style="width: 100%; padding: .6rem; box-sizing: border-box;">
            </div>

            <div style="margin-bottom: 1rem;">
                <label for="priimek" style="display: block; font-weight: 600; margin-bottom: .35rem;">Priimek</label>
                <input type="text" id="priimek" name="priimek" value="<?= e( $editPriimek ) ?>" maxlength="50" required
                       style="width: 100%; padding: .6rem; box-sizing: border-box;">
            </div>

            <div style="margin-bottom: 1rem;">
                <label for="email" style="display: block; font-weight: 600; margin-bottom: .35rem;">E-poštni naslov</label>
                <input type="email" id="email" name="email" value="<?= e( $editEmail ) ?>" maxlength="255" required
                       style="width: 100%; padding: .6rem; box-sizing: border-box;">
            </div>

            <div style="margin-bottom: 1rem;">
                <label style="display: inline-flex; align-items: center; gap: .45rem; cursor: pointer;">
                    <input type="checkbox" name="email_potrjen" value="1"<?= $editEmailVerified ? ' checked' : '' ?>>
                    <span>E-poštni naslov potrjen</span>
                </label>
            </div>

            <button type="submit" style="padding: .6rem 1.15rem; background: #0f172a; color: #fff; border: none; border-radius: 6px; cursor: pointer; font-weight: 600;">
                Shrani podatke
            </button>
        </form>
    </div>

    <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 1.25rem; margin-bottom: 1.5rem; background: #fff;">
        <div id="seznam-certifikatov" data-osvezi-dodatek>
        <h2 style="margin-top: 0; font-size: 1.15rem;">Certifikati X.509 (<?= count( $certificates ) ?>)</h2>

        <?php if ( $certError !== null ): ?>
            <div role="alert" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: .75rem 1rem; border-radius: 6px; margin-bottom: 1rem;">
                <?= e( $certError ) ?>
            </div>
        <?php endif; ?>

        <?php if ( empty( $certificates ) ): ?>
            <p style="color: #475569; margin-bottom: 1.25rem;">
                Temu prodajalcu še ni dodeljen noben osebni certifikat X.509.
            </p>
        <?php else: ?>
            <div style="overflow-x: auto; margin-bottom: 1.25rem;">
                <table style="width: 100%; border-collapse: collapse; text-align: left;">
                    <thead>
                        <tr style="background: #f1f5f9; border-bottom: 1px solid #e2e8f0;">
                            <th style="padding: .65rem .75rem; white-space: nowrap;">ID</th>
                            <th style="padding: .65rem .75rem;">SHA-256 prstni odtis</th>
                            <th style="padding: .65rem .75rem; white-space: nowrap;">Status</th>
                            <th style="padding: .65rem .75rem; white-space: nowrap;">Dejanje</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $certificates as $cert ): ?>
                            <?php
                            $certId = (int) $cert['id_certifikata'];
                            $certActive = (int) $cert['aktiven'] === 1;
                            ?>
                            <tr style="border-bottom: 1px solid #e2e8f0;">
                                <td style="padding: .65rem .75rem;"><?= $certId ?></td>
                                <td style="padding: .65rem .75rem;">
                                    <code style="word-break: break-all; font-size: .86rem;"><?= e( (string) $cert['fingerprint'] ) ?></code>
                                </td>
                                <td style="padding: .65rem .75rem; white-space: nowrap;">
                                    <?php if ( $certActive ): ?>
                                        <span style="display: inline-block; padding: .18rem .55rem; font-size: .82rem; font-weight: 600; border-radius: 999px; background: #dcfce7; color: #166534; border: 1px solid #bbf7d0;">Aktiven</span>
                                    <?php else: ?>
                                        <span style="display: inline-block; padding: .18rem .55rem; font-size: .82rem; font-weight: 600; border-radius: 999px; background: #fee2e2; color: #991b1b; border: 1px solid #fecaca;">Neaktiven</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: .65rem .75rem; white-space: nowrap;">
                                    <form method="post" action="prodajalec.php?id=<?= $sellerId ?>" data-ajax style="margin: 0;">
                                        <input type="hidden" name="csrf_token" value="<?= e( csrf_token() ) ?>">
                                        <input type="hidden" name="action" value="set_cert_active">
                                        <input type="hidden" name="id_certifikata" value="<?= $certId ?>">
                                        <input type="hidden" name="active" value="<?= $certActive ? '0' : '1' ?>">
                                        <button type="submit" id="certifikat-<?= $certId ?>" style="padding: .35rem .7rem; border: 1px solid <?= $certActive ? '#fecaca' : '#bbf7d0' ?>; background: <?= $certActive ? '#fef2f2' : '#f0fdf4' ?>; color: <?= $certActive ? '#991b1b' : '#166534' ?>; border-radius: 5px; cursor: pointer; font-size: .85rem; font-weight: 600;">
                                            <?= $certActive ? 'Deaktiviraj' : 'Aktiviraj' ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        </div>

        <form method="post" action="prodajalec.php?id=<?= $sellerId ?>" style="border-top: 1px solid #e2e8f0; padding-top: 1rem;">
            <input type="hidden" name="csrf_token" value="<?= e( csrf_token() ) ?>">
            <input type="hidden" name="action" value="add_cert">

            <h3 style="margin-top: 0; font-size: 1rem;">Dodaj nov certifikat X.509</h3>

            <div style="margin-bottom: .75rem;">
                <label for="fingerprint" style="display: block; font-weight: 600; margin-bottom: .35rem;">SHA-256 prstni odtis</label>
                <input type="text" id="fingerprint" name="fingerprint" value="<?= e( $certInput ) ?>" maxlength="128" required autocomplete="off"
                       placeholder="64 znakov (0-9, a-f), npr. iz izpisa openssl"
                       style="width: 100%; padding: .6rem; box-sizing: border-box; font-family: monospace;">
            </div>

            <div style="margin-bottom: .9rem;">
                <label style="display: inline-flex; align-items: center; gap: .45rem; cursor: pointer;">
                    <input type="checkbox" name="cert_active" value="1" checked>
                    <span>Takoj označi kot aktiven</span>
                </label>
            </div>

            <button type="submit" style="padding: .55rem 1.05rem; background: #0f172a; color: #fff; border: none; border-radius: 6px; cursor: pointer; font-weight: 600;">
                Dodaj certifikat
            </button>
        </form>
    </div>

    <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 1.25rem; background: #fff;">
        <h2 style="margin-top: 0; font-size: 1.15rem;">Ponastavitev gesla</h2>

        <?php if ( $passwordError !== null ): ?>
            <div role="alert" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: .75rem 1rem; border-radius: 6px; margin-bottom: 1rem;">
                <?= e( $passwordError ) ?>
            </div>
        <?php endif; ?>

        <form method="post" action="prodajalec.php?id=<?= $sellerId ?>">
            <input type="hidden" name="csrf_token" value="<?= e( csrf_token() ) ?>">
            <input type="hidden" name="action" value="set_password">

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

            <button type="submit" style="padding: .6rem 1.15rem; cursor: pointer; font-weight: 600;">
                Nastavi novo geslo
            </button>
        </form>
    </div>
</section>

<?php
$footerPath = __DIR__ . '/../../src/views/layout/footer.php';
if ( is_file( $footerPath ) ) {
    require $footerPath;
} else {
    echo '</main></body></html>';
}
