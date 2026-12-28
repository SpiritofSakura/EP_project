<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/users.php';

$pdo = db();
$admin = require_role( $pdo, [ROLE_ADMIN] );

$rawSearch = $_GET['q'] ?? '';
$search = is_string( $rawSearch ) ? trim( $rawSearch ) : '';
if ( mb_strlen( $search, 'UTF-8' ) > 100 ) {
    $search = mb_substr( $search, 0, 100, 'UTF-8' );
}

$rawStatus = $_GET['status'] ?? 'all';
$status = ( is_string( $rawStatus ) && in_array( $rawStatus, ['all', 'active', 'inactive'], true ) )
    ? $rawStatus
    : 'all';

$onlyActive = match ( $status ) {
    'active' => true,
    'inactive' => false,
    default => null,
};

$listResult = user_staff_list( $pdo, $admin, ROLE_PRODAJALEC, $onlyActive, $search );
$listError = $listResult['ok'] ? null : ( $listResult['error'] ?? 'Seznama prodajalcev ni bilo mogoče naložiti.' );
$sellers = $listResult['ok'] ? $listResult['users'] : [];

$certSummary = [];
if ( ! empty( $sellers ) ) {
    $sellerIds = array_map(
        static fn ( array $row ): int => (int) $row['id_uporabnika'],
        $sellers
    );
    $placeholders = implode( ',', array_fill( 0, count( $sellerIds ), '?' ) );

    $certStmt = $pdo->prepare(
        'SELECT id_uporabnika,
                COUNT(*) AS skupaj,
                SUM( CASE WHEN aktiven = 1 THEN 1 ELSE 0 END ) AS aktivnih
         FROM certifikat
         WHERE id_uporabnika IN (' . $placeholders . ')
         GROUP BY id_uporabnika'
    );
    $certStmt->execute( $sellerIds );

    foreach ( $certStmt->fetchAll( PDO::FETCH_ASSOC ) as $row ) {
        $certSummary[ (int) $row['id_uporabnika'] ] = [
            'skupaj' => (int) $row['skupaj'],
            'aktivnih' => (int) $row['aktivnih'],
        ];
    }
}

$hasFilters = ( $search !== '' || $status !== 'all' );
$pageTitle = 'Prodajalci | Administrator | TMG power - EP Fitnes';

require __DIR__ . '/../../src/views/layout/header.php';
?>

