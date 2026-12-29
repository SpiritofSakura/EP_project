<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../src/helpers/auth.php';
require_once __DIR__ . '/../src/models/artikli.php';
require_once __DIR__ . '/../src/models/slike.php';

$pdo = db();
$csrfToken = csrf_token();

$kosaricaSporocilo = null;
if (isset($_SESSION['kosarica_sporocilo']) && is_string($_SESSION['kosarica_sporocilo'])) {
    $kosaricaSporocilo = $_SESSION['kosarica_sporocilo'];
    unset($_SESSION['kosarica_sporocilo']);
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$artikel = null;
$slike = [];
$prikazanaSlika = null;
$napakaBaze = false;
$neveljavenId = ($id === false || $id === null || $id < 1);

if ($neveljavenId) {
    http_response_code(400);
} else {
    try {
        $artikel = aktivni_artikel($pdo, $id);
        if ($artikel === null) {
            http_response_code(404);
        } else {
            $slike = slike_artikla($pdo, $id);
            $idjiSlik = array_map('intval', array_column($slike, 'id_slike'));
            $izbranaSlika = filter_input(INPUT_GET, 'slika', FILTER_VALIDATE_INT);
            $prikazanaSlika = in_array($izbranaSlika, $idjiSlik, true)
                ? $izbranaSlika
                : ($idjiSlik[0] ?? null);
        }
    } catch (PDOException $e) {
        error_log('Napaka pri branju artikla: ' . $e->getMessage());
        $napakaBaze = true;
        http_response_code(500);
    }
}

$pageTitle = $artikel !== null
    ? (string) $artikel->naziv . ' – TMG power'
    : 'Artikel – TMG power';

require_once __DIR__ . '/../src/views/layout/header.php';
?>

<section class="product-detail" id="prikaz-artikla" tabindex="-1" data-osvezi>
    <p class="product-back">
        <a href="index.php">&larr; Nazaj na izdelke</a>
        <?php if ($artikel !== null && $artikel->kategorija_naziv !== null): ?>
            / <?= e((string) $artikel->kategorija_naziv) ?>
        <?php endif; ?>
    </p>

    <?php if ($napakaBaze): ?>
        <p class="empty-msg">Artikla trenutno ni mogoče naložiti. Poskusite znova pozneje.</p>
    <?php elseif ($neveljavenId): ?>
        <p class="empty-msg">Neveljaven ID artikla.</p>
        <a href="index.php" class="btn-details">Nazaj v katalog</a>
    <?php elseif ($artikel === null): ?>
        <p class="empty-msg">Artikel ne obstaja ali ni več na voljo.</p>
        <a href="index.php" class="btn-details">Nazaj v katalog</a>
    <?php else: ?>
        <?php if ($kosaricaSporocilo !== null): ?>
            <p class="auth-success" role="status"><?= e($kosaricaSporocilo) ?></p>
        <?php endif; ?>

        <div class="product-detail-layout">
            <div class="product-photos"<?= count($slike) > 1 ? ' data-galerija="' . $id . '"' : '' ?>>
                <?php if ($prikazanaSlika !== null): ?>
                    <?php foreach ($slike as $indeks => $slika): ?>
                        <?php $idSlike = (int) $slika['id_slike']; ?>
                        <img <?= $idSlike === $prikazanaSlika ? 'src' : 'data-src' ?>="slika.php?id=<?= $idSlike ?>"
                             alt="<?= e((string) $artikel->naziv) ?>"
                             class="product-detail-img" data-velika-slika="<?= $idSlike ?>"
                             <?= $indeks === 0 ? 'data-glavna-slika' : '' ?>
                             <?= $idSlike !== $prikazanaSlika ? 'hidden' : '' ?>>
                    <?php endforeach; ?>
                    <?php if (count($slike) > 1): ?>
                        <nav class="product-photo-links" aria-label="Slike artikla">
                            <?php foreach ($slike as $indeks => $slika): ?>
                                <?php $idSlike = (int) $slika['id_slike']; ?>
                                <a href="artikel.php?id=<?= $id ?>&amp;slika=<?= $idSlike ?>" id="prikazi-sliko-<?= $idSlike ?>" data-izberi-sliko="<?= $idSlike ?>"
                                   aria-label="Prikaži sliko <?= $indeks + 1 ?>"<?= $idSlike === $prikazanaSlika ? ' aria-current="true"' : '' ?>>
                                    <img src="slika.php?id=<?= $idSlike ?>" alt="" loading="lazy">
                                </a>
                            <?php endforeach; ?>
                        </nav>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="product-detail-img-placeholder">Slika artikla</div>
                <?php endif; ?>
            </div>

            <div class="product-detail-body">
                <h1><?= e((string) $artikel->naziv) ?></h1>
                <p class="product-detail-desc"><?= nl2br(e((string) ($artikel->opis ?? ''))) ?></p>
                <hr class="product-detail-divider">
                <form method="post" action="stranka/kosarica.php" data-ajax>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="akcija" value="dodaj">
                    <input type="hidden" name="id_artikla" value="<?= (int) $artikel->id_artikla ?>">
                    <?php if ($prikazanaSlika !== null): ?>
                        <input type="hidden" name="slika" value="<?= isset($_GET['slika']) ? $prikazanaSlika : '' ?>">
                    <?php endif; ?>

                    <div class="qty-control">
                        <button type="button" onclick="updateQty(-1)" aria-label="Zmanjšaj količino">&minus;</button>
                        <input type="number" id="qty-input" name="kolicina" value="1" min="1" max="99" aria-label="Količina">
                        <button type="button" onclick="updateQty(1)" aria-label="Povečaj količino">+</button>
                    </div>

                    <div class="product-detail-footer">
                        <strong class="product-detail-price"><?= number_format((float) $artikel->cena, 2, ',', '.') ?> €</strong>
                        <button type="submit" id="dodaj-v-kosarico" class="btn-details btn-add-cart">Dodaj v košarico</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</section>

<script>
    function updateQty(delta) {
        const input = document.getElementById('qty-input');
        const value = (parseInt(input.value, 10) || 1) + delta;
        input.value = Math.max(1, Math.min(99, value));
    }
</script>

<?php require_once __DIR__ . '/../src/views/layout/footer.php'; ?>
