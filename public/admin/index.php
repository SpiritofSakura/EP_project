<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/users.php';

$pdo = db();
$admin = require_role( $pdo, [ROLE_ADMIN] );
$certFingerprint = get_client_cert_fingerprint() ?? '';

$pageTitle = 'Administratorska plošča | TMG power - EP Fitnes';

require __DIR__ . '/../../src/views/layout/header.php';
?>

<section style="max-width: 820px; margin: 2rem auto;">
    <h1>Administratorska plošča</h1>
    <p style="color: #475569; margin-bottom: 1.5rem;">
        Pozdravljeni, <strong><?= e( (string) $admin['ime'] . ' ' . (string) $admin['priimek'] ) ?></strong>.
    </p>

    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 1.25rem; margin-bottom: 1.5rem;">
        <h2 style="margin-top: 0; font-size: 1.15rem;">Podatki o računu</h2>
        <dl style="display: grid; grid-template-columns: max-content 1fr; gap: .5rem 1.25rem; margin: 0;">
            <dt style="font-weight: 600;">Ime in priimek:</dt>
            <dd style="margin: 0;"><?= e( (string) $admin['ime'] . ' ' . (string) $admin['priimek'] ) ?></dd>

            <dt style="font-weight: 600;">E-poštni naslov:</dt>
            <dd style="margin: 0;"><?= e( (string) $admin['email'] ) ?></dd>

            <dt style="font-weight: 600;">Vloga:</dt>
            <dd style="margin: 0;">Administrator</dd>

            <dt style="font-weight: 600;">Status računa:</dt>
            <dd style="margin: 0;">Aktiven</dd>

            <dt style="font-weight: 600;">Certifikat X.509 (SHA-256):</dt>
            <dd style="margin: 0;"><code style="word-break: break-all; font-size: .88rem;"><?= e( $certFingerprint ) ?></code></dd>
        </dl>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
        <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 1.25rem;">
            <h2 style="margin-top: 0; font-size: 1.1rem;">Lastni profil in geslo</h2>
            <p style="color: #475569; font-size: .95rem;">
                Uredite ime, priimek, e-poštni naslov ali spremenite svoje geslo.
            </p>
            <a href="profil.php" style="display: inline-block; padding: .6rem 1rem; background: #0f172a; color: #fff; text-decoration: none; border-radius: 6px;">
                Odpri profil
            </a>
        </div>

        <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 1.25rem;">
            <h2 style="margin-top: 0; font-size: 1.1rem;">Upravljanje prodajalcev</h2>
            <p style="color: #475569; font-size: .95rem;">
                Pregled seznama prodajalcev, podrobnosti posameznega računa in stanja certifikatov X.509.
            </p>
            <a href="prodajalci.php" style="display: inline-block; padding: .6rem 1rem; background: #0f172a; color: #fff; text-decoration: none; border-radius: 6px;">
                Seznam prodajalcev
            </a>
        </div>
    </div>

    <form method="post" action="../auth/odjava.php" style="margin-top: 1rem;">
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
