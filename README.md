# EP Fitnes

Skupinski projekt pri predmetu **Elektronsko poslovanje**: razvoj spletne prodajalne fitnes izdelkov in pripadajoče mobilne aplikacije Android.

Spletna trgovina je namenjena pregledu in iskanju artiklov po kategorijah, registraciji in prijavi strank, oddaji naročil ter upravljanju uporabnikov, artiklov in naročil. Razširjeni podatkovni model v2 predvideva tudi potrjevanje e-pošte, slike izdelkov, trajno košarico in ocenjevanje artiklov.

Projekt je v razvoju. Skupna baza MySQL je vzpostavljena.

**[Prodajalec – implementacija C2, C3 in C4](docs/prodajalec/README.md)** opisuje prijavo s certifikatom, upravljanje artiklov, naročil in strank ter urejanje profila. Na koncu so navodila za preizkus na testni bazi.

## Tehnologije

- **Spletna aplikacija:** PHP, HTML, CSS, JavaScript
- **Strežnik:** Linux, Apache, HTTPS, certifikati X.509
- **Podatkovna baza:** MySQL 8.0.16 ali novejši, InnoDB, PDO
- **Mobilna aplikacija:** Android, spletna storitev PHP/JSON
- **Razvojna orodja:** Git, GitHub, DataGrip

## Uporabniške vloge

| Vloga | Predvidene funkcionalnosti |
|---|---|
| Gost | Pregled aktivnih artiklov, kategorij, slik in ocen; registracija |
| Stranka | Potrditev e-pošte, prijava, urejanje profila, košarica, oddaja naročil, pregled lastnih nakupov, ocenjevanje artiklov |
| Prodajalec | Upravljanje kategorij, artiklov, slik in strank; pregled, potrditev, preklic in storniranje naročil |
| Administrator | Upravljanje računov prodajalcev in lastnega profila |

Gost nima uporabniškega zapisa v podatkovni bazi. Administrator in prodajalec za dostop potrebujeta veljavno osebno digitalno potrdilo X.509.

## Podatkovna baza

Skupno razvojno bazo uporabljajo vsi trije člani ekipe. Razširjeni model v2 ima **13 tabel** (prejšnja različica je imela 8).

| Tabela | Namen |
|---|---|
| `vloga` | Vloge administratorja, prodajalca in stranke |
| `uporabnik` | Računi, zgoščena gesla, potrjenost e-pošte in aktivnost |
| `posta` | Poštne številke in nazivi pošt |
| `naslov_stranke` | Naslovni podatki strank |
| `certifikat` | SHA-256 prstni odtisi certifikatov osebja |
| `potrditveni_zeton` | Zgoščene vrednosti žetonov za potrditev e-pošte in njihova veljavnost |
| `kategorija` | Hierarhične kategorije in podkategorije izdelkov |
| `artikel` | Katalog fitnes izdelkov, kategorija, opis, cena in aktivnost |
| `slika_artikla` | Binarne slike artiklov, njihov MIME-tip in oznaka glavne slike |
| `kosarica` | Trajno shranjena košarica prijavljene stranke |
| `ocena` | Ocene artiklov posameznih strank |
| `narocilo` | Naročila posameznih strank in njihov status |
| `postavka_narocila` | Artikli v naročilu, količina in cena ob nakupu |

Model je zasnovan v smeri tretje normalne oblike (3NF). `admin_guard` je izračunani stolpec z enolično omejitvijo, ki dovoljuje največ enega administratorja. Cena ob nakupu je samostojen zgodovinski podatek in se ob poznejši spremembi cene artikla ne spremeni.

### ER-diagram

