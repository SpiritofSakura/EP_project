<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/auth.php';
require_once __DIR__ . '/../../src/helpers/users.php';

function narocila_cena_v_cente(string $cenaRaw): int
{
    return (int) round((float) $cenaRaw * 100);
}

function narocila_format_eur(int $centi): string
{
    return number_format($centi / 100, 2, ',', '.') . ' €';
}

function narocila_format_datum(string $datumRaw): string
{
    $datumObj = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $datumRaw);

    return $datumObj !== false ? $datumObj->format('d. m. Y H:i') : $datumRaw;
}

$pdo = db();
$customer = require_role($pdo, [ROLE_STRANKA]);
$idUporabnika = (int) $customer['id_uporabnika'];

$statusOznake = [
    'neobdelano' => 'Neobdelano',
    'potrjeno' => 'Potrjeno',
    'preklicano' => 'Preklicano',
    'stornirano' => 'Stornirano',
];

$jePodrobnost = array_key_exists('id', $_GET);
$narociloNiNajdeno = false;
$napakaBaze = false;

$izbranoNarocilo = null;
$postavkeNarocila = [];
$skupajPodrobnostCenti = 0;

$filterStatus = null;
if (!$jePodrobnost && isset($_GET['status']) && is_string($_GET['status'])) {
    $kandidat = trim($_GET['status']);
    if (array_key_exists($kandidat, $statusOznake)) {
        $filterStatus = $kandidat;
    }
}

$narocila = [];

