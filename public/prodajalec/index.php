<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/helpers/prodajalec.php';

$filtri = ['vsi' => 'Vsi', 'aktivni' => 'Aktivni', 'neaktivni' => 'Neaktivni'];
$filter = filter_input(INPUT_GET, 'status');
if (!is_string($filter) || !isset($filtri[$filter])) {
    $filter = 'vsi';
}
$urlSeznama = 'index.php?status=' . $filter;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $stanje = filter_input(INPUT_POST, 'aktiven');
    if (!$id || $id < 1 || !in_array($stanje, ['0', '1'], true)) {
        auth_deny_access(400, 'Neveljaven artikel ali stanje.');
    }

    $stmt = $pdo->prepare('UPDATE artikel SET aktiven = :aktiven WHERE id_artikla = :id');
    $stmt->execute(['aktiven' => $stanje, 'id' => $id]);
    if ($stmt->rowCount() === 0) {
        $stmt = $pdo->prepare('SELECT 1 FROM artikel WHERE id_artikla = :id');
        $stmt->execute(['id' => $id]);
        if (!$stmt->fetchColumn()) {
            auth_deny_access(404, 'Artikel ne obstaja.');
        }
    }

    $_SESSION['obvestilo_kataloga'] = $stanje === '1' ? 'Artikel je aktiven.' : 'Artikel je neaktiven.';
    header('Location: ' . $urlSeznama, true, 303);
    exit;
}

$sql = 'SELECT a.id_artikla, a.naziv, a.opis, a.cena, a.aktiven, k.naziv AS kategorija
        FROM artikel a
        JOIN kategorija k ON k.id_kategorije = a.id_kategorije';
$parametri = [];
if ($filter !== 'vsi') {
    $sql .= ' WHERE a.aktiven = :aktiven';
    $parametri['aktiven'] = $filter === 'aktivni' ? 1 : 0;
}
$stmt = $pdo->prepare($sql . ' ORDER BY a.naziv, a.id_artikla');
$stmt->execute($parametri);
$artikli = $stmt->fetchAll();

$obvestilo = $_SESSION['obvestilo_kataloga'] ?? null;
unset($_SESSION['obvestilo_kataloga']);
$csrf = csrf_token();
$pageTitle = 'Upravljanje artiklov – TMG power';
require __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="seller-catalog" id="artikli-prodajalca" tabindex="-1" data-osvezi>
    <div class="cart-header">
        <h1>Upravljanje artiklov</h1>
        <a class="btn-details" href="artikel.php">Dodaj artikel</a>
    </div>

    <nav class="seller-filters" aria-label="Filtri po stanju artikla">
        <?php foreach ($filtri as $kljuc => $oznaka): ?>
            <a href="index.php?status=<?= e($kljuc) ?>" id="filter-<?= e($kljuc) ?>" data-ajax<?= $filter === $kljuc ? ' aria-current="page"' : '' ?>>
                <?= e($oznaka) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if ($obvestilo !== null): ?>
        <p class="auth-success" role="status"><?= e($obvestilo) ?></p>
    <?php endif; ?>

    <div>
        <?php if (!$artikli): ?>
            <p class="empty-msg">Za izbrani filter ni artiklov.</p>
        <?php else: ?>
            <div class="cart-table-wrap" role="region" aria-label="Seznam artiklov" tabindex="0">
                <table class="cart-table">
                    <thead>
                        <tr>
                            <th scope="col">Naziv</th>
                            <th scope="col">Kategorija</th>
                            <th scope="col">Cena</th>
                            <th scope="col">Stanje</th>
                            <th scope="col">Dejanja</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($artikli as $artikel): ?>
                            <?php $aktiven = (bool) $artikel['aktiven']; ?>
                            <tr>
                                <td>
                                    <details class="seller-description">
                                        <summary><?= e($artikel['naziv']) ?></summary>
                                        <p><?= e($artikel['opis']) ?></p>
                                    </details>
                                </td>
                                <td><?= e($artikel['kategorija']) ?></td>
                                <td class="seller-price"><?= cena_v_evrih($artikel['cena']) ?></td>
                                <td><span class="seller-status<?= $aktiven ? ' seller-status-active' : '' ?>"><?= $aktiven ? 'Aktiven' : 'Neaktiven' ?></span></td>
                                <td>
                                    <div class="seller-actions">
                                        <a href="artikel.php?id=<?= (int) $artikel['id_artikla'] ?>"
                                           aria-label="Uredi <?= e($artikel['naziv']) ?>">Uredi</a>
                                        <form method="post" action="<?= e($urlSeznama) ?>" data-ajax>
                                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                            <input type="hidden" name="id" value="<?= (int) $artikel['id_artikla'] ?>">
                                            <button type="submit" name="aktiven" value="<?= $aktiven ? '0' : '1' ?>"
                                                    id="stanje-<?= (int) $artikel['id_artikla'] ?>"
                                                    aria-label="<?= $aktiven ? 'Deaktiviraj' : 'Aktiviraj' ?> <?= e($artikel['naziv']) ?>">
                                                <?= $aktiven ? 'Deaktiviraj' : 'Aktiviraj' ?>
                                            </button>
                                        </form>
                                    </div>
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
