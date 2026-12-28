<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/auth.php';
require_once __DIR__ . '/../../src/helpers/users.php';

$pdo = db();
$customer = require_role($pdo, [ROLE_STRANKA]);
$idUporabnika = (int)$customer['id_uporabnika'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf =$_POST['csrf_token'] ?? null;
    if (!csrf_verify(is_string($csrf) ?$csrf : null)) {
        auth_deny_access(403, 'Neveljaven varnostni žeton obrazca.');
    }

    $akcija = (string) ($_POST['akcija'] ?? 'dodaj');

    $idRaw = trim((string) ($_POST['id_artikla'] ?? ''));
    $idArtikla = ($idRaw !== '' && ctype_digit($idRaw)) ? (int)$idRaw : 0;

    $kolicinaRaw = trim((string) ($_POST['kolicina'] ?? ''));
    $kolicina = ($kolicinaRaw !== '' && ctype_digit($kolicinaRaw)) ? (int)$kolicinaRaw : null;

    if ($akcija === 'izprazni') {
        try {
            $stmt =$pdo->prepare('
                DELETE FROM kosarica
                WHERE id_uporabnika = :id_uporabnika
            ');
            $stmt->execute([':id_uporabnika' =>$idUporabnika]);
        } catch (PDOException $e) {
            error_log('Napaka pri praznjenju košarice: ' . $e->getMessage());
            $_SESSION['kosarica_napaka'] = 'Košarice ni bilo mogoče izprazniti.';
        }
    } elseif ($idArtikla > 0) {
        if ($akcija === 'odstrani') {
            try {
                $stmt = $pdo->prepare(' DELETE FROM kosarica WHERE id_uporabnika = :id_uporabnika AND id_artikla = :id_artikla ');$stmt->execute([
                    ':id_uporabnika' => $idUporabnika,
                    ':id_artikla' => $idArtikla,
                ]);
            } catch (PDOException $e) {
                error_log('Napaka pri odstranjevanju iz košarice: ' . $e->getMessage());
                $_SESSION['kosarica_napaka'] = 'Artikla ni bilo mogoče odstraniti.';
            }
        } elseif ($akcija === 'posodobi') {
            if ($kolicina !== null) {
                try {
                    if ($kolicina <= 0) {$stmt = $pdo->prepare(' DELETE FROM kosarica WHERE id_uporabnika = :id_uporabnika AND id_artikla = :id_artikla ');$stmt->execute([
                            ':id_uporabnika' => $idUporabnika,
                            ':id_artikla' => $idArtikla,
                        ]);
                    } else {
                        $stmt = $pdo->prepare(' UPDATE kosarica k INNER JOIN artikel a ON a.id_artikla = k.id_artikla SET k.kolicina = :kolicina WHERE k.id_uporabnika = :id_uporabnika AND k.id_artikla = :id_artikla AND a.aktiven = 1 ');$stmt->execute([
                            ':kolicina' => min($kolicina, 99), ':id_uporabnika' =>$idUporabnika,
                            ':id_artikla' => $idArtikla,
                        ]);
                    }
                } catch (PDOException $e) {
                    error_log('Napaka pri posodabljanju košarice: ' . $e->getMessage());
                    $_SESSION['kosarica_napaka'] = 'Količine ni bilo mogoče posodobiti.';
                }
            }
        } elseif ($akcija === 'dodaj') {
            $dodanaKolicina = min(($kolicina !== null && $kolicina > 0) ?$kolicina : 1, 99);

            try {
                $stmt =$pdo->prepare('
                    SELECT id_artikla
                    FROM artikel
                    WHERE id_artikla = :id
                      AND aktiven = 1
                    LIMIT 1
                ');
                $stmt->execute([':id' =>$idArtikla]);

                if ($stmt->fetchColumn() !== false) {$stmtInsert = $pdo->prepare(' INSERT INTO kosarica (id_uporabnika, id_artikla, kolicina) VALUES (:id_uporabnika, :id_artikla, :kolicina) ON DUPLICATE KEY UPDATE kolicina = LEAST(kolicina + :dodaj, 99) ');$stmtInsert->execute([
                        ':id_uporabnika' => $idUporabnika,
                        ':id_artikla' => $idArtikla,
                        ':kolicina' => $dodanaKolicina,
                        ':dodaj' => $dodanaKolicina,
                    ]);
                    $_SESSION['kosarica_sporocilo'] = 'Artikel je dodan v košarico.';
                    $_SESSION['kosarica_uspeh'] = true;
                } else {
                    $_SESSION['kosarica_sporocilo'] = 'Ta izdelek trenutno ni na voljo.';
                }
            } catch (PDOException $e) {
                error_log('Napaka pri dodajanju v košarico: ' . $e->getMessage());$_SESSION['kosarica_sporocilo'] = 'Izdelka trenutno ni bilo mogoče dodati.';
            }

            header('Location: ../artikel.php?id=' . $idArtikla, true, 303);
            exit;
        }
    }

    header('Location: kosarica.php', true, 303);
    exit;
}

$postavke = [];$skupaj = 0.0;
$napakaBaze = false;
$napakaSpremembe = $_SESSION['kosarica_napaka'] ?? '';
unset($_SESSION['kosarica_napaka']);

try {
    $stmtCleanup =$pdo->prepare('
        DELETE k
        FROM kosarica k
        INNER JOIN artikel a ON a.id_artikla = k.id_artikla
        WHERE k.id_uporabnika = :id_uporabnika
          AND a.aktiven = 0
    ');
    $stmtCleanup->execute([':id_uporabnika' =>$idUporabnika]);

    $stmt =$pdo->prepare('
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
    $stmt->execute([':id_uporabnika' =>$idUporabnika]);
    $vrstice =$stmt->fetchAll(PDO::FETCH_OBJ);

    foreach ($vrstice as$v) {
        $id = (int)$v->id_artikla;
        $kolicina = max(1, (int)$v->kolicina);
        $cena = (float)$v->cena;
        $vmesnaVsota = $cena * $kolicina;

        $skupaj +=$vmesnaVsota;

        $postavke[] = [
            'id_artikla' => $id,
            'naziv' => (string) $v->naziv,
            'cena' => $cena,
            'kolicina' => $kolicina,
            'vmesna_vsota' => $vmesnaVsota,
            'id_slike' => $v->id_slike !== null ? (int) $v->id_slike : null,
        ];
    }
} catch (PDOException $e) {
    error_log('Napaka pri branju košarice: ' . $e->getMessage());$napakaBaze = true;
}

$pageTitle = 'Košarica – TMG power';
$izpisKosarice = $napakaSpremembe ?: ($napakaBaze
    ? 'Košarice trenutno ni mogoče prikazati.'
    : ($postavke === [] ? 'Košarica je prazna.' : 'Skupaj ' . number_format($skupaj, 2, ',', '.') . ' €'));
require_once __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="cart-page" id="vsebina-kosarice" tabindex="-1" data-osvezi data-izpis="<?= e($izpisKosarice) ?>">
    <div class="cart-header">
        <h1>Košarica</h1>
        <a href="../index.php" class="btn-details">← Nazaj na katalog</a>
    </div>

    <?php if ($napakaSpremembe !== ''): ?>
        <p class="auth-error" role="alert"><?= e($napakaSpremembe) ?></p>
    <?php endif; ?>

    <?php if ($napakaBaze): ?>
        <p class="empty-msg">Košarice trenutno ni mogoče prikazati. Poskusite znova pozneje.</p>
    <?php elseif ($postavke === []): ?>
        <p class="empty-msg">Vaša košarica je trenutno prazna.</p>
    <?php else: ?>
        <div class="cart-table-wrap">
            <table class="cart-table">
                <thead>
                    <tr>
                        <th>Izdelek</th>
                        <th>Cena</th>
                        <th>Količina</th>
                        <th>Skupaj</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($postavke as$p): ?>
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
                            <td><?= number_format($p['cena'], 2, ',', '.') ?> €</td>
                            <td>
                                <div class="qty-control">
                                    <form method="post" action="kosarica.php" data-ajax>
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="akcija" value="posodobi">
                                        <input type="hidden" name="id_artikla" value="<?= $p['id_artikla'] ?>">
                                        <input type="hidden" name="kolicina" value="<?= $p['kolicina'] - 1 ?>">
                                        <button type="submit" class="qty-btn" id="zmanjsaj-<?= $p['id_artikla'] ?>" aria-label="Zmanjšaj količino" <?= $p['kolicina'] <= 1 ? 'disabled' : '' ?>>−</button>
                                    </form>
                                    <form method="post" action="kosarica.php" data-ajax>
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="akcija" value="posodobi">
                                        <input type="hidden" name="id_artikla" value="<?= $p['id_artikla'] ?>">
                                        <input type="number" name="kolicina" class="qty-input" id="kolicina-<?= $p['id_artikla'] ?>" value="<?= $p['kolicina'] ?>" min="1" max="99" aria-label="Količina" required>
                                        <button type="submit" class="qty-btn qty-save" id="posodobi-<?= $p['id_artikla'] ?>">Shrani</button>
                                    </form>
                                    <form method="post" action="kosarica.php" data-ajax>
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="akcija" value="posodobi">
                                        <input type="hidden" name="id_artikla" value="<?= $p['id_artikla'] ?>">
                                        <input type="hidden" name="kolicina" value="<?= min(99, $p['kolicina'] + 1) ?>">
                                        <button type="submit" class="qty-btn" id="povecaj-<?= $p['id_artikla'] ?>" aria-label="Povečaj količino" <?= $p['kolicina'] >= 99 ? 'disabled' : '' ?>>+</button>
                                    </form>
                                </div>
                            </td>
                            <td><strong><?= number_format($p['vmesna_vsota'], 2, ',', '.') ?> €</strong></td>
                            <td>
                                <form method="post" action="kosarica.php" data-ajax>
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="akcija" value="odstrani">
                                    <input type="hidden" name="id_artikla" value="<?= $p['id_artikla'] ?>">
                                    <button type="submit" class="btn-link-danger">Odstrani</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="cart-summary">
            <form method="post" action="kosarica.php" data-ajax>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="akcija" value="izprazni">
                <button type="submit" class="btn-link-danger">Izprazni košarico</button>
            </form>

            <div class="cart-total-box">
                <span class="cart-total">Skupaj: <strong><?= number_format($skupaj, 2, ',', '.') ?> €</strong></span>
                <a href="blagajna.php" class="btn-details">Nadaljuj na blagajno</a>
            </div>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../../src/views/layout/footer.php'; ?>
