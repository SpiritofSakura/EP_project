<?php
declare(strict_types=1);

require_once __DIR__ . '/../../helpers/auth.php';
require_once __DIR__ . '/../../../config/db.php';

$pageTitle = $pageTitle ?? 'TMG power – EP Fitnes';

if (!isset($baseUrl)) {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $publicPos = strpos($scriptName, '/public/');
    $baseUrl = ($publicPos !== false) ? substr($scriptName, 0, $publicPos + 7) : '';
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$vloga = isset($_SESSION['id_uporabnika'], $_SESSION['id_vloge'])
    ? (int) $_SESSION['id_vloge']
    : null; // 1=admin, 2=prodajalec, 3=stranka, null=gost
$escBaseUrl = e($baseUrl);

$stVKosarici = 0;
$imeUporabnika = trim((string) ($_SESSION['ime'] ?? ''));

$navNadkategorije = [];
$navPodkategorije = [];
$navKatToParent = [];

try {
    $headerPdo = db();

    if ($vloga === ROLE_STRANKA && isset($_SESSION['id_uporabnika'])) {
        $idPrijavljenega = (int) $_SESSION['id_uporabnika'];

        $stmtKosarica = $headerPdo->prepare('
            SELECT COALESCE(SUM(k.kolicina), 0)
            FROM kosarica k
            INNER JOIN artikel a ON a.id_artikla = k.id_artikla
            WHERE k.id_uporabnika = :id_uporabnika
              AND a.aktiven = 1
        ');
        $stmtKosarica->execute([':id_uporabnika' => $idPrijavljenega]);
        $stVKosarici = (int) $stmtKosarica->fetchColumn();

        if ($imeUporabnika === '') {
            $stmtIme = $headerPdo->prepare('
                SELECT ime
                FROM uporabnik
                WHERE id_uporabnika = :id_uporabnika
                LIMIT 1
            ');
            $stmtIme->execute([':id_uporabnika' => $idPrijavljenega]);
            $najdenoIme = $stmtIme->fetchColumn();
            if (is_string($najdenoIme)) {
                $imeUporabnika = trim($najdenoIme);
            }
        }
    }

    $navRows = $headerPdo->query('
        SELECT
            k.id_kategorije,
            k.naziv,
            k.id_nadkategorije,
            (SELECT COUNT(*)
             FROM artikel a
             WHERE a.id_kategorije = k.id_kategorije
               AND a.aktiven = 1) AS st_artiklov
        FROM kategorija k
        ORDER BY k.id_kategorije ASC
    ')->fetchAll(PDO::FETCH_ASSOC);

    foreach ($navRows as $navRow) {
        $navId = (int) $navRow['id_kategorije'];
        $navParent = $navRow['id_nadkategorije'] !== null ? (int) $navRow['id_nadkategorije'] : null;

        if ($navParent === null) {
            if ($navId === 1 && (int) $navRow['st_artiklov'] === 0) {
                continue;
            }
            $navNadkategorije[$navId] = [
                'id_kategorije' => $navId,
                'naziv' => (string) $navRow['naziv'],
            ];
            $navKatToParent[$navId] = $navId;
        } else {
            $navPodkategorije[$navParent][] = [
                'id_kategorije' => $navId,
                'naziv' => (string) $navRow['naziv'],
            ];
            $navKatToParent[$navId] = $navParent;
        }
    }
} catch (PDOException $e) {
    error_log('Napaka pri branju podatkov glave: ' . $e->getMessage());
}

$navAktivnaKat = 0;
$navAktivnaNadKat = 0;
if (
    basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) === 'index.php'
    && isset($_GET['kategorija'])
    && is_string($_GET['kategorija'])
    && ctype_digit(trim($_GET['kategorija']))
) {
    $navAktivnaKat = (int) trim($_GET['kategorija']);
    $navAktivnaNadKat = $navKatToParent[$navAktivnaKat] ?? 0;
}

$oznakaKosarice = $stVKosarici > 9 ? '+9' : (string) $stVKosarici;
$headerIskalniNiz = '';
if (
    basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) === 'index.php'
    && isset($_GET['q'])
    && is_string($_GET['q'])
) {
    $headerIskalniNiz = trim($_GET['q']);
}

?>
<!DOCTYPE html>
<html lang="sl">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?= e($pageTitle) ?></title>
        <link rel="stylesheet" href="<?= $escBaseUrl ?>/assets/css/style.css">
        <script src="<?= $escBaseUrl ?>/assets/js/osvezi-vmesnik.js" data-prijava="<?= $escBaseUrl ?>/auth/prijava.php" defer></script>
    </head>
    <body>
        <header class="site-header">
            <div class="header-inner">
                <a href="<?= $escBaseUrl ?>/index.php" class="logo-link" aria-label="TMG power - domača stran">
                    <img src="<?= $escBaseUrl ?>/assets/slike/TMG_logo.webp" alt="TMG power" class="logo-img">
                </a>
                <form method="get"
                      action="<?= $escBaseUrl ?>/index.php"
                      class="header-search-form"
                      role="search"<?= !empty($ajaxKatalog) ? ' data-ajax' : '' ?>>
                    <input
                        id="iskanje-artiklov"<?= !empty($ajaxKatalog) ? ' data-osvezi-dodatek' : '' ?>
                        type="search"
                        name="q"
                        value="<?= e($headerIskalniNiz) ?>"
                        placeholder="Išči (npr. Elastika za vadbo)..."
                        aria-label="Iskanje po artiklih"
                        class="header-search-input"
                    >
                    <button type="submit" class="header-search-btn">Išči</button>
                </form>

                <nav class="main-nav" aria-label="Glavna navigacija">
                    <a href="<?= $escBaseUrl ?>/index.php"<?= !empty($ajaxKatalog) ? ' data-ajax' : '' ?>>Katalog</a>

                    <?php if ($vloga === ROLE_STRANKA): ?>
                        <a href="<?= $escBaseUrl ?>/stranka/kosarica.php" class="nav-cart" id="nav-kosarica" data-osvezi-dodatek>
                            Košarica
                            <?php if ($stVKosarici > 0): ?>
                                <span class="cart-badge"><?= e($oznakaKosarice) ?></span>
                            <?php endif; ?>
                        </a>
                        <a href="<?= $escBaseUrl ?>/stranka/moja-narocila.php">Moja naročila</a>
                        <a href="<?= $escBaseUrl ?>/stranka/profil.php">Profil</a>
                        <?php if ($imeUporabnika !== ''): ?>
                            <span class="nav-user" id="pozdrav-stranke" data-osvezi-dodatek>Pozdravljen, <?= e($imeUporabnika) ?></span>
                        <?php endif; ?>
                    <?php elseif ($vloga === ROLE_PRODAJALEC): ?>
                        <a href="<?= $escBaseUrl ?>/prodajalec/index.php">Artikli</a>
                        <a href="<?= $escBaseUrl ?>/prodajalec/narocila.php">Naročila</a>
                        <a href="<?= $escBaseUrl ?>/prodajalec/stranke.php">Stranke</a>
                        <a href="<?= $escBaseUrl ?>/prodajalec/profil.php">Profil</a>
                    <?php elseif ($vloga === ROLE_ADMIN): ?>

                        <a href="<?= $escBaseUrl ?>/admin/index.php">Administrator</a>
                    <?php else: ?>
                        <a href="<?= $escBaseUrl ?>/auth/prijava.php">Prijava</a>
                        <a href="<?= $escBaseUrl ?>/auth/registracija.php" class="nav-cta">Registracija</a>
                    <?php endif; ?>

                    <?php if (in_array($vloga, [ROLE_ADMIN, ROLE_PRODAJALEC, ROLE_STRANKA], true)): ?>
                        <form method="post" action="<?= $escBaseUrl ?>/auth/odjava.php" class="nav-logout-form">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <button type="submit" class="nav-cta">Odjava</button>
                        </form>
                    <?php endif; ?>
                </nav>
            </div>

            <?php if ($navNadkategorije !== []): ?>
                <nav class="category-nav" aria-label="Kategorije izdelkov" id="meni-kategorij"<?= !empty($ajaxKatalog) ? ' data-osvezi-dodatek' : '' ?>>
                    <div class="category-nav-inner">
                        <?php foreach ($navNadkategorije as $navNad): ?>
                            <?php
                            $navNadId = $navNad['id_kategorije'];
                            $navPodList = $navPodkategorije[$navNadId] ?? [];
                            $navJeAktivnaNad = ($navAktivnaNadKat === $navNadId);
                            ?>
                            <div class="cat-item<?= $navPodList !== [] ? ' has-children' : '' ?>">
                                <a
                                    href="<?= $escBaseUrl ?>/index.php?kategorija=<?= $navNadId ?>"
                                    id="kategorija-<?= $navNadId ?>"<?= !empty($ajaxKatalog) ? ' data-ajax' : '' ?>
                                    class="cat-link<?= $navJeAktivnaNad ? ' is-active' : '' ?>"
                                >
                                    <?= e($navNad['naziv']) ?>
                                </a>

                                <?php if ($navPodList !== []): ?>
                                    <div class="cat-dropdown">
                                        <div class="cat-dropdown-inner">
                                            <a
                                                href="<?= $escBaseUrl ?>/index.php?kategorija=<?= $navNadId ?>"
                                                id="vse-v-kategoriji-<?= $navNadId ?>"<?= !empty($ajaxKatalog) ? ' data-ajax' : '' ?>
                                                class="cat-dropdown-all"
                                            >
                                                Vse v: <?= e($navNad['naziv']) ?> →
                                            </a>
                                            <div class="cat-sublist">
                                                <?php foreach ($navPodList as $navPod): ?>
                                                    <?php $navPodId = $navPod['id_kategorije']; ?>
                                                    <a
                                                        href="<?= $escBaseUrl ?>/index.php?kategorija=<?= $navPodId ?>"
                                                        id="kategorija-<?= $navPodId ?>"<?= !empty($ajaxKatalog) ? ' data-ajax' : '' ?>
                                                        class="cat-sublink<?= $navAktivnaKat === $navPodId ? ' is-active' : '' ?>"
                                                    >
                                                        <?= e($navPod['naziv']) ?>
                                                    </a>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </nav>
            <?php endif; ?>
        </header>
        <main class="container">
