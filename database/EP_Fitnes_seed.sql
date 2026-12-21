-- Zacetni podatki za prazno bazo po uvozu EP_Fitnes_schema.sql.
-- Ne vsebuje gesel, osebnih podatkov ali izmisljenih certifikatov.
SET NAMES utf8mb4;
START TRANSACTION;
INSERT INTO vloga (id_vloge, naziv) VALUES
    (1, 'administrator'), (2, 'prodajalec'), (3, 'stranka');

INSERT INTO posta (postna_stevilka, naziv) VALUES
    ('1000', 'Ljubljana'), ('2000', 'Maribor'), ('3000', 'Celje'),
    ('3320', 'Velenje'), ('4000', 'Kranj');

INSERT INTO artikel (id_artikla, naziv, opis, cena, aktiven) VALUES
    (1, 'Elastika za vadbo', 'Elastika za vaje za moč in gibljivost.', 12.50, TRUE),
    (2, 'Ročka 10 kg', 'Ročka za vadbo z utežmi.', 29.99, TRUE),
    (3, 'Vadbena podloga', 'Podloga za vadbo na tleh.', 24.99, FALSE),
    (4, 'Kolebnica', 'Nastavljiva kolebnica za kondicijsko vadbo.', 9.90, TRUE),
    (5, 'Fitnes bidon', 'Steklenica za vodo, 750 ml.', 8.49, TRUE);
COMMIT;

-- Administratorja ustvari odgovorni clan B: v PHP uporabi
-- password_hash($geslo, PASSWORD_DEFAULT), nato parametriziran INSERT
-- v uporabnik (id_vloge, ime, priimek, email, geslo_hash) z id_vloge=1.
-- Nato povezi dejansko izdano in preverjeno potrdilo v tabeli certifikat.
-- Brez potrdila dostop do vmesnika osebja ni dovoljen.