```mermaid
erDiagram
    VLOGA ||--o{ UPORABNIK : doloca
    UPORABNIK ||--o| NASLOV_STRANKE : ima
    POSTA ||--o{ NASLOV_STRANKE : pripada
    UPORABNIK ||--o{ CERTIFIKAT : ima
    UPORABNIK ||--o{ POTRDITVENI_ZETON : prejme
    KATEGORIJA o|--o{ KATEGORIJA : vsebuje
    KATEGORIJA ||--o{ ARTIKEL : razvrsca
    ARTIKEL ||--o{ SLIKA_ARTIKLA : ima
    UPORABNIK ||--o{ KOSARICA : ima
    ARTIKEL ||--o{ KOSARICA : je_v
    UPORABNIK ||--o{ OCENA : poda
    ARTIKEL ||--o{ OCENA : prejme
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
        boolean email_potrjen
        boolean aktiven
        tinyint_unsigned admin_guard UK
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
    POTRDITVENI_ZETON {
        int_unsigned id_zetona PK
        int_unsigned id_uporabnika FK
        char zeton UK
        datetime potece_ob
        boolean uporabljen
    }
    KATEGORIJA {
        int_unsigned id_kategorije PK
        varchar naziv
        int_unsigned id_nadkategorije FK
    }
    ARTIKEL {
        int_unsigned id_artikla PK
        int_unsigned id_kategorije FK
        varchar naziv
        text opis
        decimal cena
        boolean aktiven
    }
    SLIKA_ARTIKLA {
        int_unsigned id_slike PK
        int_unsigned id_artikla FK
        mediumblob podatki
        varchar mime_tip
        boolean glavna
    }
    KOSARICA {
        int_unsigned id_uporabnika PK, FK
        int_unsigned id_artikla PK, FK
        int_unsigned kolicina
    }
    OCENA {
        int_unsigned id_uporabnika PK, FK
        int_unsigned id_artikla PK, FK
        tinyint_unsigned ocena
        datetime datum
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

Vsak artikel ima eno kategorijo, kategorija pa največ eno nadkategorijo. Uporabnik ima lahko več žetonov, košaričnih postavk in ocen, isti artikel pa lahko v svoji košarici oziroma ocenah zabeleži samo enkrat. Obvezno vsaj eno postavko naročila in pripadnost uporabniški vlogi zagotavlja aplikacija, ne samo tuji ključi.

### Fizična struktura tabel

Oznake: **PK** – primarni ključ, **FK** – tuji ključ, **UK** – enolični ključ, **AI** – AUTO_INCREMENT. Vsi atributi so obvezni (NOT NULL), razen izrecno označenih z NULL. Tabele uporabljajo InnoDB, kodiranje `utf8mb4` in kolacijo `utf8mb4_unicode_ci`. Prstni odtisi in zgoščeni žetoni uporabljajo ASCII in `ascii_bin`.

#### 1. `vloga`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
|---|---|---|---|
| id_vloge | TINYINT UNSIGNED | PK, CHECK | 1 = administrator, 2 = prodajalec, 3 = stranka |
| naziv | VARCHAR(30) | UK, CHECK | Naziv, ki se mora ujemati z ID vloge |

#### 2. `uporabnik`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
|---|---|---|---|
| id_uporabnika | INT UNSIGNED | PK, AI | Identifikator uporabnika |
| id_vloge | TINYINT UNSIGNED | FK → vloga.id_vloge | Uporabniška vloga |
| ime | VARCHAR(50) | | Ime |
| priimek | VARCHAR(50) | | Priimek |
| email | VARCHAR(255) | UK | Elektronski naslov |
| geslo_hash | VARCHAR(255) | | Zgoščeno geslo |
| email_potrjen | BOOLEAN | DEFAULT FALSE, CHECK 0/1 | Potrjenost e-pošte |
| aktiven | BOOLEAN | DEFAULT TRUE, CHECK 0/1 | Aktivnost računa oziroma mehki izbris |
| admin_guard | TINYINT UNSIGNED | VIRTUAL GENERATED, UK, NULL | 1 za administratorja, NULL za druge vloge |

#### 3. `posta`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
|---|---|---|---|
| postna_stevilka | VARCHAR(10) | PK | Poštna številka |
| naziv | VARCHAR(100) | | Naziv pošte |

#### 4. `naslov_stranke`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
|---|---|---|---|
| id_uporabnika | INT UNSIGNED | PK, FK → uporabnik.id_uporabnika | Največ en naslov na uporabnika |
| ulica | VARCHAR(100) | | Ulica |
| hisna_stevilka | VARCHAR(15) | | Hišna številka, npr. 15a |
| postna_stevilka | VARCHAR(10) | FK → posta.postna_stevilka | Pošta |

#### 5. `certifikat`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
|---|---|---|---|
| id_certifikata | INT UNSIGNED | PK, AI | Identifikator certifikata |
| id_uporabnika | INT UNSIGNED | FK → uporabnik.id_uporabnika | Lastnik certifikata |
| fingerprint | CHAR(64) | UK, CHECK 64 malih šestnajstiških znakov | SHA-256 prstni odtis |
| aktiven | BOOLEAN | DEFAULT TRUE, CHECK 0/1 | Stanje certifikata |

#### 6. `potrditveni_zeton`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
|---|---|---|---|
| id_zetona | INT UNSIGNED | PK, AI | Identifikator žetona |
| id_uporabnika | INT UNSIGNED | FK → uporabnik.id_uporabnika | Prejemnik žetona |
| zeton | CHAR(64) | UK, CHECK 64 malih šestnajstiških znakov | SHA-256 zgoščena vrednost žetona |
| potece_ob | DATETIME | | Datum in čas poteka |
| uporabljen | BOOLEAN | DEFAULT FALSE, CHECK 0/1 | Ali je bil žeton uporabljen |

#### 7. `kategorija`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
|---|---|---|---|
| id_kategorije | INT UNSIGNED | PK, AI | Identifikator kategorije |
| naziv | VARCHAR(100) | | Naziv kategorije |
| id_nadkategorije | INT UNSIGNED | FK → kategorija.id_kategorije, NULL | Nadkategorija; NULL pomeni korensko kategorijo |

#### 8. `artikel`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
|---|---|---|---|
| id_artikla | INT UNSIGNED | PK, AI | Identifikator artikla |
| id_kategorije | INT UNSIGNED | FK → kategorija.id_kategorije | Kategorija artikla |
| naziv | VARCHAR(150) | | Naziv artikla |
| opis | TEXT | | Opis artikla |
| cena | DECIMAL(10,2) | CHECK ≥ 0 | Trenutna cena artikla v EUR |
| aktiven | BOOLEAN | DEFAULT TRUE, CHECK 0/1 | Aktivnost oziroma mehki izbris |

#### 9. `slika_artikla`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
|---|---|---|---|
| id_slike | INT UNSIGNED | PK, AI | Identifikator slike |
| id_artikla | INT UNSIGNED | FK → artikel.id_artikla | Pripadajoči artikel |
| podatki | MEDIUMBLOB | | Binarna vsebina slike |
| mime_tip | VARCHAR(100) | | MIME-tip, npr. image/jpeg |
| glavna | BOOLEAN | DEFAULT FALSE, CHECK 0/1 | Oznaka glavne slike |

#### 10. `kosarica`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
|---|---|---|---|
| id_uporabnika | INT UNSIGNED | PK (del), FK → uporabnik.id_uporabnika | Lastnik košarice |
| id_artikla | INT UNSIGNED | PK (del), FK → artikel.id_artikla | Izbrani artikel |
| kolicina | INT UNSIGNED | DEFAULT 1, CHECK > 0 | Količina artikla |

Sestavljeni primarni ključ: `(id_uporabnika, id_artikla)`.

#### 11. `ocena`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
|---|---|---|---|
| id_uporabnika | INT UNSIGNED | PK (del), FK → uporabnik.id_uporabnika | Avtor ocene |
| id_artikla | INT UNSIGNED | PK (del), FK → artikel.id_artikla | Ocenjeni artikel |
| ocena | TINYINT UNSIGNED | CHECK 1–5 | Številčna ocena |
| datum | DATETIME | DEFAULT CURRENT_TIMESTAMP | Datum vnosa |

Sestavljeni primarni ključ: `(id_uporabnika, id_artikla)`. Povprečna ocena se izračuna iz posameznih ocen.

#### 12. `narocilo`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
|---|---|---|---|
| id_narocila | INT UNSIGNED | PK, AI | Identifikator naročila |
| id_stranke | INT UNSIGNED | FK → uporabnik.id_uporabnika | Stranka, ki je oddala naročilo |
| datum | DATETIME | DEFAULT CURRENT_TIMESTAMP | Datum in čas oddaje |
| status | ENUM('neobdelano','potrjeno','preklicano','stornirano') | DEFAULT 'neobdelano', CHECK | Stanje naročila |

#### 13. `postavka_narocila`

| Atribut | Podatkovni tip | Ključi in omejitve | Pomen |
|---|---|---|---|
| id_narocila | INT UNSIGNED | PK (del), FK → narocilo.id_narocila | Naročilo |
| id_artikla | INT UNSIGNED | PK (del), FK → artikel.id_artikla | Kupljeni artikel |
| kolicina | INT UNSIGNED | CHECK > 0 | Število kupljenih enot |
| cena_ob_nakupu | DECIMAL(10,2) | CHECK ≥ 0 | Cena enote ob nakupu v EUR |

Sestavljeni primarni ključ: `(id_narocila, id_artikla)`.

### Indeksi in referenčna integriteta

Dodatni indeksi poleg primarnih in enoličnih ključev:

| Tabela | Indeksirani stolpci |
|---|---|
| uporabnik | (id_vloge, aktiven) |
| naslov_stranke | (postna_stevilka) |
| certifikat | (id_uporabnika, aktiven) |
| potrditveni_zeton | (id_uporabnika, uporabljen) |
| kategorija | (id_nadkategorije) |
| artikel | (aktiven, naziv), (id_kategorije, aktiven) |
| slika_artikla | (id_artikla, glavna) |
| kosarica | (id_artikla) |
| ocena | (id_artikla) |
| narocilo | (id_stranke, datum), (status, datum) |
| postavka_narocila | (id_artikla) |

Vsi tuji ključi uporabljajo `ON UPDATE RESTRICT` in `ON DELETE RESTRICT`; referenciranih zapisov ni mogoče nenamerno odstraniti. Brisanje ni kaskadno; kadar je treba odstraniti košarične postavke, slike ali druge odvisne zapise, mora aplikacija operacijo izvesti izrecno.

### Poslovna pravila

Omejitve, ki jih SQL ne zagotavlja v celoti, so obveznost aplikacijske plasti:

- Uporabnike in artikle deaktiviramo z atributom `aktiven` (mehki izbris).
- Registrirana stranka potrdi svoj e-naslov. Naključni žeton je enkraten, časovno omejen; v bazi se shrani samo njegova zgoščena vrednost. Potrditev uporabnika in označitev uporabljenega žetona izvedemo v isti transakciji. Ob spremembi e-pošte je potrebna ponovna potrditev.
- Samo aktivna pooblaščena stranka sme urejati svojo košarico, oddati naročilo in podati svojo oceno. Aplikacija določi potek dostopa do funkcij, ki zahtevajo potrjeno e-pošto; dostop osebja dodatno zahteva preverjen certifikat.
- Košarica se trajno hrani v tabeli `kosarica` (ne samo v PHP-seji). Prijavljena stranka lahko količino spremeni, postavko odstrani ali košarico izprazni. Gost lahko uporablja začasno sejo, če je to potrebno.
- Kategorija ne sme postati lastna nadkategorija, niti ne sme nastati posredni cikel. PHP mora pred spremembo preveriti hierarhijo.
- Artikel ima lahko več slik, med njimi največ eno glavno. To zagotavlja aplikacija v transakciji, saj sam stolpec `glavna` tega ne omejuje. Preveri dejansko vrsto in dovoljeno velikost naložene slike.
- Ocena artikla je med 1 in 5. Sestavljeni ključ prepreči več ocen istega artikla iste stranke.
- Naročilo, pripadajoče postavke in praznjenje naročene košarice izvedemo v eni transakciji. Pred oddajo ponovno preverimo aktivnost artiklov in njihove cene. Vsako naročilo mora imeti vsaj eno postavko.
- Skupna vrednost naročila se izračuna iz količin in cen ob nakupu; shranjene cene se pri spremembi kataloga ne spreminjajo.
- PHP preverja pripadnost vlog, veljavnost certifikata, lastništvo podatkov, dovoljene prehode statusov in vhodne podatke.
- Upravljanje zalog je izpuščeno v skladu z osnovnimi zahtevami naloge.

Dovoljeni prehodi naročil:

```mermaid
stateDiagram-v2
    [*] --> Neobdelano
    Neobdelano --> Potrjeno
    Neobdelano --> Preklicano
    Potrjeno --> Stornirano
    Preklicano --> [*]
    Stornirano --> [*]
