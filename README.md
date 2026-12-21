# EP Fitnes

Skupinski projekt pri predmetu **Elektronsko poslovanje**: razvoj spletne prodajalne fitnes izdelkov in pripadajoče mobilne aplikacije Android.

Spletna trgovina omogoča pregled artiklov, registracijo in prijavo strank, oddajo naročil ter upravljanje uporabnikov, artiklov in naročil. Projekt je trenutno v razvojni fazi. Skupna razvojna baza MySQL je vzpostavljena; implementacija aplikacije in preverjanje vseh funkcionalnosti še sledita.

## Tehnologije

- **Spletna aplikacija:** PHP, HTML, CSS, JavaScript
- **Strežnik:** Linux, Apache, HTTPS, certifikati X.509
- **Podatkovna baza:** MySQL 8.0.16 ali novejši, InnoDB, PDO
- **Mobilna aplikacija:** Android, spletna storitev PHP/JSON
- **Razvojna orodja:** Git, GitHub, DataGrip

## Uporabniške vloge

| Vloga | Predvidene funkcionalnosti |
| --- | --- |
| Gost | Pregled aktivnih artiklov, registracija |
| Stranka | Prijava, urejanje profila, košarica, oddaja naročil, pregled lastnih nakupov |
| Prodajalec | Upravljanje artiklov in strank, pregled, potrditev, preklic in storniranje naročil |
| Administrator | Upravljanje računov prodajalcev in lastnega profila |

Gost nima uporabniškega zapisa v podatkovni bazi. Administrator in prodajalec za dostop potrebujeta veljavno osebno digitalno potrdilo X.509.

## Podatkovna baza

Skupna spletna baza je namenjena razvoju in testiranju vseh članov ekipe. Podatkovni model sestavlja osem tabel.

| Tabela | Namen |
| --- | --- |
| `vloga` | Določa vloge administratorja, prodajalca in stranke |
| `uporabnik` | Uporabniški računi, zgoščena gesla in stanje aktivnosti |
| `posta` | Poštne številke in nazivi pošt |
| `naslov_stranke` | Naslovni podatki strank |
| `certifikat` | SHA-256 prstni odtisi certifikatov osebja |
| `artikel` | Katalog fitnes izdelkov, opis, cena in aktivnost |
| `narocilo` | Naročila posameznih strank in njihov status |
| `postavka_narocila` | Artikli v naročilu, količina in cena ob nakupu |

Model je zasnovan z namenom doseganja tretje normalne oblike (3NF). Izračunani stolpec `admin_guard` z enolično omejitvijo zagotavlja največ enega administratorja. Cena ob nakupu je samostojen zgodovinski podatek in se ob poznejši spremembi cene artikla ne spremeni.

### ER-diagram

```mermaid
erDiagram
    VLOGA ||--o{ UPORABNIK : doloca
    UPORABNIK ||--o| NASLOV_STRANKE : ima
    POSTA ||--o{ NASLOV_STRANKE : pripada
    UPORABNIK ||--o{ CERTIFIKAT : ima
    UPORABNIK ||--o{ NAROCILO : odda
    NAROCILO ||--|{ POSTAVKA_NAROCILA : vsebuje
    ARTIKEL ||--o{ POSTAVKA_NAROCILA : predstavlja
    VLOGA {
        tinyint_unsigned id_vloge PK
        varchar naziv UK
    }
    UPORABNIK {
        int_unsigned id_uporabnika PK
        tinyint_unsigned id_vloge FK
        varchar ime
        varchar priimek
        varchar email UK
        varchar geslo_hash
        boolean aktiven
        tinyint admin_guard UK
    }
    POSTA {
        varchar postna_stevilka PK
        varchar naziv
    }
    NASLOV_STRANKE {
        int_unsigned id_uporabnika PK, FK
        varchar ulica
        varchar hisna_stevilka
        varchar postna_stevilka FK
    }
    CERTIFIKAT {
        int_unsigned id_certifikata PK
        int_unsigned id_uporabnika FK
        char fingerprint UK
        boolean aktiven
    }
    ARTIKEL {
        int_unsigned id_artikla PK
        varchar naziv
        text opis
        decimal cena
        boolean aktiven
    }
    NAROCILO {
        int_unsigned id_narocila PK
        int_unsigned id_stranke FK
        datetime datum
        enum status
    }
    POSTAVKA_NAROCILA {
        int_unsigned id_narocila PK, FK
        int_unsigned id_artikla PK, FK
        int_unsigned kolicina
        decimal cena_ob_nakupu
    }
```

