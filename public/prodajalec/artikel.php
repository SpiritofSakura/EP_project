<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/helpers/prodajalec.php';
require_once __DIR__ . '/../../src/helpers/slike.php';
require_once __DIR__ . '/../../src/models/slike.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($id === false || ($id !== null && $id < 1)) {
    auth_deny_access(400, 'Neveljaven ID artikla.');
}

$kategorije = $pdo->query('
    SELECT k.id_kategorije, k.naziv, k.id_nadkategorije, p.naziv AS nadkategorija
    FROM kategorija k
    LEFT JOIN kategorija p ON p.id_kategorije = k.id_nadkategorije
    ORDER BY COALESCE(p.naziv, k.naziv), k.id_nadkategorije IS NOT NULL, k.naziv, k.id_kategorije
')->fetchAll();

$moznosti = [];
$idKategorije = null;
foreach ($kategorije as $kategorija) {
    $kljuc = (int) $kategorija['id_kategorije'];
    $oznaka = $kategorija['naziv'];
    if ($kategorija['nadkategorija'] !== null) {
        $oznaka = $kategorija['nadkategorija'] . ' / ' . $oznaka;
    } elseif ($oznaka === 'Nerazvrščeno') {
        $idKategorije = $kljuc;
    }
    $moznosti[$kljuc] = $oznaka;
}

$naziv = '';
$opis = '';
$cena = '';
if ($id !== null) {
    $stmt = $pdo->prepare('SELECT naziv, opis, cena, id_kategorije FROM artikel WHERE id_artikla = :id');
    $stmt->execute(['id' => $id]);
    $artikel = $stmt->fetch();
    if (!$artikel) {
        auth_deny_access(404, 'Artikel ne obstaja.');
    }

    $naziv = $artikel['naziv'];
    $opis = $artikel['opis'];
    $cena = str_replace('.', ',', (string) $artikel['cena']);
    $idKategorije = (int) $artikel['id_kategorije'];
}

$napake = [];
$odstrani = [];
$glavnaSlika = 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $naziv = trim((string) filter_input(INPUT_POST, 'naziv'));
    $opis = trim((string) filter_input(INPUT_POST, 'opis'));
    $cena = trim((string) filter_input(INPUT_POST, 'cena'));
    $idKategorije = filter_input(INPUT_POST, 'id_kategorije', FILTER_VALIDATE_INT);

    $veljavenUtf8Naziv = function_exists('mb_check_encoding')
        ? mb_check_encoding($naziv, 'UTF-8')
        : (preg_match('//u', $naziv) === 1);
    $dolzinaNaziva = function_exists('mb_strlen')
        ? mb_strlen($naziv, 'UTF-8')
        : (int) preg_match_all('/./su', $naziv);
    if ($naziv === '' || !$veljavenUtf8Naziv || $dolzinaNaziva > 150) {
        $napake[] = 'Vnesite naziv artikla z največ 150 znaki.';
    }

    $veljavenUtf8Opis = function_exists('mb_check_encoding')
        ? mb_check_encoding($opis, 'UTF-8')
        : (preg_match('//u', $opis) === 1);
    if ($opis === '' || !$veljavenUtf8Opis || strlen($opis) > 65535) {
        $napake[] = 'Vnesite opis artikla. Opis je lahko dolg največ 65.535 bajtov.';
    }

    if (preg_match('/\A[0-9]{1,8}(?:[.,][0-9]{1,2})?\z/', $cena) !== 1) {
        $napake[] = 'Vnesite ceno med 0 in 99.999.999,99 z največ dvema decimalkama.';
    }
    if (!$idKategorije || !isset($moznosti[$idKategorije])) {
        $napake[] = 'Izberite obstoječo kategorijo.';
    }

    $odstrani = filter_input(INPUT_POST, 'odstrani_slike', FILTER_VALIDATE_INT, FILTER_REQUIRE_ARRAY) ?? [];
    $glavnaSlika = filter_input(INPUT_POST, 'glavna_slika', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0],
    ]) ?? 0;
    if (!is_array($odstrani) || in_array(false, $odstrani, true) || $glavnaSlika === false) {
        $napake[] = 'Neveljavna izbira slike.';
        $odstrani = [];
        $glavnaSlika = 0;
    }

    $skupaj = 0;
    try {
        $nove = preberi_nalozene_slike($_FILES['nove_slike'] ?? [], $skupaj);
        $zamenjave = preberi_nalozene_slike($_FILES['zamenjaj_sliko'] ?? [], $skupaj);
    } catch (InvalidArgumentException $e) {
        $napake[] = $e->getMessage();
    }

    if (!$napake) {
        $parametri = [
            'naziv' => $naziv,
            'opis' => $opis,
            'cena' => str_replace(',', '.', $cena),
            'id_kategorije' => $idKategorije,
        ];
        if ($id === null) {
            $stmt = $pdo->prepare('
                INSERT INTO artikel (naziv, opis, cena, id_kategorije)
                VALUES (:naziv, :opis, :cena, :id_kategorije)
            ');
        } else {
            $stmt = $pdo->prepare('
                UPDATE artikel
                SET naziv = :naziv, opis = :opis, cena = :cena, id_kategorije = :id_kategorije
                WHERE id_artikla = :id
            ');
            $parametri['id'] = $id;
        }

        try {
            $pdo->beginTransaction();
            if ($id !== null) {
                $zaklep = $pdo->prepare('SELECT id_artikla FROM artikel WHERE id_artikla = :id FOR UPDATE');
                $zaklep->execute(['id' => $id]);
                if (!$zaklep->fetchColumn()) {
                    $pdo->rollBack();
                    auth_deny_access(404, 'Artikel ne obstaja več.');
                }
            }
            $stmt->execute($parametri);
            $idArtikla = $id ?? (int) $pdo->lastInsertId();
            shrani_slike_artikla($pdo, $idArtikla, $nove, $zamenjave, array_unique($odstrani), $glavnaSlika);
            $pdo->commit();
            $_SESSION['obvestilo_kataloga'] = $id === null ? 'Artikel je dodan.' : 'Spremembe artikla so shranjene.';
            header('Location: index.php', true, 303);
            exit;
        } catch (InvalidArgumentException | PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof InvalidArgumentException) {
                $napake[] = $e->getMessage();
            } elseif (($e->errorInfo[1] ?? null) === 1452) {
                $napake[] = 'Izbrana kategorija ni več na voljo. Izberite drugo kategorijo.';
                unset($moznosti[$idKategorije]);
            } else {
                error_log('Napaka pri shranjevanju artikla: ' . $e->getMessage());
                $napake[] = 'Sprememb artikla trenutno ni mogoče shraniti.';
                http_response_code(500);
            }
        }
    }
    if (http_response_code() !== 500) {
        http_response_code(422);
    }
}

