<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

$artikli = [];
$napakaBaze = false;

try {
    $sql = '
        SELECT
            a.id_artikla,
            a.naziv,
            a.opis,
            a.cena,
            (
                SELECT s.id_slike
                FROM slika_artikla s
                WHERE s.id_artikla = a.id_artikla
                ORDER BY s.glavna DESC, s.id_slike ASC
                LIMIT 1
            ) AS id_slike
        FROM artikel a
        WHERE a.aktiven = 1
        ORDER BY a.id_artikla ASC
    ';
    $artikli = db()->query($sql)->fetchAll(PDO::FETCH_OBJ);
} catch (PDOException $e) {
    error_log('Napaka pri branju artiklov: ' . $e->getMessage());
    $napakaBaze = true;
}

$pageTitle = 'TMG power – Fitnes trgovina';
require_once __DIR__ . '/../src/views/layout/header.php';
?>

<section class="catalog-section">
    <h1 class="page-title">Naši izdelki</h1>

    <?php if ($napakaBaze): ?>
        <p class="empty-msg">Artiklov trenutno ni mogoče naložiti. Poskusite znova pozneje.</p>
    <?php elseif (empty($artikli)): ?>
        <p class="empty-msg">Trenutno ni aktivnih artiklov.</p>
    <?php else: ?>
        <div class="product-grid">
            <?php foreach ($artikli as $artikel): ?>
                <article class="product-card">
                    <?php if ($artikel->id_slike !== null): ?>
                        <img src="slika.php?id=<?= (int) $artikel->id_slike ?>"
                             alt="<?= htmlspecialchars((string) $artikel->naziv, ENT_QUOTES, 'UTF-8') ?>"
                             class="product-img">
                    <?php else: ?>
                        <div class="product-img-placeholder">Slika artikla</div>
                    <?php endif; ?>

                    <div class="product-body">
                        <h2><?= htmlspecialchars((string) $artikel->naziv, ENT_QUOTES, 'UTF-8') ?></h2>
                        <p class="product-desc"><?= htmlspecialchars((string) ($artikel->opis ?? ''), ENT_QUOTES, 'UTF-8') ?></p>

                        <div class="product-footer">
                            <strong class="product-price"><?= number_format((float) $artikel->cena, 2, ',', '.') ?> €</strong>
                            <a href="artikel.php?id=<?= (int) $artikel->id_artikla ?>" class="btn-details">Podrobnosti</a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../src/views/layout/footer.php'; ?>
