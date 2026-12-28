<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/db.php';

$idUporabnika = (int) ($_SESSION['id_uporabnika'] ?? 0);

// Košarica je samo za prijavljeno stranko (id_vloge = 3)
if ($idUporabnika <= 0 || (int) ($_SESSION['id_vloge'] ?? 0) !== 3) {
    header('Location: ../auth/prijava.php');
    exit;
}

// Preveri, ali je račun stranke še aktiven v bazi
try {
    $stmtUser = db()->prepare('
        SELECT aktiven
        FROM uporabnik
        WHERE id_uporabnika = :id
          AND id_vloge = 3
        LIMIT 1
    ');
    $stmtUser->execute([':id' => $idUporabnika]);
    $aktiven = $stmtUser->fetchColumn();

    if ($aktiven === false || (int) $aktiven !== 1) {
        $_SESSION = [];
        session_destroy();
        header('Location: ../auth/prijava.php');
        exit;
    }
} catch (PDOException $e) {
    error_log('Napaka pri preverjanju uporabnika v košarici: ' . $e->getMessage());
    http_response_code(500);
    exit('Prišlo je do napake. Poskusite znova pozneje.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $akcija = (string) ($_POST['akcija'] ?? 'dodaj');

    $idRaw = trim((string) ($_POST['id_artikla'] ?? ''));
    $idArtikla = ($idRaw !== '' && ctype_digit($idRaw)) ? (int) $idRaw : 0;

    $kolicinaRaw = trim((string) ($_POST['kolicina'] ?? ''));
    $kolicina = ($kolicinaRaw !== '' && ctype_digit($kolicinaRaw)) ? (int) $kolicinaRaw : null;

    if ($akcija === 'izprazni') {
        try {
            $stmt = db()->prepare('
                DELETE FROM kosarica
                WHERE id_uporabnika = :id_uporabnika
            ');
            $stmt->execute([':id_uporabnika' => $idUporabnika]);
        } catch (PDOException $e) {
            error_log('Napaka pri praznjenju košarice: ' . $e->getMessage());
        }
    } elseif ($idArtikla > 0) {
        if ($akcija === 'odstrani') {
            try {
                $stmt = db()->prepare('
                    DELETE FROM kosarica
                    WHERE id_uporabnika = :id_uporabnika
                      AND id_artikla = :id_artikla
                ');
                $stmt->execute([
                    ':id_uporabnika' => $idUporabnika,
                    ':id_artikla' => $idArtikla,
                ]);
            } catch (PDOException $e) {
                error_log('Napaka pri odstranjevanju iz košarice: ' . $e->getMessage());
            }
        } elseif ($akcija === 'posodobi') {
            if ($kolicina !== null) {
                try {
                    if ($kolicina <= 0) {
                        $stmt = db()->prepare('
                            DELETE FROM kosarica
                            WHERE id_uporabnika = :id_uporabnika
                              AND id_artikla = :id_artikla
                        ');
                        $stmt->execute([
                            ':id_uporabnika' => $idUporabnika,
                            ':id_artikla' => $idArtikla,
                        ]);
                    } else {
                        $stmt = db()->prepare('
                            UPDATE kosarica k
                            INNER JOIN artikel a ON a.id_artikla = k.id_artikla
                            SET k.kolicina = :kolicina
                            WHERE k.id_uporabnika = :id_uporabnika
                              AND k.id_artikla = :id_artikla
                              AND a.aktiven = 1
                        ');
                        $stmt->execute([
                            ':kolicina' => min($kolicina, 99),
                            ':id_uporabnika' => $idUporabnika,
                            ':id_artikla' => $idArtikla,
                        ]);
                    }
                } catch (PDOException $e) {
                    error_log('Napaka pri posodabljanju košarice: ' . $e->getMessage());
                }
            }
        } elseif ($akcija === 'dodaj') {
            $dodanaKolicina = ($kolicina !== null && $kolicina > 0) ? $kolicina : 1;

            try {
                $stmt = db()->prepare('
                    SELECT id_artikla
                    FROM artikel
                    WHERE id_artikla = :id
                      AND aktiven = 1
                    LIMIT 1
                ');
                $stmt->execute([':id' => $idArtikla]);

                if ($stmt->fetchColumn() !== false) {
                    $stmtInsert = db()->prepare('
                        INSERT INTO kosarica (id_uporabnika, id_artikla, kolicina)
                        VALUES (:id_uporabnika, :id_artikla, :kolicina)
                        ON DUPLICATE KEY UPDATE kolicina = LEAST(kolicina + :dodaj, 99)
                    ');
                    $stmtInsert->execute([
                        ':id_uporabnika' => $idUporabnika,
                        ':id_artikla' => $idArtikla,
                        ':kolicina' => min($dodanaKolicina, 99),
                        ':dodaj' => $dodanaKolicina,
                    ]);

                    $stmtCount = db()->prepare('
                        SELECT kolicina
                        FROM kosarica
                        WHERE id_uporabnika = :id_uporabnika
                          AND id_artikla = :id_artikla
                        LIMIT 1
                    ');
                    $stmtCount->execute([
                        ':id_uporabnika' => $idUporabnika,
                        ':id_artikla' => $idArtikla,
                    ]);
                    $nova = (int) $stmtCount->fetchColumn();

                    $_SESSION['kosarica_sporocilo'] = 'Izdelek je bil dodan v košarico (v košarici: ' . $nova . ').';
                } else {
                    $_SESSION['kosarica_sporocilo'] = 'Ta izdelek trenutno ni na voljo.';
                }
            } catch (PDOException $e) {
                error_log('Napaka pri dodajanju v košarico: ' . $e->getMessage());
                $_SESSION['kosarica_sporocilo'] = 'Izdelka trenutno ni bilo mogoče dodati.';
            }

            header('Location: ../artikel.php?id=' . $idArtikla);
            exit;
        }
    }

    header('Location: kosarica.php');
    exit;
}

$postavke = [];
$skupaj = 0.0;
$napakaBaze = false;

try {
    // Pred branjem počisti morebitne neaktivne artikle iz strankine košarice
    $stmtCleanup = db()->prepare('
        DELETE k
        FROM kosarica k
        INNER JOIN artikel a ON a.id_artikla = k.id_artikla
        WHERE k.id_uporabnika = :id_uporabnika
          AND a.aktiven = 0
    ');
    $stmtCleanup->execute([':id_uporabnika' => $idUporabnika]);

    $stmt = db()->prepare('
        SELECT k.id_artikla, k.kolicina, a.naziv, a.cena
        FROM kosarica k
        INNER JOIN artikel a ON a.id_artikla = k.id_artikla
        WHERE k.id_uporabnika = :id_uporabnika
          AND a.aktiven = 1
        ORDER BY a.naziv ASC
    ');
    $stmt->execute([':id_uporabnika' => $idUporabnika]);
    $vrstice = $stmt->fetchAll(PDO::FETCH_OBJ);

    foreach ($vrstice as $v) {
        $id = (int) $v->id_artikla;
        $kolicina = max(1, (int) $v->kolicina);
        $cena = (float) $v->cena;
        $vmesnaVsota = $cena * $kolicina;

        $skupaj += $vmesnaVsota;

        $postavke[] = [
            'id_artikla' => $id,
            'naziv' => (string) $v->naziv,
            'cena' => $cena,
            'kolicina' => $kolicina,
            'vmesna_vsota' => $vmesnaVsota,
        ];
    }
} catch (PDOException $e) {
    error_log('Napaka pri branju košarice: ' . $e->getMessage());
    $napakaBaze = true;
}

$pageTitle = 'Košarica – TMG power';
require_once __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="cart-page">
    <div class="cart-header">
        <h1>Košarica</h1>
        <a href="../index.php" class="btn-details">← Nazaj na katalog</a>
    </div>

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
                    <?php foreach ($postavke as $p): ?>
                        <tr>
                            <td>
                                <a href="../artikel.php?id=<?= $p['id_artikla'] ?>">
                                    <?= htmlspecialchars($p['naziv'], ENT_QUOTES, 'UTF-8') ?>
                                </a>
                            </td>
                            <td><?= number_format($p['cena'], 2, ',', '.') ?> €</td>
                            <td>
                                <div class="qty-control">
                                    <form method="post" action="kosarica.php">
                                        <input type="hidden" name="akcija" value="posodobi">
                                        <input type="hidden" name="id_artikla" value="<?= $p['id_artikla'] ?>">
                                        <input type="hidden" name="kolicina" value="<?= $p['kolicina'] - 1 ?>">
                                        <button type="submit" class="qty-btn" aria-label="Zmanjšaj količino" <?= $p['kolicina'] <= 1 ? 'disabled' : '' ?>>−</button>
                                    </form>
                                    <form method="post" action="kosarica.php">
                                        <input type="hidden" name="akcija" value="posodobi">
                                        <input type="hidden" name="id_artikla" value="<?= $p['id_artikla'] ?>">
                                        <input type="number" name="kolicina" class="qty-input" value="<?= $p['kolicina'] ?>" min="1" max="99" aria-label="Količina" onchange="this.form.submit()">
                                    </form>
                                    <form method="post" action="kosarica.php">
                                        <input type="hidden" name="akcija" value="posodobi">
                                        <input type="hidden" name="id_artikla" value="<?= $p['id_artikla'] ?>">
                                        <input type="hidden" name="kolicina" value="<?= min(99, $p['kolicina'] + 1) ?>">
                                        <button type="submit" class="qty-btn" aria-label="Povečaj količino" <?= $p['kolicina'] >= 99 ? 'disabled' : '' ?>>+</button>
                                    </form>
                                </div>
                            </td>
                            <td><strong><?= number_format($p['vmesna_vsota'], 2, ',', '.') ?> €</strong></td>
                            <td>
                                <form method="post" action="kosarica.php">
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
            <form method="post" action="kosarica.php">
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
