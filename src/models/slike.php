<?php
declare(strict_types=1);

const NAJVEC_SLIK_ARTIKLA = 8;

function slike_artikla(PDO $pdo, int $idArtikla): array
{
    $stmt = $pdo->prepare('
        SELECT id_slike, glavna
        FROM slika_artikla
        WHERE id_artikla = :id
        ORDER BY glavna DESC, id_slike
    ');
    $stmt->execute(['id' => $idArtikla]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function preberi_sliko_artikla(PDO $pdo, int $idSlike, bool $samoAktivni = true): ?array
{
    $sql = 'SELECT s.podatki, s.mime_tip
            FROM slika_artikla s
            JOIN artikel a ON a.id_artikla = s.id_artikla
            WHERE s.id_slike = :id';
    if ($samoAktivni) {
        $sql .= ' AND a.aktiven = 1';
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['id' => $idSlike]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Kličemo v isti transakciji, potem ko je bil artikel dodan ali zaklenjen za urejanje.
function shrani_slike_artikla(PDO $pdo, int $idArtikla, array $nove, array $zamenjave, array $odstrani, int $glavna): void
{
    $obstojece = slike_artikla($pdo, $idArtikla);
    $idji = array_map('intval', array_column($obstojece, 'id_slike'));
    $izbrane = array_merge(array_keys($zamenjave), $odstrani, $glavna ? [$glavna] : []);
    foreach ($izbrane as $idSlike) {
        if (!in_array($idSlike, $idji, true)) {
            throw new InvalidArgumentException('Ena od izbranih slik ne pripada temu artiklu ali ni več na voljo.');
        }
    }
    if (array_intersect(array_keys($zamenjave), $odstrani)) {
        throw new InvalidArgumentException('Pri isti sliki izberite zamenjavo ali odstranitev.');
    }
    if ($nove && count($obstojece) - count($odstrani) + count($nove) > NAJVEC_SLIK_ARTIKLA) {
        throw new InvalidArgumentException('Artikel ima lahko največ ' . NAJVEC_SLIK_ARTIKLA . ' slik.');
    }

    $brisanje = $pdo->prepare('DELETE FROM slika_artikla WHERE id_artikla = :artikel AND id_slike = :slika');
    foreach ($odstrani as $idSlike) {
        $brisanje->execute(['artikel' => $idArtikla, 'slika' => $idSlike]);
    }

    $urejanje = $pdo->prepare('UPDATE slika_artikla SET podatki = :podatki, mime_tip = :tip WHERE id_artikla = :artikel AND id_slike = :slika');
    foreach ($zamenjave as $idSlike => $slika) {
        $urejanje->bindValue('artikel', $idArtikla, PDO::PARAM_INT);
        $urejanje->bindValue('slika', $idSlike, PDO::PARAM_INT);
        $urejanje->bindValue('podatki', $slika['podatki'], PDO::PARAM_LOB);
        $urejanje->bindValue('tip', $slika['mime_tip']);
        $urejanje->execute();
    }

    $dodajanje = $pdo->prepare('INSERT INTO slika_artikla (id_artikla, podatki, mime_tip) VALUES (:artikel, :podatki, :tip)');
    foreach ($nove as $slika) {
        $dodajanje->bindValue('artikel', $idArtikla, PDO::PARAM_INT);
        $dodajanje->bindValue('podatki', $slika['podatki'], PDO::PARAM_LOB);
        $dodajanje->bindValue('tip', $slika['mime_tip']);
        $dodajanje->execute();
    }

    $preostale = slike_artikla($pdo, $idArtikla);
    if ($preostale) {
        // Prva v seznamu je trenutna glavna slika ali prva preostala slika.
        if (!$glavna || in_array($glavna, $odstrani, true)) {
            $glavna = (int) $preostale[0]['id_slike'];
        }
        $stmt = $pdo->prepare('UPDATE slika_artikla SET glavna = (id_slike = :glavna) WHERE id_artikla = :id');
        $stmt->execute(['glavna' => $glavna, 'id' => $idArtikla]);
    }
}