Diagram predstavlja načrtovani poslovni model. Obvezne postavke naročila in omejitev, da naroča samo stranka, mora zagotoviti aplikacija; tuji ključi sami tega ne zagotavljajo.

### Fizična struktura tabel

Oznake: **PK** – primarni ključ, **FK** – tuji ključ, **UNIQUE** – enolična vrednost. Vse tabele uporabljajo InnoDB in privzeto kodiranje `utf8mb4` (kolacija `utf8mb4_unicode_ci`). Prstni odtis certifikata ima posebej določeno ASCII-kodiranje.

#### 1. `vloga`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
| --- | --- | --- | --- |
| `id_vloge` | `TINYINT UNSIGNED` | PK, NOT NULL | 1 = administrator, 2 = prodajalec, 3 = stranka |
| `naziv` | `VARCHAR(30)` | UNIQUE, NOT NULL | Naziv vloge; CHECK predpisuje ujemanje z ID-jem |

#### 2. `uporabnik`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
| --- | --- | --- | --- |
| `id_uporabnika` | `INT UNSIGNED` | PK, AUTO_INCREMENT, NOT NULL | Identifikator uporabnika |
| `id_vloge` | `TINYINT UNSIGNED` | FK → vloga.id_vloge, NOT NULL | Uporabniška vloga |
| `ime` | `VARCHAR(50)` | NOT NULL | Ime |
| `priimek` | `VARCHAR(50)` | NOT NULL | Priimek |
| `email` | `VARCHAR(255)` | UNIQUE, NOT NULL | Elektronski naslov za prijavo |
| `geslo_hash` | `VARCHAR(255)` | NOT NULL | Zgoščeno geslo |
| `aktiven` | `BOOLEAN` | NOT NULL, DEFAULT TRUE, CHECK (0 ali 1) | Mehki izbris |
| `admin_guard` | `TINYINT` | VIRTUAL GENERATED, UNIQUE, NULL | 1 za administratorja, NULL za druge vloge |

#### 3. `posta`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
| --- | --- | --- | --- |
| `postna_stevilka` | `VARCHAR(10)` | PK, NOT NULL | Poštna številka |
| `naziv` | `VARCHAR(100)` | NOT NULL | Naziv pošte |

#### 4. `naslov_stranke`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
| --- | --- | --- | --- |
| `id_uporabnika` | `INT UNSIGNED` | PK, FK → uporabnik.id_uporabnika, NOT NULL | Največ en naslov na uporabnika |
| `ulica` | `VARCHAR(100)` | NOT NULL | Ulica |
| `hisna_stevilka` | `VARCHAR(15)` | NOT NULL | Hišna številka, npr. 15a |
| `postna_stevilka` | `VARCHAR(10)` | FK → posta.postna_stevilka, NOT NULL | Pošta |

#### 5. `certifikat`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
| --- | --- | --- | --- |
| `id_certifikata` | `INT UNSIGNED` | PK, AUTO_INCREMENT, NOT NULL | Identifikator certifikata |
| `id_uporabnika` | `INT UNSIGNED` | FK → uporabnik.id_uporabnika, NOT NULL | Lastnik certifikata |
| `fingerprint` | `CHAR(64)` | UNIQUE, NOT NULL, CHECK (64 malih šestnajstiških znakov) | SHA-256, ASCII, ascii_bin |
| `aktiven` | `BOOLEAN` | NOT NULL, DEFAULT TRUE, CHECK (0 ali 1) | Stanje certifikata |

#### 6. `artikel`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
| --- | --- | --- | --- |
| `id_artikla` | `INT UNSIGNED` | PK, AUTO_INCREMENT, NOT NULL | Identifikator artikla |
| `naziv` | `VARCHAR(150)` | NOT NULL | Naziv artikla |
| `opis` | `TEXT` | NOT NULL | Opis artikla |
| `cena` | `DECIMAL(10,2)` | NOT NULL, CHECK (cena >= 0) | Trenutna cena artikla v EUR |
| `aktiven` | `BOOLEAN` | NOT NULL, DEFAULT TRUE, CHECK (0 ali 1) | Mehki izbris |

