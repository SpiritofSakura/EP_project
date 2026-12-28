<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../src/helpers/auth.php';

$pdo = db();
$csrfToken = csrf_token();

$kosaricaSporocilo = null;
$kosaricaUspeh = ($_SESSION['kosarica_uspeh'] ?? false) === true;
if (isset($_SESSION['kosarica_sporocilo']) && is_string($_SESSION['kosarica_sporocilo'])) {
    $kosaricaSporocilo = $_SESSION['kosarica_sporocilo'];
    unset($_SESSION['kosarica_sporocilo']);
}
unset($_SESSION['kosarica_uspeh']);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$artikel = null;
$napakaBaze = false;
$neveljavenId = ($id === false || $id === null || $id < 1);

if ($neveljavenId) {
    http_response_code(400);
} else {
    try {
        $stm = $pdo->prepare('
            SELECT a.id_artikla, a.naziv, a.opis, a.cena, k.naziv AS kategorija_naziv,
                (SELECT s.id_slike
                 FROM slika_artikla s
                 WHERE s.id_artikla = a.id_artikla
                 ORDER BY s.glavna DESC, s.id_slike ASC
                 LIMIT 1) AS id_slike
            FROM artikel a
            LEFT JOIN kategorija k ON k.id_kategorije = a.id_kategorije
            WHERE a.id_artikla = :id AND a.aktiven = 1
            LIMIT 1
        ');
        $stm->execute([':id' => $id]);
        $artikel = $stm->fetch(PDO::FETCH_OBJ) ?: null;
        if ($artikel === null) {
            http_response_code(404);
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
            <p class="<?= $kosaricaUspeh ? 'auth-success' : 'auth-error' ?>" role="status"><?= e($kosaricaSporocilo) ?></p>
        <?php endif; ?>

        <div class="product-detail-layout">
            <?php if ($artikel->id_slike !== null): ?>
                <img src="slika.php?id=<?= (int) $artikel->id_slike ?>"
                     alt="<?= e((string) $artikel->naziv) ?>"
                     class="product-detail-img">
            <?php else: ?>
                <div class="product-detail-img-placeholder">Slika artikla</div>
            <?php endif; ?>

            <div class="product-detail-body">
                <h1><?= e((string) $artikel->naziv) ?></h1>
                <p class="product-detail-desc"><?= nl2br(e((string) ($artikel->opis ?? ''))) ?></p>
                <hr class="product-detail-divider">
                <form method="post" action="stranka/kosarica.php" data-ajax>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="akcija" value="dodaj">
                    <input type="hidden" name="id_artikla" value="<?= (int) $artikel->id_artikla ?>">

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