try {
    if ($jePodrobnost) {
        $idRaw = is_string($_GET['id']) ? trim($_GET['id']) : '';
        $idNarocila = ($idRaw !== '' && ctype_digit($idRaw)) ? (int) $idRaw : 0;

        if ($idNarocila <= 0) {
            http_response_code(404);
            $narociloNiNajdeno = true;
        } else {
            
            $stmtNarocilo = $pdo->prepare('
                SELECT id_narocila, datum, status
                FROM narocilo
                WHERE id_narocila = :id_narocila
                  AND id_stranke = :id_stranke
                LIMIT 1
            ');
            $stmtNarocilo->execute([
                ':id_narocila' => $idNarocila,
                ':id_stranke' => $idUporabnika,
            ]);
            $najdeno = $stmtNarocilo->fetch(PDO::FETCH_ASSOC);

            if ($najdeno === false) {
                http_response_code(404);
                $narociloNiNajdeno = true;
            } else {
                $izbranoNarocilo = $najdeno;

                
                $stmtPostavke = $pdo->prepare('
                    SELECT
                        pn.id_artikla,
                        pn.kolicina,
                        pn.cena_ob_nakupu,
                        a.naziv,
                        a.aktiven
                    FROM postavka_narocila pn
                    INNER JOIN narocilo n ON n.id_narocila = pn.id_narocila
                    INNER JOIN artikel a ON a.id_artikla = pn.id_artikla
                    WHERE pn.id_narocila = :id_narocila
                      AND n.id_stranke = :id_stranke
                    ORDER BY a.naziv ASC
                ');
                $stmtPostavke->execute([
                    ':id_narocila' => $idNarocila,
                    ':id_stranke' => $idUporabnika,
                ]);
                $vrstice = $stmtPostavke->fetchAll(PDO::FETCH_ASSOC);

                foreach ($vrstice as $v) {
                    $kolicina = (int) $v['kolicina'];
                    $cenaCenti = narocila_cena_v_cente((string) $v['cena_ob_nakupu']);
                    $vmesnaCenti = $cenaCenti * $kolicina;
                    $skupajPodrobnostCenti += $vmesnaCenti;

                    $postavkeNarocila[] = [
                        'id_artikla' => (int) $v['id_artikla'],
                        'naziv' => (string) $v['naziv'],
                        'aktiven' => (int) $v['aktiven'] === 1,
                        'kolicina' => $kolicina,
                        'cena_centi' => $cenaCenti,
                        'vmesna_centi' => $vmesnaCenti,
                    ];
                }
            }
        }
    } else {
        $sql = '
            SELECT
                n.id_narocila,
                n.datum,
                n.status,
                COALESCE(SUM(pn.kolicina), 0) AS stevilo_kosov,
                COALESCE(SUM(pn.kolicina * pn.cena_ob_nakupu), 0.00) AS skupaj
            FROM narocilo n
            LEFT JOIN postavka_narocila pn ON pn.id_narocila = n.id_narocila
            WHERE n.id_stranke = :id_stranke
        ';
        $params = [':id_stranke' => $idUporabnika];

        if ($filterStatus !== null) {
            $sql .= ' AND n.status = :status';
            $params[':status'] = $filterStatus;
        }

        $sql .= '
            GROUP BY n.id_narocila, n.datum, n.status
            ORDER BY n.datum DESC, n.id_narocila DESC
        ';

        $stmtList = $pdo->prepare($sql);
        $stmtList->execute($params);
        $vrstice = $stmtList->fetchAll(PDO::FETCH_ASSOC);

        foreach ($vrstice as $v) {
            $narocila[] = [
                'id_narocila' => (int) $v['id_narocila'],
                'datum' => (string) $v['datum'],
                'status' => (string) $v['status'],
                'stevilo_kosov' => (int) $v['stevilo_kosov'],
                'skupaj_centi' => narocila_cena_v_cente((string) $v['skupaj']),
            ];
        }
    }
} catch (PDOException $e) {
    error_log('Napaka pri branju naročil stranke: ' . $e->getMessage());
    $napakaBaze = true;
}

$pageTitle = $izbranoNarocilo !== null
    ? 'Naročilo #' . (int) $izbranoNarocilo['id_narocila'] . ' – TMG power'
    : 'Moja naročila – TMG power';

require_once __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="cart-page" id="zgodovina-narocil" tabindex="-1"<?= !$jePodrobnost ? ' data-osvezi' : '' ?>>
    <?php if ($jePodrobnost): ?>
        <div class="cart-header">
            <h1>
                <?= $izbranoNarocilo !== null ? 'Naročilo #' . (int) $izbranoNarocilo['id_narocila'] : 'Naročilo' ?>
            </h1>
            <a href="moja-narocila.php" class="btn-details">← Vsa moja naročila</a>
        </div>

        <?php if ($napakaBaze): ?>
            <p class="empty-msg">Naročila trenutno ni mogoče prikazati. Poskusite znova pozneje.</p>
        <?php elseif ($narociloNiNajdeno || $izbranoNarocilo === null): ?>
            <div class="checkout-notice checkout-notice-error" role="alert">
                Naročilo ne obstaja ali nimate dostopa do njega.
            </div>
        <?php else: ?>
            <?php
            $statusKey = (string) $izbranoNarocilo['status'];
            $statusIzpis = $statusOznake[$statusKey] ?? $statusKey;
            $statusClass = array_key_exists($statusKey, $statusOznake) ? 'order-status-' . $statusKey : '';
            ?>
            <div class="checkout-card">
                <p>
                    <strong>Datum oddaje:</strong> <?= e(narocila_format_datum((string) $izbranoNarocilo['datum'])) ?><br>
                    <strong>Status:</strong>
                    <span class="order-status-badge <?= e($statusClass) ?>"><?= e($statusIzpis) ?></span>
                </p>
            </div>

            <?php if ($postavkeNarocila === []): ?>
                <p class="empty-msg">To naročilo nima zabeleženih postavk.</p>
            <?php else: ?>
                <div class="cart-table-wrap">
                    <table class="cart-table">
                        <thead>
                            <tr>
                                <th>Izdelek</th>
                                <th>Cena ob nakupu</th>
                                <th>Količina</th>
                                <th>Skupaj</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($postavkeNarocila as $p): ?>
                                <tr>
                                    <td>
                                        <?php if ($p['aktiven']): ?>
                                            <a href="../artikel.php?id=<?= $p['id_artikla'] ?>">
                                                <?= e($p['naziv']) ?>
                                            </a>
                                        <?php else: ?>
                                            <?= e($p['naziv']) ?> <span>(ni več v ponudbi)</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= narocila_format_eur($p['cena_centi']) ?></td>
                                    <td><?= $p['kolicina'] ?></td>
                                    <td><strong><?= narocila_format_eur($p['vmesna_centi']) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="cart-summary">
                    <a href="moja-narocila.php" class="btn-details">Nazaj na seznam</a>
                    <div class="cart-total-box">
                        <span class="cart-total">Skupna vrednost: <strong><?= narocila_format_eur($skupajPodrobnostCenti) ?></strong></span>
                        <a href="../index.php" class="btn-details">Nazaj na katalog</a>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    <?php else: ?>
        <div class="cart-header">
            <h1>Moja naročila</h1>
            <a href="../index.php" class="btn-details">← Nazaj na katalog</a>
        </div>

        <nav class="order-filters" aria-label="Filter po statusu naročila">
            <a href="moja-narocila.php" id="filter-vsa" data-ajax class="order-filter-link <?= $filterStatus === null ? 'is-active' : '' ?>"<?= $filterStatus === null ? ' aria-current="page"' : '' ?>>
                Vsa
            </a>
            <?php foreach ($statusOznake as $kljuc => $oznaka): ?>
                <a
                    href="moja-narocila.php?status=<?= urlencode($kljuc) ?>"
                    id="filter-<?= e($kljuc) ?>" data-ajax<?= $filterStatus === $kljuc ? ' aria-current="page"' : '' ?>
                    class="order-filter-link <?= $filterStatus === $kljuc ? 'is-active' : '' ?>"
                >
                    <?= e($oznaka) ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <?php if ($napakaBaze): ?>
            <p class="empty-msg">Seznama naročil trenutno ni mogoče prikazati. Poskusite znova pozneje.</p>
        <?php elseif ($narocila === []): ?>
            <p class="empty-msg">
                <?= $filterStatus === null
                    ? 'Niste oddali še nobenega naročila.'
                    : 'Nimate naročil s statusom ' . e($statusOznake[$filterStatus]) . '.' ?>
            </p>
        <?php else: ?>
            <div class="cart-table-wrap">
                <table class="cart-table">
                    <thead>
                        <tr>
                            <th>Št. naročila</th>
                            <th>Datum</th>
                            <th>Št. kosov</th>
                            <th>Skupaj</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($narocila as $n): ?>
                            <?php
                            $statusKey = $n['status'];
                            $statusIzpis = $statusOznake[$statusKey] ?? $statusKey;
                            $statusClass = array_key_exists($statusKey, $statusOznake) ? 'order-status-' . $statusKey : '';
                            ?>
                            <tr>
                                <td><strong>#<?= $n['id_narocila'] ?></strong></td>
                                <td><?= e(narocila_format_datum($n['datum'])) ?></td>
                                <td><?= $n['stevilo_kosov'] ?></td>
                                <td><strong><?= narocila_format_eur($n['skupaj_centi']) ?></strong></td>
                                <td>
                                    <span class="order-status-badge <?= e($statusClass) ?>"><?= e($statusIzpis) ?></span>
                                </td>
                                <td>
                                    <a href="moja-narocila.php?id=<?= $n['id_narocila'] ?>" class="btn-details">Podrobnosti</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../../src/views/layout/footer.php'; ?>
