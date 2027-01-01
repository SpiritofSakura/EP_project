<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/auth.php';
require_once __DIR__ . '/../../src/helpers/api.php';

zahtevaj_post();
if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
    poslji_json(['napaka' => 'Za oddajo naročila je potrebna povezava HTTPS.'], 403);
}

try {
    $pdo = db();
    $stranka = current_user($pdo);
    if ($stranka === null) {
        poslji_json(['napaka' => 'Za oddajo naročila se prijavite.'], 401);
    }
    if ((int) $stranka['id_vloge'] !== ROLE_STRANKA) {
        poslji_json(['napaka' => 'Naročila lahko oddajajo samo stranke.'], 403);
    }

    $idStranke = (int) $stranka['id_uporabnika'];

    $pdo->beginTransaction();

    $stmt = $pdo->prepare('
        SELECT k.id_artikla, k.kolicina, a.cena, a.aktiven
        FROM kosarica k
        JOIN artikel a ON a.id_artikla = k.id_artikla
        WHERE k.id_uporabnika = :uid
        FOR UPDATE
    ');
    $stmt->execute(['uid' => $idStranke]);
    $postavke = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($postavke)) {
        $pdo->rollBack();
        poslji_json(['napaka' => 'Košarica je prazna.'], 400);
    }

    $skupaj = 0.0;
    foreach ($postavke as $p) {
        if ((int) $p['aktiven'] !== 1) {
            $pdo->rollBack();
            poslji_json(['napaka' => 'V košarici je neaktiven artikel. Odstranite ga in poskusite znova.'], 400);
        }
        $skupaj += (int) $p['kolicina'] * (float) $p['cena'];
    }

    $insNarocilo = $pdo->prepare("
        INSERT INTO narocilo (id_stranke, datum, status)
        VALUES (:uid, NOW(), 'neobdelano')
    ");
    $insNarocilo->execute(['uid' => $idStranke]);
    $idNarocila = (int) $pdo->lastInsertId();

    $insPostavka = $pdo->prepare('
        INSERT INTO postavka_narocila (id_narocila, id_artikla, kolicina, cena_ob_nakupu)
        VALUES (:nid, :aid, :kol, :cena)
    ');
    foreach ($postavke as $p) {
        $insPostavka->execute([
            'nid' => $idNarocila,
            'aid' => (int) $p['id_artikla'],
            'kol' => (int) $p['kolicina'],
            'cena' => $p['cena'],
        ]);
    }

    $delKosarica = $pdo->prepare('DELETE FROM kosarica WHERE id_uporabnika = :uid');
    $delKosarica->execute(['uid' => $idStranke]);

    $pdo->commit();

    poslji_json([
        'id_narocila' => $idNarocila,
        'skupaj' => number_format($skupaj, 2, '.', ''),
        'sporocilo' => 'Naročilo #' . $idNarocila . ' je bilo uspešno oddano.',
    ], 201);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('API – oddaja naročila: ' . $e->getMessage());
    poslji_json(['napaka' => 'Naročila trenutno ni mogoče oddati.'], 500);
}