```

## Navodila za razvoj

### 1. Pridobitev projekta

```bash
git clone https://github.com/SpiritofSakura/EP_project.git
cd EP_project
git fetch origin
git branch -a
```

### 2. Povezava na skupno bazo

V DataGrip izberemo **New → Data Source → MySQL** ter uporabimo podatke, ki jih skrbnik baze posreduje po varnem kanalu.

| Nastavitev | Vrednost |
|---|---|
| Host | Javni naslov gostovane baze |
| Port | Vrata, ki jih določi ponudnik |
| Database | Dodeljeno ime baze |
| User | Lastni razvojni uporabniški račun |
| Password | Geslo razvojnega računa |
| SSL/TLS | Po zahtevah ponudnika; uporabimo šifrirano povezavo |

Preizkusimo povezavo s **Test Connection**. Za urejanje podatkov mora imeti račun ustrezne pravice, povezava pa ne sme biti označena kot Read-only. Spremembe v urejevalniku oddamo s Ctrl+Enter in jih v ročnem načinu transakcij potrdimo s Commit.

### 3. Posodobitev obstoječe skupne baze (v1 → v2)

1. Spremembo uskladimo z vsemi člani ekipe in ustavimo pisanje v bazo.
2. Pripravimo in preverimo varnostno kopijo strukture ter podatkov, migracijo pa najprej preizkusimo na ločeni kopiji baze.
3. V DataGrip izberemo pravo skupno bazo, preverimo `SELECT DATABASE();` ter potrdimo, da struktura ustreza stari shemi z 8 tabelami.
4. Odgovorni član z ustreznimi DDL-pravicami odpre [EP_Fitnes_migration_v2.sql](database/EP_Fitnes_migration_v2.sql), poveže datoteko z ustreznim podatkovnim virom in jo izvede od začetka do konca v isti seji, z ustavitvijo ob prvi napaki.
5. Osvežimo podatkovni vir v DataGrip in preverimo 13 tabel, primarne/tuje ključe in ohranitev obstoječih vrstic. Preverimo tudi `artikli_brez_kategorije = 0` iz zaključnega izpisa.

**Migracijo izvede le en član, le enkrat.** Ne izvajamo ponovno skript za prazno bazo. MySQL DDL implicitno potrjuje spremembe; če migracija delno odpove, izvajanje ustavimo, pregledamo stanje in uporabimo preverjeno varnostno kopijo ali pripravimo popravek. Ne ponavljamo celotne skripte na slepo.

Migracija ne briše tabel ali obstoječih vrstic. Obstoječim artiklom dodeli kategorijo `Nerazvrščeno` brez spreminjanja njihovih ID-jev, opisov in cen. Obstoječi uporabniki dobijo `email_potrjen = FALSE`, ker prejšnji model ni hranil potrditev e-pošte; potrditev je treba urediti po dejanskem postopku. Novi žetoni, košarice, slike in ocene se napolnijo prek aplikacije. Če je kdo že implementiral košarico v PHP-seji, se mora ta logika prilagoditi novi tabeli.

### 4. Lokalna namestitev v prazno bazo

Za novo lokalno bazo po potrebi izvedemo:

```sql
CREATE DATABASE ep_fitnes
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE ep_fitnes;
```

Nato izvedemo skripti v tem vrstnem redu:

1. [EP_Fitnes_schema.sql](database/EP_Fitnes_schema.sql) – celotna shema v2 s 13 tabelami, indeksi in omejitvami.
2. [EP_Fitnes_seed.sql](database/EP_Fitnes_seed.sql) – začetne vloge, primeri pošt, kategorije in testni artikli.

Pri prazni bazi z novo shemo migracija ni potrebna. Začetni podatki ne vsebujejo gesel, certifikatov ali aktivnih žetonov. Administratorja mora odgovorni član ustvariti posebej z varno zgoščenim geslom in ga povezati z dejanskim preverjenim certifikatom.

### 5. Konfiguracija spletne aplikacije

Primer lokalne konfiguracije (`.env` ali okoljske spremenljivke):

```dotenv
DB_HOST=YOUR_DB_HOST
DB_PORT=3306
DB_NAME=YOUR_DB_NAME
DB_USER=YOUR_DB_USER
DB_PASSWORD=YOUR_DB_PASSWORD
```

Dejanske vrednosti posreduje skrbnik po varnem kanalu. PHP jih prebere prek dogovorjenega načina nalaganja okoljskih spremenljivk in se poveže s PDO; sam obstoj datoteke `.env` ne vzpostavi povezave.

**V GitHub ne shranjujemo resničnih uporabniških gesel, žetonov, zasebnih ključev, povezovalnih nizov ali osebnih podatkov.** Če so bili povezovalni podatki v preteklosti objavljeni v repozitoriju, je treba razkrita gesla zamenjati; sama odstranitev iz trenutnega README ne odstrani starih vrednosti iz zgodovine Git.

V `.gitignore` dodamo vsaj:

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
EP_project/
├── database/
│   ├── EP_Fitnes_schema.sql
│   ├── EP_Fitnes_seed.sql
│   ├── EP_Fitnes_migration_v2.sql
│   └── EP_Fitnes_fizicni_model.png  (predvideno)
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
|---|---|
| A | Skupni spletni vmesnik, gost, stranka, košarica, ocenjevanje in oddaja naročila |
| B | Strežnik, certifikati, prijava, potrditev e-pošte, upravljanje računov in administrator |
| C | Podatkovna baza, kategorije, katalog, slike, prodajalec in spletna storitev |

Mobilni del se začne po uspešni integraciji osnovnih spletnih funkcij. Član A pripravi seznam artiklov, B zaslon podrobnosti in HTTPS-povezavo, C pa spletno storitev.

## Git potek dela

- `main` – stabilna različica projekta.
- `develop` – skupna integracijska veja.
- `stranka` – funkcionalnosti gosta in stranke.
- `admin` – prijava, varnost in administrator.
- `prodajalec` – funkcionalnosti prodajalca in katalog.

Pred začetkom dela preklopimo na svojo vejo, na primer:

```bash
git switch stranka
git pull
```

Po opravljeni nalogi:

```bash
git status
git add .
git commit -m "Implement customer product catalog"
git push
```

Končane funkcionalnosti združujemo v `develop` prek pull requestov, stabilno in preizkušeno različico pa nato v `main`. Spremembe skupne baze vedno predhodno uskladimo z ekipo, dokumentiramo s SQL-migracijo in pred izvedbo pripravimo varnostno kopijo. Neposredno brisanje podatkov ali tabel brez dogovora ni dovoljeno.

## Varnost in testiranje

Pri razvoju uporabljamo parametrizirane PDO-poizvedbe, `password_hash()` in `password_verify()`, preverjanje dostopnih pravic na strežniku ter ustrezno kodiranje izpisanih uporabniških podatkov. Za skupno razvojno bazo uporabljamo testne podatke, ne dejanskih osebnih podatkov strank.

Pred integracijo preverimo:

- registracijo, potrditev e-pošte, potek in ponovno uporabo žetona;
- dostop glede na vloge, aktivnost računa in veljavnost certifikata;
- kategorije in preprečevanje ciklov v hierarhiji;
- dodajanje slik, preverjanje tipa in izbiro glavne slike;
- ohranitev košarice med prijavami, količine in zaščito dostopa do tujih košaric;
- veljavnost ocen (1–5) in največ eno oceno stranke na artikel;
- konsistentnost naročila, postavk in košarice ob uspešni ali neuspešni transakciji;
- migracijo na testni kopiji z obstoječimi uporabniki in naročili ter ohranitev podatkov in cen.

Pred zagovorom shranimo tudi lokalno, preverjeno kopijo podatkovne baze.

---

Projekt je namenjen izvedbi seminarske naloge pri predmetu Elektronsko poslovanje.

## Organizacija repozitorija

Projekt uporablja ločeno strukturo med javnim delom (`public/`), zaledno logiko (`src/`) in konfiguracijo (`config/`). Korenski `Project URL` v brskalniku / NetBeansu kaže na `https://localhost/netbeans/EP_project/public/`.