#### 7. `narocilo`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
| --- | --- | --- | --- |
| `id_narocila` | `INT UNSIGNED` | PK, AUTO_INCREMENT, NOT NULL | Identifikator naročila |
| `id_stranke` | `INT UNSIGNED` | FK → uporabnik.id_uporabnika, NOT NULL | Stranka, ki je oddala naročilo |
| `datum` | `DATETIME` | NOT NULL, DEFAULT CURRENT_TIMESTAMP | Datum in čas oddaje |
| `status` | `ENUM('neobdelano','potrjeno','preklicano','stornirano')` | NOT NULL, DEFAULT neobdelano, CHECK dovoljenih vrednosti | Stanje naročila |

#### 8. `postavka_narocila`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
| --- | --- | --- | --- |
| `id_narocila` | `INT UNSIGNED` | PK (del), FK → narocilo.id_narocila, NOT NULL | Naročilo |
| `id_artikla` | `INT UNSIGNED` | PK (del), FK → artikel.id_artikla, NOT NULL | Kupljeni artikel |
| `kolicina` | `INT UNSIGNED` | NOT NULL, CHECK (kolicina > 0) | Število kupljenih enot |
| `cena_ob_nakupu` | `DECIMAL(10,2)` | NOT NULL, CHECK (cena_ob_nakupu >= 0) | Cena enote ob oddaji naročila v EUR |

Sestavljeni primarni ključ: `(id_narocila, id_artikla)`.

### Indeksi in referenčna integriteta

Poleg primarnih in enoličnih ključev so pripravljeni naslednji dodatni indeksi:

| Tabela | Indeksirani stolpci |
| --- | --- |
| `uporabnik` | `(id_vloge, aktiven)` |
| `naslov_stranke` | `(postna_stevilka)` |
| `certifikat` | `(id_uporabnika, aktiven)` |
| `artikel` | `(aktiven, naziv)` |
| `narocilo` | `(id_stranke, datum)`, `(status, datum)` |
| `postavka_narocila` | `(id_artikla)` |

Vsi tuji ključi uporabljajo `ON UPDATE RESTRICT` in `ON DELETE RESTRICT`, kar preprečuje spremembe oziroma brisanje referenciranih ključev, dokler obstajajo odvisni zapisi. Struktura je povzeta iz pripravljene SQL-sheme; morebitne spremembe v gostovani bazi je treba uskladiti z dokumentacijo.

### Poslovna pravila

- Uporabnike in artikle deaktiviramo z atributom `aktiven` (mehki izbris).
- Košarica se v osnovni različici hrani v PHP-seji.
- Naročilo in pripadajoče postavke se shranijo v eni transakciji šele ob potrditvi nakupa.
- Skupna vrednost naročila se izračuna iz količin in cen ob nakupu.
- PHP mora preverjati pripadnost vlog, veljavnost certifikata, lastništvo naročila, dovoljene prehode statusov in pravilnost vhodnih podatkov.
- Upravljanje zalog je izpuščeno v skladu z osnovnimi zahtevami naloge.

Dovoljeni prehodi naročil:

```mermaid
flowchart TD
    A[Neobdelano] --> B[Potrjeno]
    A --> C[Preklicano]
    B --> D[Stornirano]
```

## Navodila za razvoj

### 1. Pridobitev projekta

Kloniraj skupni repozitorij prek njegovega URL-ja na GitHubu:

```bash
git clone <URL_REPOZITORIJA>
cd <IME_REPOZITORIJA>
git fetch origin
git branch -a
```

### 2. Povezava na skupno bazo

V DataGrip izberi **New → Data Source → MySQL** in uporabi podatke, ki jih varno posreduje skrbnik baze:

| Nastavitev | Vrednost |
| --- | --- |
| Host | Javni naslov gostovane baze |
| Port | Vrata, ki jih določi ponudnik |
| Database | Dodeljeno ime baze |
| User | Lastni razvojni uporabniški račun |
| Password | Geslo razvojnega računa |
| SSL/TLS | Po zahtevah ponudnika; uporabi šifrirano povezavo |

Preizkusi povezavo s **Test Connection**. Za urejanje podatkov mora imeti uporabniški račun ustrezne pravice in v DataGrip ne sme biti označen **Read-only**. Spremembe v urejevalniku oddaj s `Ctrl+Enter` in jih v ročnem načinu transakcij še potrdi s Commit.

### 3. Lokalna namestitev baze

V obstoječi skupni bazi skript ne izvajajte ponovno. Za lastno prazno lokalno bazo lahko najprej izvedete:

```sql
CREATE DATABASE ep_fitnes
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE ep_fitnes;
```

Nato v izbrani bazi izvedite skripti v tem vrstnem redu:

