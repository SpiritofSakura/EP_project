<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/helpers/prodajalec.php';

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

// Kategorije shranimo po ID-ju, da lahko preverimo izbiro iz obrazca.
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
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $naziv = trim((string) filter_input(INPUT_POST, 'naziv'));
    $opis = trim((string) filter_input(INPUT_POST, 'opis'));
    $cena = trim((string) filter_input(INPUT_POST, 'cena'));
    $idKategorije = filter_input(INPUT_POST, 'id_kategorije', FILTER_VALIDATE_INT);
    if ($naziv === '' || !mb_check_encoding($naziv, 'UTF-8') || mb_strlen($naziv, 'UTF-8') > 150) {
        $napake[] = 'Vnesite naziv artikla z največ 150 znaki.';
    }
    if ($opis === '' || !mb_check_encoding($opis, 'UTF-8') || strlen($opis) > 65535) {
        $napake[] = 'Vnesite opis artikla. Opis je lahko dolg največ 65.535 bajtov.';
    }
    if (preg_match('/\A[0-9]{1,8}(?:[.,][0-9]{1,2})?\z/', $cena) !== 1) {
        $napake[] = 'Vnesite ceno med 0 in 99.999.999,99 z največ dvema decimalkama.';
    }
    if (!$idKategorije || !isset($moznosti[$idKategorije])) {
        $napake[] = 'Izberite obstoječo kategorijo.';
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
            $stmt->execute($parametri);
            $_SESSION['obvestilo_kataloga'] = $id === null ? 'Artikel je dodan.' : 'Spremembe artikla so shranjene.';
            header('Location: index.php', true, 303);
            exit;
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) !== 1452) {
                throw $e;
            }
            $napake[] = 'Izbrana kategorija ni več na voljo. Izberite drugo kategorijo.';
            unset($moznosti[$idKategorije]);
        }
    }
    http_response_code(422);
}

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

    <form method="post" action="<?= e($urlObrazca) ?>" class="auth-card auth-form">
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
        <button type="submit" class="btn-details btn-submit"<?= !$moznosti ? ' disabled' : '' ?>>
            <?= $id === null ? 'Dodaj artikel' : 'Shrani spremembe' ?>
        </button>
    </form>
</section>

<?php require __DIR__ . '/../../src/views/layout/footer.php'; ?>
