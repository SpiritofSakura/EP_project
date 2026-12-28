<?php
declare(strict_types=1);

// Katalog in podrobnosti prikazujeta isto sliko in samo aktivne artikle.
function poizvedba_aktivnih_artiklov(): string
{
    return '
        SELECT a.id_artikla, a.naziv, a.opis, a.cena, k.naziv AS kategorija_naziv,
            (SELECT s.id_slike
             FROM slika_artikla s
             WHERE s.id_artikla = a.id_artikla
             ORDER BY s.glavna DESC, s.id_slike
             LIMIT 1) AS id_slike
        FROM artikel a
        JOIN kategorija k ON k.id_kategorije = a.id_kategorije
        WHERE a.aktiven = 1
    ';
}

function aktivni_artikli(PDO $pdo): array
{
    $sql = poizvedba_aktivnih_artiklov() . ' ORDER BY a.id_artikla';
    return $pdo->query($sql)->fetchAll(PDO::FETCH_OBJ);
}

function aktivni_artikel(PDO $pdo, int $id): ?object
{
    $sql = poizvedba_aktivnih_artiklov() . ' AND a.id_artikla = :id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['id' => $id]);
    return $stmt->fetch(PDO::FETCH_OBJ) ?: null;
}
