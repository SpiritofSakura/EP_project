-- EP Fitnes | MySQL 8.0.16+
-- Lokalno: ustvarite bazo s spodnjima ukazoma, nato ju odkomentirajte
-- ali jo izberite v Workbench. Na gostovanju izberite dodeljeno bazo.
-- CREATE DATABASE ep_fitnes CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- USE ep_fitnes;
-- Skripta je namenjena prazni, ze izbrani bazi; ne brise podatkov.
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
    aktiven BOOLEAN NOT NULL DEFAULT TRUE,
    -- Najvec en administrator, tudi ce je deaktiviran.
    -- UNIQUE dopusca vec NULL vrednosti za ostale vloge.
    admin_guard TINYINT GENERATED ALWAYS AS
        (CASE WHEN id_vloge = 1 THEN 1 ELSE NULL END) VIRTUAL,
    PRIMARY KEY (id_uporabnika),
    UNIQUE KEY uq_uporabnik_email (email),
    UNIQUE KEY uq_edini_administrator (admin_guard),
    KEY ix_uporabnik_vloga_aktiven (id_vloge, aktiven),
    CONSTRAINT fk_uporabnik_vloga FOREIGN KEY (id_vloge)
        REFERENCES vloga (id_vloge) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT chk_uporabnik_aktiven CHECK (aktiven IN (0, 1))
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

CREATE TABLE artikel (
    id_artikla INT UNSIGNED NOT NULL AUTO_INCREMENT,
    naziv VARCHAR(150) NOT NULL,
    opis TEXT NOT NULL,
    cena DECIMAL(10,2) NOT NULL,
    aktiven BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (id_artikla),
    KEY ix_artikel_aktiven_naziv (aktiven, naziv),
    CONSTRAINT chk_artikel_cena CHECK (cena >= 0),
    CONSTRAINT chk_artikel_aktiven CHECK (aktiven IN (0, 1))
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

-- Poslovna pravila, ki jih mora izvajati PHP znotraj transakcij:
-- * Samo stranka (id_vloge = 3) ima naslov in oddaja narocila.
-- * Samo osebje (id_vloge IN (1,2)) ima certifikate.
-- * Vloge obstojecih racunov se ne spreminjajo; deaktivacija je UPDATE.
-- * Prijava in vsaka zascitena operacija preverita aktiven racun in vlogo.
-- * Certifikat mora preveriti Apache; fingerprint iz preverjenega certifikata
--   normaliziramo v male crke brez locil in povezemo z aktivnim racunom.
-- * Ob oddaji zaklenemo/ponovno preverimo aktivne artikle in njihove cene;
--   narocilo in vsaj eno postavko vstavimo v eni transakciji.
-- * Prehode statusa izvajamo s pogojnim UPDATE in preverimo stevilo vrstic:
--   neobdelano -> potrjeno/preklicano; potrjeno -> stornirano.
-- * Dostop do narocil stranke vedno omejimo na ID prijavljenega uporabnika.
