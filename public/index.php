<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../src/helpers/auth.php';

$pdo = db();

$dovoljeniSorti = [
    'privzeto' => [
        'oznaka' => 'Privzeto',
        'sql' => 'a.id_artikla ASC',
    ],
    'cena_asc' => [
        'oznaka' => 'Cena: naraščajoče',
        'sql' => 'a.cena ASC, a.id_artikla ASC',
    ],
    'cena_desc' => [
        'oznaka' => 'Cena: padajoče',
        'sql' => 'a.cena DESC, a.id_artikla ASC',
    ],
    'naziv_asc' => [
        'oznaka' => 'Naziv: A–Ž',
        'sql' => 'a.naziv ASC, a.id_artikla ASC',
    ],
];

$sortKey = 'privzeto';
if (isset($_GET['sort']) && is_string($_GET['sort'])) {
    $kandidatSort = trim($_GET['sort']);
    if (array_key_exists($kandidatSort, $dovoljeniSorti)) {
        $sortKey = $kandidatSort;
    }
}
$orderBySql = $dovoljeniSorti[$sortKey]['sql'];

$iskalniNiz = '';
if (isset($_GET['q']) && is_string($_GET['q'])) {
    $iskalniNiz = trim($_GET['q']);
}

$jeFilterKategorije = array_key_exists('kategorija', $_GET)
    && is_string($_GET['kategorija'])
    && trim($_GET['kategorija']) !== '';

$izbranaKategorija = null;
$kategorijaNiNajdena = false;
$podkategorijeIzbrane = [];
$artikli = [];
$napakaBaze = false;

