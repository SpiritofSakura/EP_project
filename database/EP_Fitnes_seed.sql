-- Zacetni podatki samo za prazno bazo po uvozu EP_Fitnes_schema.sql v2.
-- Ne izvajaj po migraciji skupne baze: podatki so ze prisotni.
-- Ne vsebuje gesel, osebnih podatkov, zetona ali izmisljenih certifikatov.
SET NAMES utf8mb4;
START TRANSACTION;
INSERT INTO vloga (id_vloge, naziv) VALUES
    (1, 'administrator'), (2, 'prodajalec'), (3, 'stranka');

INSERT INTO posta (postna_stevilka, naziv) VALUES
    ('1000', 'Ljubljana'), ('2000', 'Maribor'), ('3000', 'Celje'),
    ('3320', 'Velenje'), ('4000', 'Kranj');

INSERT INTO kategorija (id_kategorije, naziv, id_nadkategorije) VALUES
    (1, 'Nerazvrščeno', NULL),
    (2, 'Oprema za vadbo', NULL),
    (3, 'Dodatki', NULL);
INSERT INTO kategorija (id_kategorije, naziv, id_nadkategorije) VALUES
    (4, 'Uteži', 2),
    (5, 'Kardio in mobilnost', 2);

INSERT INTO artikel (id_artikla, id_kategorije, naziv, opis, cena, aktiven) VALUES
    (1, 5, 'Elastika za vadbo', 'Elastika za vaje za moč in gibljivost.', 12.50, TRUE),
    (2, 4, 'Ročka 10 kg', 'Ročka za vadbo z utežmi.', 29.99, TRUE),
    (3, 5, 'Vadbena podloga', 'Podloga za vadbo na tleh.', 24.99, FALSE),
    (4, 5, 'Kolebnica', 'Nastavljiva kolebnica za kondicijsko vadbo.', 9.90, TRUE),
    (5, 3, 'Fitnes bidon', 'Steklenica za vodo, 750 ml.', 8.49, TRUE);
COMMIT;

-- Administratorja ustvari odgovorni clan B v aplikaciji z varno zgoscevalno
-- funkcijo za geslo in dejanskim preverjenim certifikatom.
