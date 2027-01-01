<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/auth.php';
require_once __DIR__ . '/../../src/helpers/api.php';

if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
    poslji_json(['napaka' => 'Za uporabo košarice je potrebna povezava HTTPS.'], 403);
}

$metoda = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($metoda !== 'GET' && $metoda !== 'POST') {
    header('Allow: GET, POST');
    poslji_json(['napaka' => 'Dovoljeni sta samo metodi GET in POST.'], 405);
}

function nalozi_kosarico(PDO $pdo, int $idStranke): array
{
    $stmt = $pdo->prepare('
        SELECT k.id_artikla, a.naziv, a.cena, k.kolicina,
               (k.kolicina * a.cena) AS znesek
        FROM kosarica k
        JOIN artikel a ON a.id_artikla = k.id_artikla
        WHERE k.id_uporabnika = :uid AND a.aktiven = 1
        ORDER BY a.naziv
    ');
    $stmt->execute(['uid' => $idStranke]);
    $vrstice = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $postavke = [];
    $skupaj = 0.0;
    $steviloKosov = 0;

    foreach ($vrstice as $v) {
        $znesek = (float) $v['znesek'];
        $kolicina = (int) $v['kolicina'];
        $skupaj += $znesek;
        $steviloKosov += $kolicina;

        $postavke[] = [
            'id_artikla' => (int) $v['id_artikla'],
            'naziv' => (string) $v['naziv'],
            'cena' => number_format((float) $v['cena'], 2, '.', ''),
            'kolicina' => $kolicina,
            'znesek' => number_format($znesek, 2, '.', ''),
        ];
    }

    return [
        'postavke' => $postavke,
        'skupaj' => number_format($skupaj, 2, '.', ''),
        'stevilo_kosov' => $steviloKosov,
    ];
}

try {
    $pdo = db();
    $stranka = current_user($pdo);
    if ($stranka === null) {
        poslji_json(['napaka' => 'Za uporabo košarice se prijavite.'], 401);
    }
    if ((int) $stranka['id_vloge'] !== ROLE_STRANKA) {
        poslji_json(['napaka' => 'Košarica je na voljo samo strankam.'], 403);
    }

    $idStranke = (int) $stranka['id_uporabnika'];

    if ($metoda === 'GET') {
        poslji_json(nalozi_kosarico($pdo, $idStranke));
    }

    $podatki = preberi_json_telo();
    $akcija = (string) ($podatki['akcija'] ?? '');

    if ($akcija === 'izprazni') {
        $stmt = $pdo->prepare('DELETE FROM kosarica WHERE id_uporabnika = :uid');
        $stmt->execute(['uid' => $idStranke]);
        poslji_json(nalozi_kosarico($pdo, $idStranke));
    }

    $idArtikla = filter_var($podatki['id_artikla'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    if ($idArtikla === false) {
        poslji_json(['napaka' => 'Neveljaven artikel.'], 400);
    }

    if ($akcija === 'dodaj') {
        $kolicina = filter_var($podatki['kolicina'] ?? 1, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 99],
        ]);
        if ($kolicina === false) {
            poslji_json(['napaka' => 'Neveljavna količina.'], 400);
        }

        $chk = $pdo->prepare('SELECT id_artikla FROM artikel WHERE id_artikla = :aid AND aktiven = 1');
        $chk->execute(['aid' => $idArtikla]);
        if (!$chk->fetch()) {
            poslji_json(['napaka' => 'Artikel ni na voljo.'], 404);
        }

        $stmt = $pdo->prepare('
            INSERT INTO kosarica (id_uporabnika, id_artikla, kolicina)
            VALUES (:uid, :aid, :kol)
            ON DUPLICATE KEY UPDATE kolicina = LEAST(99, kolicina + :kol_dodaj)
        ');
        $stmt->execute([
            'uid' => $idStranke,
            'aid' => $idArtikla,
            'kol' => $kolicina,
            'kol_dodaj' => $kolicina,
        ]);
    } elseif ($akcija === 'posodobi') {
        $kolicina = filter_var($podatki['kolicina'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 99],
        ]);
        if ($kolicina === false) {
            poslji_json(['napaka' => 'Neveljavna količina.'], 400);
        }

        if ($kolicina === 0) {
            $stmt = $pdo->prepare('DELETE FROM kosarica WHERE id_uporabnika = :uid AND id_artikla = :aid');
            $stmt->execute(['uid' => $idStranke, 'aid' => $idArtikla]);
        } else {
            $stmt = $pdo->prepare('
                UPDATE kosarica SET kolicina = :kol
                WHERE id_uporabnika = :uid AND id_artikla = :aid
            ');
            $stmt->execute(['kol' => $kolicina, 'uid' => $idStranke, 'aid' => $idArtikla]);
        }
    } elseif ($akcija === 'odstrani') {
        $stmt = $pdo->prepare('DELETE FROM kosarica WHERE id_uporabnika = :uid AND id_artikla = :aid');
        $stmt->execute(['uid' => $idStranke, 'aid' => $idArtikla]);
    } else {
        poslji_json(['napaka' => 'Neznana akcija košarice.'], 400);
    }

    poslji_json(nalozi_kosarico($pdo, $idStranke));
} catch (Throwable $e) {
    error_log('API – košarica: ' . $e->getMessage());
    poslji_json(['napaka' => 'Košarice trenutno ni mogoče posodobiti.'], 500);
}