try {
    if ($jeFilterKategorije) {
        $katRaw = trim((string) $_GET['kategorija']);
        $idKategorije = ctype_digit($katRaw) ? (int) $katRaw : 0;

        if ($idKategorije <= 0) {
            http_response_code(404);
            $kategorijaNiNajdena = true;
        } else {
            $stmtKat = $pdo->prepare('
                SELECT
                    k.id_kategorije,
                    k.naziv,
                    k.id_nadkategorije,
                    nk.naziv AS naziv_nadkategorije
                FROM kategorija k
                LEFT JOIN kategorija nk ON nk.id_kategorije = k.id_nadkategorije
                WHERE k.id_kategorije = :id
                LIMIT 1
            ');
            $stmtKat->execute([':id' => $idKategorije]);
            $najdenaKat = $stmtKat->fetch(PDO::FETCH_ASSOC);

            if ($najdenaKat === false) {
                http_response_code(404);
                $kategorijaNiNajdena = true;
            } else {
                $izbranaKategorija = $najdenaKat;

                if ($izbranaKategorija['id_nadkategorije'] === null) {
                    $stmtPod = $pdo->prepare('
                        SELECT id_kategorije, naziv
                        FROM kategorija
                        WHERE id_nadkategorije = :id_nad
                        ORDER BY id_kategorije ASC
                    ');
                    $stmtPod->execute([':id_nad' => $idKategorije]);
                    $podkategorijeIzbrane = $stmtPod->fetchAll(PDO::FETCH_ASSOC);
                }
            }
        }
    }

    if (!$kategorijaNiNajdena) {
        $sql = '
            SELECT a.id_artikla, a.naziv, a.opis, a.cena,
                (SELECT s.id_slike
                 FROM slika_artikla s
                 WHERE s.id_artikla = a.id_artikla
                 ORDER BY s.glavna DESC, s.id_slike ASC
                 LIMIT 1) AS id_slike,
                (SELECT AVG(o.ocena)
                 FROM ocena o
                 WHERE o.id_artikla = a.id_artikla) AS povprecna_ocena,
                (SELECT COUNT(*)
                 FROM ocena o
                 WHERE o.id_artikla = a.id_artikla) AS stevilo_ocen
            FROM artikel a
            INNER JOIN kategorija k ON k.id_kategorije = a.id_kategorije
            WHERE a.aktiven = 1
        ';
        $params = [];

        if ($izbranaKategorija !== null) {
            $idKat = (int) $izbranaKategorija['id_kategorije'];
            $sql .= ' AND (a.id_kategorije = :kat_id_1 OR k.id_nadkategorije = :kat_id_2)';
            $params[':kat_id_1'] = $idKat;
            $params[':kat_id_2'] = $idKat;
        }

                // V3: Binarno iskanje (podpora za +pojem, -pojem in "fraza")
        if ($iskalniNiz !== '') {
            $pojmi = [];
            $len = strlen($iskalniNiz);
            $i = 0;

            while ($i < $len) {
                while ($i < $len && ctype_space($iskalniNiz[$i])) {
                    $i++;
                }
                if ($i >= $len) {
                    break;
                }

                $op = '';
                if ($iskalniNiz[$i] === '+' || $iskalniNiz[$i] === '-') {
                    $op = $iskalniNiz[$i];
                    $i++;
                }

                if ($i < $len && $iskalniNiz[$i] === '"') {
                    $i++;
                    $start = $i;
                    while ($i < $len && $iskalniNiz[$i] !== '"') {
                        $i++;
                    }
                    $pojem = substr($iskalniNiz, $start, $i - $start);
                    if ($i < $len && $iskalniNiz[$i] === '"') {
                        $i++;
                    }
                } else {
                    $start = $i;
                    while ($i < $len && !ctype_space($iskalniNiz[$i])) {
                        $i++;
                    }
                    $pojem = substr($iskalniNiz, $start, $i - $start);
                }

                $pojem = trim($pojem);
                if ($pojem !== '') {
                    $pojmi[] = ['op' => $op, 'pojem' => $pojem];
                }
            }

            foreach ($pojmi as $idx => $item) {
                $paramKey = ':q_' . $idx;
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $item['pojem']);
                $params[$paramKey] = '%' . $escaped . '%';

                if ($item['op'] === '-') {
                    $sql .= " AND CONCAT_WS(' ', a.naziv, a.opis, k.naziv) NOT LIKE {$paramKey} ESCAPE '\\\\'";
                } else {
                    $sql .= " AND CONCAT_WS(' ', a.naziv, a.opis, k.naziv) LIKE {$paramKey} ESCAPE '\\\\'";
                }
            }
        }

        $sql .= ' ORDER BY ' . $orderBySql;

        $stmtArtikli = $pdo->prepare($sql);
        $stmtArtikli->execute($params);
        $artikli = $stmtArtikli->fetchAll(PDO::FETCH_OBJ);
    }
} catch (PDOException $e) {
    error_log('Napaka pri branju artiklov: ' . $e->getMessage());
    $napakaBaze = true;
}

$naslovStrani = $izbranaKategorija !== null
    ? (string) $izbranaKategorija['naziv']
    : 'Naši izdelki';

$pageTitle = $izbranaKategorija !== null
    ? $naslovStrani . ' – TMG power'
    : 'TMG power – Fitnes trgovina';

$ajaxKatalog = true;
require_once __DIR__ . '/../src/views/layout/header.php';
?>

<section class="catalog-section" id="javni-katalog" tabindex="-1" data-osvezi>
    <?php if ($izbranaKategorija !== null): ?>
        <nav class="catalog-breadcrumb" aria-label="Pot kategorij">
            <a href="index.php" data-ajax>Vsi izdelki</a>
            <?php if ($izbranaKategorija['id_nadkategorije'] !== null): ?>
                <span>/</span>
                <a href="index.php?kategorija=<?= (int) $izbranaKategorija['id_nadkategorije'] ?>" data-ajax>
                    <?= e((string) $izbranaKategorija['naziv_nadkategorije']) ?>
                </a>
            <?php endif; ?>
            <span>/</span>
            <span><?= e((string) $izbranaKategorija['naziv']) ?></span>
        </nav>
    <?php endif; ?>

    <div class="catalog-toolbar">
        <h1 class="page-title"><?= e($naslovStrani) ?></h1>

        <?php if (!$napakaBaze && !$kategorijaNiNajdena): ?>
            <form method="get" action="index.php" class="sort-form" data-ajax>
                <?php if ($izbranaKategorija !== null): ?>
                    <input type="hidden" name="kategorija" value="<?= (int) $izbranaKategorija['id_kategorije'] ?>">
                <?php endif; ?>
                <?php if ($iskalniNiz !== ''): ?>
                    <input type="hidden" name="q" value="<?= e($iskalniNiz) ?>">
                <?php endif; ?>
                <label for="catalog-sort">Razvrsti:</label>
                <select id="catalog-sort" name="sort" class="sort-select" data-oddaj-ob-spremembi onchange="this.form.requestSubmit()">
                    <?php foreach ($dovoljeniSorti as $kljuc => $moznost): ?>
                        <option value="<?= e($kljuc) ?>" <?= $sortKey === $kljuc ? 'selected' : '' ?>>
                            <?= e($moznost['oznaka']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <noscript>
                    <button type="submit" class="btn-details">Uporabi</button>
                </noscript>
            </form>
        <?php endif; ?>
    </div>

    <?php if ($podkategorijeIzbrane !== []): ?>
        <div class="subcat-chips">
            <?php foreach ($podkategorijeIzbrane as $pod): ?>
                <?php
                $podParams = ['kategorija' => (int) $pod['id_kategorije']];
                if ($sortKey !== 'privzeto') {
                    $podParams['sort'] = $sortKey;
                }
                if ($iskalniNiz !== '') {
                    $podParams['q'] = $iskalniNiz;
                }
                $podUrl = 'index.php?' . http_build_query($podParams);
                ?>
                <a href="<?= e($podUrl) ?>" class="subcat-chip" data-ajax><?= e((string) $pod['naziv']) ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($napakaBaze): ?>
        <p class="empty-msg">Artiklov trenutno ni mogoče naložiti. Poskusite znova pozneje.</p>
    <?php elseif ($kategorijaNiNajdena): ?>
        <p class="empty-msg">
            Izbrana kategorija ne obstaja. <a href="index.php" data-ajax>Prikaži vse izdelke</a>.
        </p>
    <?php elseif (empty($artikli)): ?>
        <p class="empty-msg">
            <?php if ($iskalniNiz !== ''): ?>
                Za iskalni niz »<?= e($iskalniNiz) ?>« ni bilo najdenih artiklov.
            <?php else: ?>
                V tej kategoriji trenutno ni aktivnih artiklov.
            <?php endif; ?>
        </p>
    <?php else: ?>
        <div class="product-grid">
            <?php foreach ($artikli as $artikel): ?>
                <a href="artikel.php?id=<?= (int) $artikel->id_artikla ?>" class="product-card">
                    <?php if ($artikel->id_slike !== null): ?>
                        <img src="slika.php?id=<?= (int) $artikel->id_slike ?>"
                             alt="<?= e((string) $artikel->naziv) ?>"
                             class="product-img">
                    <?php else: ?>
                        <div class="product-img-placeholder">Slika artikla</div>
                    <?php endif; ?>

                    <div class="product-body">
                        <h2><?= e((string) $artikel->naziv) ?></h2>
                        <p class="product-desc"><?= e((string) ($artikel->opis ?? '')) ?></p>

                        <div class="product-footer">
                            <strong class="product-price"><?= number_format((float) $artikel->cena, 2, ',', '.') ?> €</strong>
                            <?php if ((int) $artikel->stevilo_ocen > 0): ?>
                                <span class="product-rating" title="Povprečna ocena">
                                    ★ <?= number_format((float) $artikel->povprecna_ocena, 1, ',', '.') ?> (<?= (int) $artikel->stevilo_ocen ?>)
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../src/views/layout/footer.php'; ?>
