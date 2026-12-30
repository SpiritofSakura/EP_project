<?php
declare(strict_types=1);

function narocila_po_statusu(PDO $pdo, string $status): array
{
    // V košarici so lahko tudi artikli, ki jih stranka še ni naročila.
    // Zato beremo samo oddana naročila in njihove postavke.
    $stmt = $pdo->prepare('
        SELECT n.id_narocila, n.datum, u.ime, u.priimek,
               SUM(p.kolicina * p.cena_ob_nakupu) AS skupaj
        FROM narocilo n
        JOIN uporabnik u ON u.id_uporabnika = n.id_stranke
        JOIN postavka_narocila p ON p.id_narocila = n.id_narocila
        WHERE n.status = :status
        GROUP BY n.id_narocila, n.datum, u.ime, u.priimek
        ORDER BY n.datum DESC, n.id_narocila DESC
    ');
    $stmt->execute(['status' => $status]);
    return $stmt->fetchAll();
}

function podatki_narocila(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('
        SELECT n.datum, n.status, u.ime, u.priimek, u.email,
               SUM(p.kolicina * p.cena_ob_nakupu) AS skupaj
        FROM narocilo n
        JOIN uporabnik u ON u.id_uporabnika = n.id_stranke
        LEFT JOIN postavka_narocila p ON p.id_narocila = n.id_narocila
        WHERE n.id_narocila = :id
        GROUP BY n.id_narocila, n.datum, n.status, u.ime, u.priimek, u.email
    ');
    $stmt->execute(['id' => $id]);
    return $stmt->fetch() ?: null;
}

function postavke_narocila(PDO $pdo, int $id): array
{
    // Tudi če se je cena spremenila ali je artikel neaktiven, nakup ostane enak.
    $stmt = $pdo->prepare('
        SELECT a.naziv, p.kolicina, p.cena_ob_nakupu,
               p.kolicina * p.cena_ob_nakupu AS znesek
        FROM postavka_narocila p
        JOIN artikel a ON a.id_artikla = p.id_artikla
        WHERE p.id_narocila = :id
        ORDER BY a.naziv
    ');
    $stmt->execute(['id' => $id]);
    return $stmt->fetchAll();
}

function spremeni_status_narocila(PDO $pdo, int $id, string $novStatus): bool
{
    if ($novStatus === 'potrjeno' || $novStatus === 'preklicano') {
        $prejsnjiStatus = 'neobdelano';
    } elseif ($novStatus === 'stornirano') {
        $prejsnjiStatus = 'potrjeno';
    } else {
        return false;
    }

    // Če je drug prodajalec medtem obdelal naročilo, se vrstica ne spremeni.
    $stmt = $pdo->prepare('
        UPDATE narocilo SET status = :nov
        WHERE id_narocila = :id AND status = :prejsnji
    ');
    $stmt->execute(['nov' => $novStatus, 'id' => $id, 'prejsnji' => $prejsnjiStatus]);
    return $stmt->rowCount() === 1;
}

function nakupi_stranke(PDO $pdo, int $idStranke, ?int $idNarocila = null): array
{
    $sql = '
        SELECT n.id_narocila, n.datum, n.status,
               COALESCE(SUM(p.kolicina * p.cena_ob_nakupu), 0.00) AS skupaj
        FROM narocilo n
        LEFT JOIN postavka_narocila p ON p.id_narocila = n.id_narocila
        WHERE n.id_stranke = :stranka
    ';
    $parametri = ['stranka' => $idStranke];
    if ($idNarocila !== null) {
        $sql .= ' AND n.id_narocila = :id';
        $parametri['id'] = $idNarocila;
    }
    $sql .= ' GROUP BY n.id_narocila, n.datum, n.status
              ORDER BY n.datum DESC, n.id_narocila DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametri);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