1. `EP_Fitnes_schema.sql` – tabele, indeksi, primarni in tuji ključi ter omejitve.
2. `EP_Fitnes_seed.sql` – začetne vloge, primeri pošt in testni artikli.

Skripti sta namenjeni prazni bazi. Začetni podatki ne vsebujejo uporabniških gesel ali certifikatov. Skrbnik aplikacije mora ustvariti administratorja posebej z varno zgoščenim geslom in ga povezati z dejanskim certifikatom.

### 4. Konfiguracija spletne aplikacije

Predlagani podatki za lokalno konfiguracijo (`.env` ali ustrezne okoljske spremenljivke):

```dotenv
DB_HOST=ep-fitnes-j2k3sk.db.enzonic.com
DB_PORT=3306
DB_NAME=main
DB_USER=u_orm7bg34gi
DB_PASSWORD=FNhczaj288KieVT3GAtNyIFDd0pcKXml
```

Vrednosti so primeri in jih je treba zamenjati z dodeljenimi podatki. PHP mora konfiguracijo prebrati prek dogovorjenega načina nalaganja okoljskih spremenljivk in se povezati s PDO; sam obstoj datoteke `.env` ne vzpostavi povezave.

**V GitHub ne shranjujemo gesel, zasebnih ključev, pravih povezovalnih nizov ali osebnih podatkov.** V `.gitignore` dodamo vsaj:

```gitignore
.env
.env.*
!.env.example
*.key
*.p12
*.pfx
```

## Organizacija repozitorija

Predlagana struktura, ki se dopolnjuje med razvojem:

```text
EP_Project/
├── database/
│   ├── EP_Fitnes_schema.sql
│   ├── EP_Fitnes_seed.sql
│   └── EP_Fitnes_fizicni_model.png
├── config/
├── public/
├── src/
├── android/
├── .env.example
├── .gitignore
└── README.md
```

## Delitev dela

| Član | Področje dela |
| --- | --- |
| A | Skupni spletni vmesnik, gost, stranka, košarica in oddaja naročila |
| B | Strežnik, certifikati, prijava, upravljanje računov in administrator |
| C | Podatkovna baza, katalog, prodajalec in spletna storitev |

Mobilni del se začne po uspešni integraciji osnovnih spletnih funkcij. Član A pripravi seznam artiklov, B zaslon podrobnosti in HTTPS-povezavo, C pa spletno storitev.

## Git potek dela

- `main` – stabilna različica projekta.
- `develop` – skupna integracijska veja.
- `stranka` – funkcionalnosti gosta in stranke.
- `admin` – prijava, varnost in administrator.
- `prodajalec` – funkcionalnosti prodajalca in katalog.

Pred začetkom dela preklopi na svojo vejo. Primer:

```bash
git switch stranka
git pull
```

Po opravljeni nalogi:

```bash
git status
git add <spremenjene-datoteke>
git commit -m "Implement customer product catalog"
git push
```

Končane funkcionalnosti združujemo v `develop` prek pull requestov. Stabilno in preizkušeno različico nato združimo v `main`.

Spremembe strukture skupne baze vedno predhodno uskladimo z ekipo, dokumentiramo v SQL migraciji in pred izvedbo pripravimo varnostno kopijo. Neposredno brisanje podatkov ali tabel brez dogovora ni dovoljeno.

## Stanje projekta

- [x] Zasnova fizičnega podatkovnega modela
- [x] Priprava SQL-sheme in začetnih podatkov
- [x] Vzpostavitev skupne razvojne baze
- [ ] Potrditev uvoza vseh tabel, podatkov in omejitev na gostovani bazi
- [ ] Konfiguracija spletnega strežnika, HTTPS in certifikatov
- [ ] Implementacija prijave ter uporabniških funkcionalnosti
- [ ] Implementacija kataloga, košarice in obdelave naročil
- [ ] Integracijski in varnostni preizkusi spletne prodajalne
- [ ] Spletna storitev in Android aplikacija
- [ ] Končno testiranje in priprava zagovora

### Varnost in testiranje

Pri razvoju uporabljamo parametrizirane PDO-poizvedbe, `password_hash()` in `password_verify()`, preverjanje dostopnih pravic na strežniku ter ustrezno kodiranje izpisanih uporabniških podatkov. Za skupno razvojno bazo uporabljamo testne podatke, ne dejanskih osebnih podatkov strank. Pred zagovorom shranimo tudi lokalno, preverjeno kopijo podatkovne baze.

---

Projekt je namenjen izvedbi seminarske naloge pri predmetu Elektronsko poslovanje.