<section id="seznam-prodajalcev" tabindex="-1" data-osvezi style="max-width: 960px; margin: 2rem auto;">
    <p style="margin-bottom: 1rem;">
        <a href="index.php">&larr; Nazaj na administratorsko ploščo</a>
    </p>

    <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 1rem; margin-bottom: .5rem;">
        <h1 style="margin: 0;">Seznam prodajalcev</h1>
        <a href="prodajalec-nov.php" style="display: inline-block; padding: .6rem 1rem; background: #0f172a; color: #fff; text-decoration: none; border-radius: 6px; font-weight: 600;">
            + Nov prodajalec
        </a>
    </div>

    <p style="color: #475569; margin-bottom: 1.25rem;">
        Pregled in upravljanje vseh računov z vlogo <strong>prodajalec</strong> ter stanja njihovih certifikatov X.509.
    </p>

    <?php if ( $listError !== null ): ?>
        <div role="alert" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: .75rem 1rem; border-radius: 6px; margin-bottom: 1.25rem;">
            <?= e( $listError ) ?>
        </div>
    <?php endif; ?>

    <form method="get" action="prodajalci.php" data-ajax style="display: flex; flex-wrap: wrap; gap: .75rem; align-items: flex-end; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 1rem; margin-bottom: 1.25rem;">
        <div style="flex: 1 1 240px;">
            <label for="q" style="display: block; font-weight: 600; margin-bottom: .3rem;">Iskanje</label>
            <input type="text" id="q" name="q" value="<?= e( $search ) ?>" maxlength="100"
                   placeholder="Ime, priimek ali e-pošta"
                   style="width: 100%; padding: .55rem; box-sizing: border-box;">
        </div>

        <div style="flex: 0 1 180px;">
            <label for="status" style="display: block; font-weight: 600; margin-bottom: .3rem;">Status računa</label>
            <select id="status" name="status" style="width: 100%; padding: .55rem; box-sizing: border-box;">
                <option value="all"<?= $status === 'all' ? ' selected' : '' ?>>Vsi</option>
                <option value="active"<?= $status === 'active' ? ' selected' : '' ?>>Samo aktivni</option>
                <option value="inactive"<?= $status === 'inactive' ? ' selected' : '' ?>>Samo deaktivirani</option>
            </select>
        </div>

        <div style="display: flex; gap: .5rem;">
            <button type="submit" id="filtriraj-prodajalce" style="padding: .58rem 1rem; cursor: pointer; font-weight: 600;">Filtriraj</button>
            <?php if ( $hasFilters ): ?>
                <a href="prodajalci.php" data-ajax style="display: inline-block; padding: .58rem .9rem; border: 1px solid #cbd5e1; border-radius: 4px; color: #0f172a; text-decoration: none; background: #fff;">Počisti</a>
            <?php endif; ?>
        </div>
    </form>

    <p style="font-size: .9rem; color: #475569; margin-bottom: .75rem;">
        Najdenih prodajalcev: <strong><?= count( $sellers ) ?></strong>
    </p>

    <?php if ( empty( $sellers ) ): ?>
        <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 1.5rem; color: #475569; background: #fff;">
            <?= $hasFilters ? 'Za izbrane filtre ni bilo najdenega nobenega prodajalca.' : 'V sistemu trenutno ni nobenega prodajalca.' ?>
        </div>
    <?php else: ?>
        <div style="overflow-x: auto; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff;">
            <table style="width: 100%; border-collapse: collapse; text-align: left;">
                <thead>
                    <tr style="background: #f1f5f9; border-bottom: 1px solid #e2e8f0;">
                        <th style="padding: .75rem 1rem;">ID</th>
                        <th style="padding: .75rem 1rem;">Ime in priimek</th>
                        <th style="padding: .75rem 1rem;">E-poštni naslov</th>
                        <th style="padding: .75rem 1rem;">Status računa</th>
                        <th style="padding: .75rem 1rem;">Certifikati X.509</th>
                        <th style="padding: .75rem 1rem;">Dejanje</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $sellers as $seller ): ?>
                        <?php
                        $sellerId = (int) $seller['id_uporabnika'];
                        $isActive = (int) $seller['aktiven'] === 1;
                        $certStats = $certSummary[ $sellerId ] ?? ['skupaj' => 0, 'aktivnih' => 0];
                        ?>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: .75rem 1rem;"><?= $sellerId ?></td>
                            <td style="padding: .75rem 1rem;">
                                <strong><?= e( (string) $seller['ime'] . ' ' . (string) $seller['priimek'] ) ?></strong>
                            </td>
                            <td style="padding: .75rem 1rem;"><?= e( (string) $seller['email'] ) ?></td>
                            <td style="padding: .75rem 1rem;">
                                <?php if ( $isActive ): ?>
                                    <span style="display: inline-block; padding: .2rem .55rem; font-size: .82rem; font-weight: 600; border-radius: 999px; background: #dcfce7; color: #166534; border: 1px solid #bbf7d0;">Aktiven</span>
                                <?php else: ?>
                                    <span style="display: inline-block; padding: .2rem .55rem; font-size: .82rem; font-weight: 600; border-radius: 999px; background: #fee2e2; color: #991b1b; border: 1px solid #fecaca;">Deaktiviran</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding: .75rem 1rem;">
                                <?php if ( $certStats['aktivnih'] > 0 ): ?>
                                    <span style="display: inline-block; padding: .2rem .55rem; font-size: .82rem; font-weight: 600; border-radius: 999px; background: #dcfce7; color: #166534; border: 1px solid #bbf7d0;">
                                        <?= $certStats['aktivnih'] ?> aktiven (skupaj <?= $certStats['skupaj'] ?>)
                                    </span>
                                <?php elseif ( $certStats['skupaj'] > 0 ): ?>
                                    <span style="display: inline-block; padding: .2rem .55rem; font-size: .82rem; font-weight: 600; border-radius: 999px; background: #fef3c7; color: #92400e; border: 1px solid #fde68a;">
                                        0 aktivnih (skupaj <?= $certStats['skupaj'] ?>)
                                    </span>
                                <?php else: ?>
                                    <span style="display: inline-block; padding: .2rem .55rem; font-size: .82rem; font-weight: 600; border-radius: 999px; background: #fee2e2; color: #991b1b; border: 1px solid #fecaca;">
                                        Brez certifikata
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td style="padding: .75rem 1rem;">
                                <a href="prodajalec.php?id=<?= $sellerId ?>" style="display: inline-block; padding: .4rem .75rem; background: #0f172a; color: #fff; text-decoration: none; border-radius: 5px; font-size: .88rem;">
                                    Uredi / Pregled
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php
$footerPath = __DIR__ . '/../../src/views/layout/footer.php';
if ( is_file( $footerPath ) ) {
    require $footerPath;
} else {
    echo '</main></body></html>';
}
