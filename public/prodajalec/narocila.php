<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/helpers/prodajalec.php';
require_once __DIR__ . '/../../src/models/narocila.php';

$filtri = [
    'neobdelano' => 'Neobdelana',
    'potrjeno' => 'Potrjena',
    'preklicano' => 'Preklicana',
    'stornirano' => 'Stornirana',
];
$status = filter_input(INPUT_GET, 'status');
if (!isset($filtri[$status])) {
    $status = 'neobdelano';
}

$narocila = narocila_po_statusu($pdo, $status);
$pageTitle = 'Naročila – TMG power';
require __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="seller-catalog" id="narocila-prodajalca" tabindex="-1" data-osvezi>
    <h1 class="page-title">Naročila</h1>
    <nav class="seller-filters" aria-label="Stanje naročila">
        <?php foreach ($filtri as $kljuc => $oznaka): ?>
            <a href="narocila.php?status=<?= e($kljuc) ?>" id="filter-<?= e($kljuc) ?>" data-ajax<?= $status === $kljuc ? ' aria-current="page"' : '' ?>>
                <?= e($oznaka) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div>
        <?php if (!$narocila): ?>
            <p class="empty-msg">Za izbrano stanje ni naročil.</p>
        <?php else: ?>
            <div class="cart-table-wrap">
                <table class="cart-table">
                    <thead>
                        <tr>
                            <th>Številka</th>
                            <th>Datum oddaje</th>
                            <th>Stranka</th>
                            <th>Skupaj</th>
                            <th>Pregled</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($narocila as $narocilo): ?>
                            <tr>
                                <td>#<?= (int) $narocilo['id_narocila'] ?></td>
                                <td><?= date('d. m. Y H:i', strtotime($narocilo['datum'])) ?></td>
                                <td><?= e($narocilo['ime'] . ' ' . $narocilo['priimek']) ?></td>
                                <td class="seller-price"><?= cena_v_evrih($narocilo['skupaj']) ?></td>
                                <td>
                                    <a class="btn-details" href="narocilo.php?id=<?= (int) $narocilo['id_narocila'] ?>">Podrobnosti</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../../src/views/layout/footer.php'; ?>