$slike = $id !== null ? slike_artikla($pdo, $id) : [];
$pageTitle = $id === null ? 'Dodaj artikel' : 'Uredi artikel';
$urlObrazca = $id === null ? 'artikel.php' : 'artikel.php?id=' . $id;
require __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="seller-catalog seller-edit">
    <p class="product-back"><a href="index.php">&larr; Nazaj na artikle</a></p>
    <h1 class="page-title"><?= e($pageTitle) ?></h1>

    <?php if (!$moznosti): ?>
        <p class="auth-error" role="alert">V bazi trenutno ni kategorij, zato artikla ni mogoče shraniti.</p>
    <?php endif; ?>
    <?php if ($napake): ?>
        <ul class="auth-error seller-errors" role="alert">
            <?php foreach ($napake as $napaka): ?>
                <li><?= e($napaka) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <form method="post" action="<?= e($urlObrazca) ?>" enctype="multipart/form-data" class="auth-card auth-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="form-group">
            <label for="naziv">Naziv</label>
            <input id="naziv" name="naziv" value="<?= e($naziv) ?>" maxlength="150" required>
        </div>
        <div class="form-group">
            <label for="opis">Opis</label>
            <textarea id="opis" name="opis" rows="5" required><?= e($opis) ?></textarea>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="cena">Cena v EUR</label>
                <input id="cena" name="cena" inputmode="decimal" value="<?= e($cena) ?>" maxlength="11" required>
            </div>
            <div class="form-group">
                <label for="id_kategorije">Kategorija</label>
                <select id="id_kategorije" name="id_kategorije" required>
                    <option value="">Izberite kategorijo</option>
                    <?php foreach ($moznosti as $idMoznosti => $oznaka): ?>
                        <option value="<?= (int) $idMoznosti ?>"<?= $idKategorije === $idMoznosti ? ' selected' : '' ?>>
                            <?= e($oznaka) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <?php require __DIR__ . '/../../src/views/prodajalec/slike-artikla.php'; ?>

        <button type="submit" class="btn-details btn-submit"<?= !$moznosti ? ' disabled' : '' ?>>
            <?= $id === null ? 'Dodaj artikel' : 'Shrani spremembe' ?>
        </button>
    </form>
</section>

<?php require __DIR__ . '/../../src/views/layout/footer.php'; ?>