```text
EP_project/
├── database/           # SQL skripte (shema, seed, migracija v2) in ER-diagram
├── config/             # Branje .env in PDO povezava na MySQL (zaprt dostop prek .htaccess)
├── src/                # Aplikacijska logika in predloge (niso javno dostopne)
│   ├── helpers/        # Pomožne funkcije (auth, validation, csrf, response)
│   ├── models/         # PDO poizvedbe po tabelah baze
│   └── views/          # HTML/PHP predloge: layout/, stranka/, admin/, prodajalec/
├── public/             # Edina javno dostopna mapa (spletne strani in API)
│   ├── index.php       # Domača stran / katalog (A)
│   ├── artikel.php     # Podrobnosti artikla in ocene (A)
│   ├── slika.php       # Prikaz binarnih slik iz tabele slika_artikla (C/A)
│   ├── assets/         # Skupni CSS in JS
│   ├── stranka/        # Košarica, naročila, profil stranke (A)
│   ├── auth/           # Prijava, registracija, potrditev e-pošte, prijava-osebje (B)
│   ├── admin/          # Upravljanje prodajalcev in profil admina (B)
│   ├── prodajalec/     # Kategorije, artikli, slike, stranke, naročila (C)
│   └── api/            # PHP/JSON spletna storitev za Android (C + A/B)
├── android/            # Mobilna aplikacija Android
├── .env.example        # Predloga konfiguracije baze (brez pravih gesel)
├── .gitignore          # Izključi .env, zasebne ključe in lokalne nastavitve IDE
├── .htaccess           # Blokira neposreden dostop do .env in .git datotek
└── README.md
```

### Kaj spada kam
* **`database/`** – samo SQL skripte in ER-diagram. Nobenih osebnih ali produkcijskih izvozov.
* **`config/`** – `env.php` in `db.php`. Prave nastavitve ostanejo lokalno v `.env` (nikoli v Git).
* **`src/`** – vso logiko, poizvedbe in predloge, ki jih vključujemo z `require`, da niso neposredno klicane prek URL-ja.
* **`public/`** – samo vstopne datoteke, do katerih dostopa brskalnik ali Android. Vsaka vloga ima svojo podmapo, da zmanjšamo Git konflikte (`stranka/` = A, `auth/` + `admin/` = B, `prodajalec/` = C).
* **`.gitkeep`** – prazne datoteke, ki držijo prazne mape v Git-u; lahko se pobrišejo, ko je v mapi prva prava datoteka.

### Prevzem strukture za ostala člana
Strukture **ni treba ustvarjati ročno**. Ko je struktura združena v `develop`, si jo na svoji veji (`admin` ali `prodajalec`) preprosto potegnete z:
```bash
git fetch origin
git merge origin/develop
```
