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

$ocenaNapaka = null;
if (isset($_SESSION['ocena_napaka']) && is_string($_SESSION['ocena_napaka'])) {
    $ocenaNapaka = $_SESSION['ocena_napaka'];
    unset($_SESSION['ocena_napaka']);
}

$prijavljenUporabnik = function_exists('current_user')
    ? current_user($pdo)
    : ($_SESSION['user'] ?? $_SESSION['uporabnik'] ?? null);

$idUporabnika = null;
$jeStranka = false;

if (is_array($prijavljenUporabnik)) {
    $idUporabnika = isset($prijavljenUporabnik['id_uporabnika']) ? (int) $prijavljenUporabnik['id_uporabnika'] : null;
    $vlogaId = isset($prijavljenUporabnik['id_vloge']) ? (int) $prijavljenUporabnik['id_vloge'] : null;
    $vlogaNaziv = isset($prijavljenUporabnik['vloga']) ? (string) $prijavljenUporabnik['vloga'] : '';
    $jeStranka = ($vlogaId === 3 || $vlogaNaziv === 'stranka');
} elseif (isset($_SESSION['id_uporabnika'])) {
    $idUporabnika = (int) $_SESSION['id_uporabnika'];
    $vlogaId = isset($_SESSION['id_vloge']) ? (int) $_SESSION['id_vloge'] : null;
    $vlogaNaziv = isset($_SESSION['vloga']) ? (string) $_SESSION['vloga'] : '';
    $jeStranka = ($vlogaId === 3 || $vlogaNaziv === 'stranka');
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['akcija'] ?? '') === 'oceni') {
    $jeAjax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest')
        || (stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false);

    $postId = filter_input(INPUT_POST, 'id_artikla', FILTER_VALIDATE_INT);
    $idRedirect = ($postId !== false && $postId !== null && $postId >= 1) ? $postId : (int) $id;
    $redirectUrl = $idRedirect >= 1 ? 'artikel.php?id=' . $idRedirect : 'index.php';

    $postCsrf = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    $ocenaRaw = trim((string) ($_POST['ocena'] ?? ''));
    $napaka = null;
    $httpStatus = 200;

    if (!hash_equals($csrfToken, $postCsrf)) {
        $napaka = 'Neveljaven varnostni žeton. Poskusite znova.';
        $httpStatus = 403;
    } elseif ($idUporabnika === null || !$jeStranka) {
        $napaka = 'Artikle lahko ocenjujejo samo prijavljene stranke.';
        $httpStatus = 403;
    } elseif ($idRedirect < 1) {
        $napaka = 'Neveljaven artikel.';
        $httpStatus = 400;
    } elseif ($ocenaRaw === '') {
        try {
            $stmtBrisi = $pdo->prepare('
                DELETE FROM ocena
                WHERE id_uporabnika = :id_uporabnika AND id_artikla = :id_artikla
            ');
            $stmtBrisi->execute([
                ':id_uporabnika' => $idUporabnika,
                ':id_artikla' => $idRedirect,
            ]);
        } catch (PDOException $e) {
            error_log('Napaka pri brisanju ocene: ' . $e->getMessage());
            $napaka = 'Ocene trenutno ni mogoče odstraniti. Poskusite znova.';
            $httpStatus = 500;
        }
    } else {
        $ocenaVrednost = filter_var($ocenaRaw, FILTER_VALIDATE_INT);
        if ($ocenaVrednost === false || $ocenaVrednost < 1 || $ocenaVrednost > 5) {
            $napaka = 'Izberite veljavno oceno med 1 in 5.';
            $httpStatus = 400;
        } else {
            try {
                $obstojecArtikel = aktivni_artikel($pdo, $idRedirect);
                if ($obstojecArtikel === null) {
                    $napaka = 'Artikel ne obstaja ali ni več aktiven.';
                    $httpStatus = 404;
                } else {
                    $stmtOcena = $pdo->prepare('
                        INSERT INTO ocena (id_uporabnika, id_artikla, ocena, datum)
                        VALUES (:id_uporabnika, :id_artikla, :ocena, NOW())
                        ON DUPLICATE KEY UPDATE ocena = VALUES(ocena), datum = NOW()
                    ');
                    $stmtOcena->execute([
                        ':id_uporabnika' => $idUporabnika,
                        ':id_artikla' => $idRedirect,
                        ':ocena' => $ocenaVrednost,
                    ]);
                }
            } catch (PDOException $e) {
                error_log('Napaka pri shranjevanju ocene: ' . $e->getMessage());
                $napaka = 'Ocene trenutno ni mogoče shraniti. Poskusite znova.';
                $httpStatus = 500;
            }
        }
    }

    if ($jeAjax) {
        header('Content-Type: application/json; charset=UTF-8');
        if ($napaka !== null) {
            http_response_code($httpStatus);
            echo json_encode(['ok' => false, 'napaka' => $napaka], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmtPovprecje = $pdo->prepare('
            SELECT AVG(ocena) AS povprecna_ocena, COUNT(*) AS stevilo_ocen
            FROM ocena
            WHERE id_artikla = :id
        ');
        $stmtPovprecje->execute([':id' => $idRedirect]);
        $stat = $stmtPovprecje->fetch(PDO::FETCH_ASSOC);
        $stOcen = (int) ($stat['stevilo_ocen'] ?? 0);
        $povprecje = $stOcen > 0 ? (float) $stat['povprecna_ocena'] : null;

        $sklon = $stOcen === 1 ? 'ocena' : ($stOcen === 2 ? 'oceni' : ($stOcen <= 4 ? 'ocene' : 'ocen'));

        echo json_encode([
            'ok' => true,
            'stevilo_ocen' => $stOcen,
            'povprecna_ocena' => $povprecje !== null ? number_format($povprecje, 1, ',', '.') : null,
            'sklon' => $sklon,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($napaka !== null) {
        $_SESSION['ocena_napaka'] = $napaka;
    }
    header('Location: ' . $redirectUrl);
    exit;
}

$artikel = null;
$slike = [];
$prikazanaSlika = null;
$povprecnaOcena = null;
$steviloOcen = 0;
$mojaOcena = null;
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

            $stmtPovprecje = $pdo->prepare('
                SELECT AVG(ocena) AS povprecna_ocena, COUNT(*) AS stevilo_ocen
                FROM ocena
                WHERE id_artikla = :id
            ');
            $stmtPovprecje->execute([':id' => $id]);
            $statOcene = $stmtPovprecje->fetch(PDO::FETCH_ASSOC);
            if ($statOcene !== false) {
                $steviloOcen = (int) $statOcene['stevilo_ocen'];
                $povprecnaOcena = $steviloOcen > 0 ? (float) $statOcene['povprecna_ocena'] : null;
            }

            if ($idUporabnika !== null && $jeStranka) {
                $stmtMoja = $pdo->prepare('
                    SELECT ocena
                    FROM ocena
                    WHERE id_uporabnika = :id_uporabnika AND id_artikla = :id_artikla
                    LIMIT 1
                ');
                $stmtMoja->execute([
                    ':id_uporabnika' => $idUporabnika,
                    ':id_artikla' => $id,
                ]);
                $najdenaOcena = $stmtMoja->fetchColumn();
                if ($najdenaOcena !== false) {
                    $mojaOcena = (int) $najdenaOcena;
                }
            }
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
        <p class="auth-error" id="rating-error" role="alert"<?= $ocenaNapaka === null ? ' hidden' : '' ?>>
            <?= $ocenaNapaka !== null ? e($ocenaNapaka) : '' ?>
        </p>

        <div class="product-detail-layout">
            <div class="product-photos"<?= count($slike) > 1 ? ' data-galerija="' . $id . '"' : '' ?>>
                <?php if ($prikazanaSlika !== null): ?>
                    <div class="product-photo-stage">
                        <?php foreach ($slike as $indeks => $slika): ?>
                            <?php $idSlike = (int) $slika['id_slike']; ?>
                            <img <?= $idSlike === $prikazanaSlika ? 'src' : 'data-src' ?>="slika.php?id=<?= $idSlike ?>"
                                 alt="<?= e((string) $artikel->naziv) ?>"
                                 class="product-detail-img" data-velika-slika="<?= $idSlike ?>"
                                 <?= $indeks === 0 ? 'data-glavna-slika' : '' ?>
                                 <?= $idSlike !== $prikazanaSlika ? 'hidden' : '' ?>>
                        <?php endforeach; ?>

                        <?php if (count($slike) > 1): ?>
                            <button type="button" class="gallery-arrow gallery-prev" data-galerija-smer="-1" aria-label="Prejšnja slika">&#8249;</button>
                            <button type="button" class="gallery-arrow gallery-next" data-galerija-smer="1" aria-label="Naslednja slika">&#8250;</button>
                        <?php endif; ?>
                    </div>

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

                <p class="product-rating-summary" id="rating-summary">
                    <?php if ($povprecnaOcena !== null): ?>
                        <strong>★ <?= number_format($povprecnaOcena, 1, ',', '.') ?> / 5</strong>
                        <span>(<?= $steviloOcen ?> <?= $steviloOcen === 1 ? 'ocena' : ($steviloOcen === 2 ? 'oceni' : ($steviloOcen <= 4 ? 'ocene' : 'ocen')) ?>)</span>
                    <?php else: ?>
                        <span>Ta artikel še nima ocen.</span>
                    <?php endif; ?>
                </p>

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

                <hr class="product-detail-divider">

                <div class="product-rating-box">
                    <h2>Ocenite artikel</h2>
                    <?php if ($idUporabnika !== null && $jeStranka): ?>
                        <form method="post" action="artikel.php?id=<?= (int) $artikel->id_artikla ?>" class="rating-form" id="rating-form">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="akcija" value="oceni">
                            <input type="hidden" name="id_artikla" value="<?= (int) $artikel->id_artikla ?>">

                            <label for="ocena-select">Vaša ocena:</label>
                            <select id="ocena-select" name="ocena" class="sort-select">
                                <option value="" <?= $mojaOcena === null ? 'selected' : '' ?>>Brez ocene</option>
                                <?php for ($i = 5; $i >= 1; $i--): ?>
                                    <option value="<?= $i ?>" <?= $mojaOcena === $i ? 'selected' : '' ?>>
                                        <?= $i ?> ★
                                    </option>
                                <?php endfor; ?>
                            </select>
                            <button type="submit" class="btn-details">Shrani</button>
                        </form>
                    <?php elseif ($idUporabnika !== null): ?>
                        <p>Ocenjevanje artiklov je na voljo samo prijavljenim strankam.</p>
                    <?php else: ?>
                        <p>Za ocenjevanje artikla se <a href="auth/prijava.php">prijavite</a> kot stranka.</p>
                    <?php endif; ?>
                </div>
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

    document.querySelectorAll('[data-galerija-smer]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const galerija = btn.closest('.product-photos');
            if (!galerija) return;

            const povezave = Array.from(galerija.querySelectorAll('a[data-izberi-sliko]'));
            if (povezave.length < 2) return;

            const trenutni = povezave.findIndex(function (a) {
                return a.getAttribute('aria-current') === 'true';
            });
            const smer = parseInt(btn.dataset.galerijaSmer, 10) || 1;
            const naslednji = ((trenutni >= 0 ? trenutni : 0) + smer + povezave.length) % povezave.length;

            povezave[naslednji].click();
        });
    });

    const ratingForm = document.getElementById('rating-form');
    if (ratingForm) {
        ratingForm.addEventListener('submit', async function (e) {
            e.preventDefault();

            const errorBox = document.getElementById('rating-error');
            const summaryBox = document.getElementById('rating-summary');
            if (errorBox) {
                errorBox.hidden = true;
                errorBox.textContent = '';
            }

            try {
                const response = await fetch(ratingForm.action, {
                    method: 'POST',
                    body: new FormData(ratingForm),
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }
                });

                const data = await response.json();
                if (!response.ok || !data.ok) {
                    if (errorBox) {
                        errorBox.textContent = data.napaka || 'Pri shranjevanju ocene je prišlo do napake.';
                        errorBox.hidden = false;
                    }
                    return;
                }

                if (summaryBox) {
                    if (data.stevilo_ocen > 0 && data.povprecna_ocena !== null) {
                        summaryBox.innerHTML =
                            '<strong>★ ' + data.povprecna_ocena + ' / 5</strong> ' +
                            '<span>(' + data.stevilo_ocen + ' ' + data.sklon + ')</span>';
                    } else {
                        summaryBox.innerHTML = '<span>Ta artikel še nima ocen.</span>';
                    }
                }
            } catch (err) {
                if (errorBox) {
                    errorBox.textContent = 'Napaka pri povezavi s strežnikom. Poskusite znova.';
                    errorBox.hidden = false;
                }
            }
        });
    }
</script>

<?php require_once __DIR__ . '/../src/views/layout/footer.php'; ?>
