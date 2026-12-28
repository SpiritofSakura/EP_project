<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/auth.php';
require_once __DIR__ . '/../../src/helpers/users.php';

final class BlagajnaException extends RuntimeException
{
}

function blagajna_cart_hash(array $postavke): string
{
    $deli = [];
    foreach ($postavke as $p) {
        $id = (int) $p['id_artikla'];
        $kolicina = (int) $p['kolicina'];
        $cenaNorm = number_format((float) $p['cena_raw'], 2, '.', '');
        $deli[$id] = sprintf('%d:%d:%s', $id, $kolicina, $cenaNorm);
    }
    ksort($deli, SORT_NUMERIC);

    return hash('sha256', implode('|', $deli));
}

function blagajna_format_eur(int $centi): string
{
    return number_format($centi / 100, 2, ',', '.') . ' €';
}

function blagajna_cena_v_cente(string $cenaRaw): int
{
    return (int) round((float) $cenaRaw * 100);
}

$pdo = db();
$customer = require_role($pdo, [ROLE_STRANKA]);
$idUporabnika = (int) $customer['id_uporabnika'];

$statusOznake = [
    'neobdelano' => 'Neobdelano',
    'potrjeno' => 'Potrjeno',
    'preklicano' => 'Preklicano',
    'stornirano' => 'Stornirano',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? null;
    if (!csrf_verify(is_string($csrf) ? $csrf : null)) {
        auth_deny_access(403, 'Neveljaven varnostni žeton obrazca.');
    }

    $prikazaniHash = $_POST['kosarica_hash'] ?? null;
    if (
        !is_string($prikazaniHash)
        || strlen($prikazaniHash) !== 64
        || strspn($prikazaniHash, '0123456789abcdef') !== 64
    ) {
        $_SESSION['blagajna_napaka'] = 'Povzetek košarice ni veljaven. Preglejte košarico in poskusite znova.';
        header('Location: blagajna.php');
        exit;
    }

    try {
        $novoIdNarocila = user_run_in_transaction($pdo, static function (PDO $tx) use ($idUporabnika, $prikazaniHash): int {
            $stmtUser = $tx->prepare('
                SELECT id_uporabnika
                FROM uporabnik
                WHERE id_uporabnika = :id_uporabnika
                  AND id_vloge = :id_vloge
                  AND aktiven = 1
                LIMIT 1
                FOR UPDATE
            ');
            $stmtUser->execute([
                ':id_uporabnika' => $idUporabnika,
                ':id_vloge' => ROLE_STRANKA,
            ]);
            if ($stmtUser->fetchColumn() === false) {
                throw new BlagajnaException('Račun stranke ni aktiven.');
            }

            $stmtNaslov = $tx->prepare('
                SELECT ns.id_uporabnika
                FROM naslov_stranke ns
                INNER JOIN posta p ON p.postna_stevilka = ns.postna_stevilka
                WHERE ns.id_uporabnika = :id_uporabnika
                LIMIT 1
                FOR UPDATE
            ');
            $stmtNaslov->execute([':id_uporabnika' => $idUporabnika]);
            if ($stmtNaslov->fetchColumn() === false) {
                throw new BlagajnaException('Pred oddajo naročila morate v profilu dopolniti naslov za dostavo.');
            }

            $stmtCart = $tx->prepare('
                SELECT k.id_artikla, k.kolicina, a.naziv, a.cena, a.aktiven
                FROM kosarica k
                INNER JOIN artikel a ON a.id_artikla = k.id_artikla
                WHERE k.id_uporabnika = :id_uporabnika
                ORDER BY k.id_artikla ASC
                FOR UPDATE
            ');
            $stmtCart->execute([':id_uporabnika' => $idUporabnika]);
            $vrstice = $stmtCart->fetchAll(PDO::FETCH_ASSOC);

            if ($vrstice === []) {
                throw new BlagajnaException('Vaša košarica je prazna.');
            }

            $postavkeZaVnos = [];
            foreach ($vrstice as $v) {
                $idArtikla = (int) $v['id_artikla'];
                $kolicina = (int) $v['kolicina'];
                $aktiven = (int) $v['aktiven'];
                $cenaRaw = (string) $v['cena'];

                if ($aktiven !== 1) {
                    throw new BlagajnaException(
                        'Izdelek "' . (string) $v['naziv'] . '" trenutno ni več na voljo. Preglejte posodobljeno košarico in potrdite naročilo znova.'
                    );
                }

                if ($kolicina <= 0) {
                    throw new BlagajnaException('Količina v košarici ni veljavna. Preglejte košarico in poskusite znova.');
                }

                if ((float) $cenaRaw < 0) {
                    throw new BlagajnaException('Cena izdelka ni veljavna.');
                }

                $postavkeZaVnos[] = [
                    'id_artikla' => $idArtikla,
                    'kolicina' => $kolicina,
                    'cena_raw' => $cenaRaw,
                ];
            }

            $aktualniHash = blagajna_cart_hash($postavkeZaVnos);
            if (!hash_equals($prikazaniHash, $aktualniHash)) {
                throw new BlagajnaException(
                    'Vsebina košarice ali cene izdelkov so se medtem spremenile. Preglejte posodobljen povzetek in potrdite naročilo znova.'
                );
            }

            $stmtNarocilo = $tx->prepare("
                INSERT INTO narocilo (id_stranke, status)
                VALUES (:id_stranke, 'neobdelano')
            ");
            $stmtNarocilo->execute([':id_stranke' => $idUporabnika]);

            $idNarocila = (int) $tx->lastInsertId();
            if ($idNarocila <= 0) {
                throw new RuntimeException('Baza ni vrnila ID novega naročila.');
            }

            $stmtPostavka = $tx->prepare('
                INSERT INTO postavka_narocila (id_narocila, id_artikla, kolicina, cena_ob_nakupu)
                VALUES (:id_narocila, :id_artikla, :kolicina, :cena_ob_nakupu)
            ');
            foreach ($postavkeZaVnos as $p) {
                $stmtPostavka->execute([
                    ':id_narocila' => $idNarocila,
                    ':id_artikla' => $p['id_artikla'],
                    ':kolicina' => $p['kolicina'],
                    ':cena_ob_nakupu' => $p['cena_raw'],
                ]);
            }

            $stmtClear = $tx->prepare('
                DELETE FROM kosarica
                WHERE id_uporabnika = :id_uporabnika
            ');
            $stmtClear->execute([':id_uporabnika' => $idUporabnika]);

            return $idNarocila;
        });

        $_SESSION['blagajna_uspeh_id'] = $novoIdNarocila;
    } catch (BlagajnaException $e) {
        $_SESSION['blagajna_napaka'] = $e->getMessage();
    } catch (Throwable $e) {
        error_log('Napaka pri oddaji naročila: ' . $e->getMessage());
        $_SESSION['blagajna_napaka'] = 'Naročila trenutno ni bilo mogoče oddati. Poskusite znova pozneje.';
    }

    header('Location: blagajna.php');
    exit;
}

$napakaSporocilo = null;
if (isset($_SESSION['blagajna_napaka']) && is_string($_SESSION['blagajna_napaka'])) {
    $napakaSporocilo = $_SESSION['blagajna_napaka'];
    unset($_SESSION['blagajna_napaka']);
}

$uspehNarociloId = null;
if (isset($_SESSION['blagajna_uspeh_id']) && is_int($_SESSION['blagajna_uspeh_id'])) {
    $uspehNarociloId = $_SESSION['blagajna_uspeh_id'];
    unset($_SESSION['blagajna_uspeh_id']);
}

$opozoriloSporocilo = null;
$napakaBaze = false;

$potrjenoNarocilo = null;
$potrjenePostavke = [];
$potrjenoSkupajCenti = 0;

$podatkiStranke = null;
$postavke = [];
$skupajCenti = 0;
$kosaricaHash = '';

try {
    if ($uspehNarociloId !== null && $uspehNarociloId > 0) {
        $stmtNarocilo = $pdo->prepare('
            SELECT id_narocila, datum, status
            FROM narocilo
            WHERE id_narocila = :id_narocila
              AND id_stranke = :id_stranke
            LIMIT 1
        ');
        $stmtNarocilo->execute([
            ':id_narocila' => $uspehNarociloId,
            ':id_stranke' => $idUporabnika,
        ]);
        $najdeno = $stmtNarocilo->fetch(PDO::FETCH_ASSOC);

        if ($najdeno !== false) {
            $potrjenoNarocilo = $najdeno;

            $stmtPostavke = $pdo->prepare('
                SELECT
                    pn.id_artikla,
                    pn.kolicina,
                    pn.cena_ob_nakupu,
                    a.naziv,
                    (SELECT s.id_slike
                     FROM slika_artikla s
                     WHERE s.id_artikla = a.id_artikla
                     ORDER BY s.glavna DESC, s.id_slike ASC
                     LIMIT 1) AS id_slike
                FROM postavka_narocila pn
                INNER JOIN artikel a ON a.id_artikla = pn.id_artikla
                WHERE pn.id_narocila = :id_narocila
                ORDER BY a.naziv ASC
            ');
            $stmtPostavke->execute([':id_narocila' => $uspehNarociloId]);
            $vrsticePotrjene = $stmtPostavke->fetchAll(PDO::FETCH_ASSOC);

            foreach ($vrsticePotrjene as $v) {
                $kolicina = (int) $v['kolicina'];
                $cenaCenti = blagajna_cena_v_cente((string) $v['cena_ob_nakupu']);
                $vmesnaCenti = $cenaCenti * $kolicina;
                $potrjenoSkupajCenti += $vmesnaCenti;

                $potrjenePostavke[] = [
                    'id_artikla' => (int) $v['id_artikla'],
                    'naziv' => (string) $v['naziv'],
                    'kolicina' => $kolicina,
                    'cena_centi' => $cenaCenti,
                    'vmesna_centi' => $vmesnaCenti,
                    'id_slike' => $v['id_slike'] !== null ? (int) $v['id_slike'] : null,
                ];
            }
        }
    }

    if ($potrjenoNarocilo === null) {
        $stmtCleanup = $pdo->prepare('
            DELETE k
            FROM kosarica k
            INNER JOIN artikel a ON a.id_artikla = k.id_artikla
            WHERE k.id_uporabnika = :id_uporabnika
              AND a.aktiven = 0
        ');
        $stmtCleanup->execute([':id_uporabnika' => $idUporabnika]);
        if ($stmtCleanup->rowCount() > 0) {
            $opozoriloSporocilo = 'Nekateri izdelki iz vaše košarice niso več na voljo in so bili odstranjeni.';
        }

        $stmtStranka = $pdo->prepare('
            SELECT
                u.ime,
                u.priimek,
                u.email,
                ns.ulica,
                ns.hisna_stevilka,
                ns.postna_stevilka,
                p.naziv AS kraj
            FROM uporabnik u
            LEFT JOIN naslov_stranke ns ON ns.id_uporabnika = u.id_uporabnika
            LEFT JOIN posta p ON p.postna_stevilka = ns.postna_stevilka
            WHERE u.id_uporabnika = :id_uporabnika
            LIMIT 1
        ');
        $stmtStranka->execute([':id_uporabnika' => $idUporabnika]);
        $strankaRow = $stmtStranka->fetch(PDO::FETCH_ASSOC);
        $podatkiStranke = $strankaRow !== false ? $strankaRow : null;

        $stmt = $pdo->prepare('
            SELECT
                k.id_artikla,
                k.kolicina,
                a.naziv,
                a.cena,
                (SELECT s.id_slike
                 FROM slika_artikla s
                 WHERE s.id_artikla = a.id_artikla
                 ORDER BY s.glavna DESC, s.id_slike ASC
                 LIMIT 1) AS id_slike
            FROM kosarica k
            INNER JOIN artikel a ON a.id_artikla = k.id_artikla
            WHERE k.id_uporabnika = :id_uporabnika
              AND a.aktiven = 1
            ORDER BY a.naziv ASC
        ');
        $stmt->execute([':id_uporabnika' => $idUporabnika]);
        $vrstice = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($vrstice as $v) {
            $kolicina = max(1, (int) $v['kolicina']);
            $cenaRaw = (string) $v['cena'];
            $cenaCenti = blagajna_cena_v_cente($cenaRaw);
            $vmesnaCenti = $cenaCenti * $kolicina;
            $skupajCenti += $vmesnaCenti;

            $postavke[] = [
                'id_artikla' => (int) $v['id_artikla'],
                'naziv' => (string) $v['naziv'],
                'cena_raw' => $cenaRaw,
                'cena_centi' => $cenaCenti,
                'kolicina' => $kolicina,
                'vmesna_centi' => $vmesnaCenti,
                'id_slike' => $v['id_slike'] !== null ? (int) $v['id_slike'] : null,
            ];
        }

        if ($postavke !== []) {
            $kosaricaHash = blagajna_cart_hash($postavke);
        }
    }
} catch (PDOException $e) {
    error_log('Napaka pri pripravi blagajne: ' . $e->getMessage());
    $napakaBaze = true;
}

$imaVeljavenNaslov = $podatkiStranke !== null
    && $podatkiStranke['ulica'] !== null
    && $podatkiStranke['hisna_stevilka'] !== null
    && $podatkiStranke['postna_stevilka'] !== null
    && $podatkiStranke['kraj'] !== null;

$pageTitle = 'Blagajna – TMG power';
require_once __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="cart-page">
    <div class="cart-header">
        <h1>Blagajna</h1>
        <a href="<?= $potrjenoNarocilo !== null ? '../index.php' : 'kosarica.php' ?>" class="btn-details">
            <?= $potrjenoNarocilo !== null ? '← Nazaj na katalog' : '← Nazaj na košarico' ?>
        </a>
    </div>

    <?php if ($napakaBaze): ?>
        <p class="empty-msg">Blagajne trenutno ni mogoče prikazati. Poskusite znova pozneje.</p>
    <?php elseif ($potrjenoNarocilo !== null): ?>
        <?php
        $datumRaw = (string) $potrjenoNarocilo['datum'];
        $datumObj = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $datumRaw);
        $datumIzpis = $datumObj !== false ? $datumObj->format('d. m. Y H:i') : $datumRaw;
        $statusKey = (string) $potrjenoNarocilo['status'];
        $statusIzpis = $statusOznake[$statusKey] ?? $statusKey;
        ?>
        <div class="checkout-notice checkout-notice-success" role="status">
            <strong>Hvala za naročilo!</strong> Vaše naročilo št. <strong>#<?= (int) $potrjenoNarocilo['id_narocila'] ?></strong>
            je bilo uspešno oddano (<?= e($datumIzpis) ?>). Status: <strong><?= e($statusIzpis) ?></strong>.
        </div>

        <div class="cart-table-wrap">
            <table class="cart-table">
                <thead>
                    <tr>
                        <th>Izdelek</th>
                        <th>Cena ob nakupu</th>
                        <th>Količina</th>
                        <th>Skupaj</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($potrjenePostavke as $p): ?>
                        <tr>
                            <td>
                                <div class="cart-item">
                                    <?php if ($p['id_slike'] !== null): ?>
                                        <img src="../slika.php?id=<?= $p['id_slike'] ?>"
                                             alt="<?= e($p['naziv']) ?>"
                                             class="cart-item-img">
                                    <?php else: ?>
                                        <div class="cart-item-img-placeholder">Brez slike</div>
                                    <?php endif; ?>

                                    <span class="cart-item-name"><?= e($p['naziv']) ?></span>
                                </div>
                            </td>
                            <td><?= blagajna_format_eur($p['cena_centi']) ?></td>
                            <td><?= $p['kolicina'] ?></td>
                            <td><strong><?= blagajna_format_eur($p['vmesna_centi']) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="cart-summary">
            <a href="moja-narocila.php" class="btn-details">Moja naročila</a>
            <div class="cart-total-box">
                <span class="cart-total">Skupaj za plačilo: <strong><?= blagajna_format_eur($potrjenoSkupajCenti) ?></strong></span>
                <a href="../index.php" class="btn-details">Nadaljuj z nakupom</a>
            </div>
        </div>
    <?php else: ?>
        <?php if ($napakaSporocilo !== null): ?>
            <div class="checkout-notice checkout-notice-error" role="alert">
                <?= e($napakaSporocilo) ?>
            </div>
        <?php endif; ?>

        <?php if ($opozoriloSporocilo !== null): ?>
            <div class="checkout-notice checkout-notice-warning" role="status">
                <?= e($opozoriloSporocilo) ?>
            </div>
        <?php endif; ?>

        <?php if ($postavke === []): ?>
            <p class="empty-msg">Vaša košarica je trenutno prazna. Dodajte izdelke, preden nadaljujete na blagajno.</p>
        <?php else: ?>
            <div class="checkout-card">
                <h2>Podatki za dostavo</h2>
                <?php if ($podatkiStranke !== null): ?>
                    <p>
                        <strong><?= e((string) $podatkiStranke['ime'] . ' ' . (string) $podatkiStranke['priimek']) ?></strong><br>
                        <?= e((string) $podatkiStranke['email']) ?>
                    </p>
                <?php endif; ?>

                <?php if ($imaVeljavenNaslov): ?>
                    <p>
                        <?= e((string) $podatkiStranke['ulica'] . ' ' . (string) $podatkiStranke['hisna_stevilka']) ?><br>
                        <?= e((string) $podatkiStranke['postna_stevilka'] . ' ' . (string) $podatkiStranke['kraj']) ?>
                    </p>
                <?php else: ?>
                    <div class="checkout-notice checkout-notice-warning">
                        Naslov za dostavo še ni vnesen. Pred oddajo naročila ga dopolnite na strani
                        <a href="profil.php">Moj profil</a>.
                    </div>
                <?php endif; ?>
            </div>

            <h2>Povzetek naročila (predračun)</h2>
            <div class="cart-table-wrap">
                <table class="cart-table">
                    <thead>
                        <tr>
                            <th>Izdelek</th>
                            <th>Cena</th>
                            <th>Količina</th>
                            <th>Skupaj</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($postavke as $p): ?>
                            <tr>
                                <td>
                                    <div class="cart-item">
                                        <?php if ($p['id_slike'] !== null): ?>
                                            <a href="../artikel.php?id=<?= $p['id_artikla'] ?>">
                                                <img src="../slika.php?id=<?= $p['id_slike'] ?>"
                                                     alt="<?= e($p['naziv']) ?>"
                                                     class="cart-item-img">
                                            </a>
                                        <?php else: ?>
                                            <div class="cart-item-img-placeholder">Brez slike</div>
                                        <?php endif; ?>

                                        <a href="../artikel.php?id=<?= $p['id_artikla'] ?>" class="cart-item-name">
                                            <?= e($p['naziv']) ?>
                                        </a>
                                    </div>
                                </td>
                                <td><?= blagajna_format_eur($p['cena_centi']) ?></td>
                                <td><?= $p['kolicina'] ?></td>
                                <td><strong><?= blagajna_format_eur($p['vmesna_centi']) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="cart-summary">
                <a href="kosarica.php" class="btn-details">Uredi košarico</a>

                <form method="post" action="blagajna.php" class="cart-total-box">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="kosarica_hash" value="<?= e($kosaricaHash) ?>">
                    <span class="cart-total">Skupaj za plačilo: <strong><?= blagajna_format_eur($skupajCenti) ?></strong></span>
                    <button type="submit" class="btn-details" <?= $imaVeljavenNaslov ? '' : 'disabled' ?>>
                        Oddaj naročilo
                    </button>
                </form>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../../src/views/layout/footer.php'; ?>
