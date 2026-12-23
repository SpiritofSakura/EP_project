-- EP Fitnes | MySQL 8.0.16+ | Model v2 (13 tabel)
-- Skripta je namenjena prazni, ze izbrani bazi; ne brise podatkov.
-- Za obstojeco bazo v1 uporabi EP_Fitnes_migration_v2.sql.
-- Lokalno po potrebi:
-- CREATE DATABASE ep_fitnes CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- USE ep_fitnes;
SET NAMES utf8mb4;

CREATE TABLE vloga (
    id_vloge TINYINT UNSIGNED NOT NULL,
    naziv VARCHAR(30) NOT NULL,
    PRIMARY KEY (id_vloge),
    UNIQUE KEY uq_vloga_naziv (naziv),
    CONSTRAINT chk_vloga CHECK (
        (id_vloge = 1 AND naziv = 'administrator') OR
        (id_vloge = 2 AND naziv = 'prodajalec') OR
        (id_vloge = 3 AND naziv = 'stranka')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE uporabnik (
    id_uporabnika INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_vloge TINYINT UNSIGNED NOT NULL,
    ime VARCHAR(50) NOT NULL,
    priimek VARCHAR(50) NOT NULL,
    email VARCHAR(255) NOT NULL,
    geslo_hash VARCHAR(255) NOT NULL,
    email_potrjen BOOLEAN NOT NULL DEFAULT FALSE,
    aktiven BOOLEAN NOT NULL DEFAULT TRUE,
    -- Najvec en administrator, tudi ce je deaktiviran.
    admin_guard TINYINT UNSIGNED GENERATED ALWAYS AS
        (CASE WHEN id_vloge = 1 THEN 1 ELSE NULL END) VIRTUAL,
    PRIMARY KEY (id_uporabnika),
    UNIQUE KEY uq_uporabnik_email (email),
    UNIQUE KEY uq_edini_administrator (admin_guard),
    KEY ix_uporabnik_vloga_aktiven (id_vloge, aktiven),
    CONSTRAINT fk_uporabnik_vloga FOREIGN KEY (id_vloge)
        REFERENCES vloga (id_vloge) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT chk_uporabnik_aktiven CHECK (aktiven IN (0, 1)),
    CONSTRAINT chk_uporabnik_email_potrjen CHECK (email_potrjen IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE posta (
    postna_stevilka VARCHAR(10) NOT NULL,
    naziv VARCHAR(100) NOT NULL,
    PRIMARY KEY (postna_stevilka)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE naslov_stranke (
    id_uporabnika INT UNSIGNED NOT NULL,
    ulica VARCHAR(100) NOT NULL,
    hisna_stevilka VARCHAR(15) NOT NULL,
    postna_stevilka VARCHAR(10) NOT NULL,
    PRIMARY KEY (id_uporabnika),
    KEY ix_naslov_posta (postna_stevilka),
    CONSTRAINT fk_naslov_uporabnik FOREIGN KEY (id_uporabnika)
        REFERENCES uporabnik (id_uporabnika) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_naslov_posta FOREIGN KEY (postna_stevilka)
        REFERENCES posta (postna_stevilka) ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE certifikat (
    id_certifikata INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_uporabnika INT UNSIGNED NOT NULL,
    fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    aktiven BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (id_certifikata),
    UNIQUE KEY uq_certifikat_fingerprint (fingerprint),
    KEY ix_certifikat_uporabnik (id_uporabnika, aktiven),
    CONSTRAINT fk_certifikat_uporabnik FOREIGN KEY (id_uporabnika)
        REFERENCES uporabnik (id_uporabnika) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT chk_certifikat_aktiven CHECK (aktiven IN (0, 1)),
    CONSTRAINT chk_certifikat_fingerprint CHECK (fingerprint REGEXP '^[0-9a-f]{64}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE potrditveni_zeton (
    id_zetona INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_uporabnika INT UNSIGNED NOT NULL,
    -- SHA-256 zgoscevalna vrednost nakljucnega potrditvenega zetona (hex).
    zeton CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    potece_ob DATETIME NOT NULL,
    uporabljen BOOLEAN NOT NULL DEFAULT FALSE,
    PRIMARY KEY (id_zetona),
    UNIQUE KEY uq_potrditveni_zeton (zeton),
    KEY ix_zeton_uporabnik (id_uporabnika, uporabljen),
    CONSTRAINT fk_zeton_uporabnik FOREIGN KEY (id_uporabnika)
        REFERENCES uporabnik (id_uporabnika) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT chk_zeton_uporabljen CHECK (uporabljen IN (0, 1)),
    CONSTRAINT chk_zeton_format CHECK (zeton REGEXP '^[0-9a-f]{64}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kategorija (
    id_kategorije INT UNSIGNED NOT NULL AUTO_INCREMENT,
    naziv VARCHAR(100) NOT NULL,
    id_nadkategorije INT UNSIGNED NULL,
    PRIMARY KEY (id_kategorije),
    KEY ix_kategorija_nadkategorija (id_nadkategorije),
    CONSTRAINT fk_kategorija_nadkategorija FOREIGN KEY (id_nadkategorije)
        REFERENCES kategorija (id_kategorije) ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE artikel (
    id_artikla INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_kategorije INT UNSIGNED NOT NULL,
    naziv VARCHAR(150) NOT NULL,
    opis TEXT NOT NULL,
    cena DECIMAL(10,2) NOT NULL,
    aktiven BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (id_artikla),
    KEY ix_artikel_aktiven_naziv (aktiven, naziv),
    KEY ix_artikel_kategorija (id_kategorije, aktiven),
    CONSTRAINT fk_artikel_kategorija FOREIGN KEY (id_kategorije)
        REFERENCES kategorija (id_kategorije) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT chk_artikel_cena CHECK (cena >= 0),
    CONSTRAINT chk_artikel_aktiven CHECK (aktiven IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE slika_artikla (
    id_slike INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_artikla INT UNSIGNED NOT NULL,
    podatki MEDIUMBLOB NOT NULL,
    mime_tip VARCHAR(100) NOT NULL,
    glavna BOOLEAN NOT NULL DEFAULT FALSE,
    PRIMARY KEY (id_slike),
    KEY ix_slika_artikel_glavna (id_artikla, glavna),
    CONSTRAINT fk_slika_artikel FOREIGN KEY (id_artikla)
        REFERENCES artikel (id_artikla) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT chk_slika_glavna CHECK (glavna IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kosarica (
    id_uporabnika INT UNSIGNED NOT NULL,
    id_artikla INT UNSIGNED NOT NULL,
    kolicina INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (id_uporabnika, id_artikla),
    KEY ix_kosarica_artikel (id_artikla),
    CONSTRAINT fk_kosarica_uporabnik FOREIGN KEY (id_uporabnika)
        REFERENCES uporabnik (id_uporabnika) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_kosarica_artikel FOREIGN KEY (id_artikla)
        REFERENCES artikel (id_artikla) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT chk_kosarica_kolicina CHECK (kolicina > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ocena (
    id_uporabnika INT UNSIGNED NOT NULL,
    id_artikla INT UNSIGNED NOT NULL,
    ocena TINYINT UNSIGNED NOT NULL,
    datum DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_uporabnika, id_artikla),
    KEY ix_ocena_artikel (id_artikla),
    CONSTRAINT fk_ocena_uporabnik FOREIGN KEY (id_uporabnika)
        REFERENCES uporabnik (id_uporabnika) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_ocena_artikel FOREIGN KEY (id_artikla)
        REFERENCES artikel (id_artikla) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT chk_ocena_vrednost CHECK (ocena BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE narocilo (
    id_narocila INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_stranke INT UNSIGNED NOT NULL,
    datum DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status ENUM('neobdelano','potrjeno','preklicano','stornirano')
        NOT NULL DEFAULT 'neobdelano',
    PRIMARY KEY (id_narocila),
    KEY ix_narocilo_stranka_datum (id_stranke, datum),
    KEY ix_narocilo_status_datum (status, datum),
    CONSTRAINT fk_narocilo_stranka FOREIGN KEY (id_stranke)
        REFERENCES uporabnik (id_uporabnika) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT chk_narocilo_status CHECK (
        status IN ('neobdelano','potrjeno','preklicano','stornirano')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE postavka_narocila (
    id_narocila INT UNSIGNED NOT NULL,
    id_artikla INT UNSIGNED NOT NULL,
    kolicina INT UNSIGNED NOT NULL,
    cena_ob_nakupu DECIMAL(10,2) NOT NULL,
    PRIMARY KEY (id_narocila, id_artikla),
    KEY ix_postavka_artikel (id_artikla),
    CONSTRAINT fk_postavka_narocilo FOREIGN KEY (id_narocila)
        REFERENCES narocilo (id_narocila) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_postavka_artikel FOREIGN KEY (id_artikla)
        REFERENCES artikel (id_artikla) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT chk_postavka_kolicina CHECK (kolicina > 0),
    CONSTRAINT chk_postavka_cena CHECK (cena_ob_nakupu >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Poslovna pravila, ki jih izvaja PHP:
-- * Samo stranka ima naslov, kosarico, oddaja narocila in ocenjuje.
-- * Prijava in vsaka zascitena operacija preverita aktiven racun in vlogo.
-- * Potrditev e-poste preveri veljavnost zetona; v transakciji ga oznaci
--   kot uporabljenega in nastavi email_potrjen. Surov zeton se ne hrani.
-- * Vloge obstojecih racunov se ne spreminjajo; deaktivacija je UPDATE.
-- * Samo osebje ima certifikate; Apache mora preveriti veljavnost certifikata.
-- * Cikel v hierarhiji kategorij ni dovoljen; preveri celotno verigo prednikov.
-- * Za artikel je lahko najvec ena glavna slika, preverjeno v transakciji.
-- * Aktivne artikle in aktualne cene ponovno preveri pri potrditvi nakupa.
-- * Narocilo, vsaj eno postavko in praznjenje kosarice shrani atomsko.
-- * Prehodi statusa: neobdelano -> potrjeno/preklicano; potrjeno -> stornirano.
-- * Dostop do narocil, kosarice in ocen omeji na pooblasceni racun.
