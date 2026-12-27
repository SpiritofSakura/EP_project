# EP Fitnes

Skupinski projekt pri predmetu **Elektronsko poslovanje**: razvoj spletne prodajalne fitnes izdelkov in pripadajoče mobilne aplikacije Android.

Spletna trgovina je namenjena pregledu in iskanju artiklov po kategorijah, registraciji in prijavi strank, oddaji naročil ter upravljanju uporabnikov, artiklov in naročil. Razširjeni podatkovni model v2 predvideva tudi potrjevanje e-pošte, slike izdelkov, trajno košarico in ocenjevanje artiklov.

Projekt je v razvojni fazi. Skupna MySQL baza je vzpostavljena, za razširjeni model v2 pa je pripravljena migracija, če še ni bila izvedena. Delitev dela temelji na predhodno dogovorjeni razporeditvi treh članov.

## Obseg prve faze

V prvi fazi izdelamo **vse osnovne storitve, ki prinesejo 50 % ocene** glede na navodila seminarske naloge. To vključuje štiri spletne vloge, varnost in certifikate, podatkovno bazo ter osnovno Android aplikacijo z dvema zaslonoma in spletno storitvijo. Android aplikacijo izdelamo po integraciji osnovnega spletnega dela, vendar še pred zaključkom prve faze.

CAPTCHA, potrjevanje e-pošte, slike, napredno iskanje, ocenjevanje ter dodatne mobilne funkcije odložimo do druge faze. Razširjene tabele že obstajajo v pripravljeni shemi v2, zato jih ni treba odstranjevati. Njihova prisotnost ne pomeni, da so funkcije že implementirane. V prvi fazi ne uvajamo obveznega pogoja potrjene e-pošte; za artikle uporabimo obstoječo kategorijo.

Podrobna razdelitev nalog po članih, merila za dokončanje in vrstni red dela so v poglavju [Delitev dela](#delitev-dela).

## Tehnologije

- **Spletna aplikacija:** PHP, HTML, CSS, JavaScript
- **Strežnik:** Linux, Apache, HTTPS, certifikati X.509
- **Podatkovna baza:** MySQL 8.0.16 ali novejši, InnoDB, PDO
- **Mobilna aplikacija:** Android, spletna storitev PHP/JSON
- **Razvojna orodja:** Git, GitHub, DataGrip

## Uporabniške vloge

| Vloga | Osnovne funkcionalnosti (prva faza) |
|---|---|
| Gost | Pregled aktivnih artiklov in registracija prek HTTPS |
| Stranka | Prijava in odjava, lastni profil in geslo, pregled artiklov, košarica, povzetek in oddaja naročila, zgodovina svojih nakupov |
| Prodajalec | Prijava in odjava z X.509, lastni profil in geslo, upravljanje artiklov in računov strank, pregled, potrditev, preklic in storniranje naročil |
| Administrator | Prijava in odjava z X.509, lastni profil in geslo, ustvarjanje, urejanje, aktiviranje in deaktiviranje računov prodajalcev |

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
- V drugi fazi, če izberemo razširitev V2 potrditev e-pošte, registrirana stranka potrdi svoj e-naslov. Naključni žeton je enkraten, časovno omejen; v bazi se shrani samo njegova zgoščena vrednost. Potrditev uporabnika in označitev uporabljenega žetona izvedemo v isti transakciji. Ob spremembi e-pošte je potrebna ponovna potrditev.
- Samo aktivna pooblaščena stranka sme urejati svojo košarico in oddati naročilo; v drugi fazi enako velja za ocenjevanje. Potrjena e-pošta v prvi fazi ni pogoj za prijavo ali nakup. Dostop osebja dodatno zahteva preverjen certifikat.
- Košarica se trajno hrani v tabeli `kosarica` (ne samo v PHP-seji). Prijavljena stranka lahko količino spremeni, postavko odstrani ali košarico izprazni. Gost lahko uporablja začasno sejo, če je to potrebno.
- Če pozneje dodamo upravljanje hierarhije kategorij, kategorija ne sme postati lastna nadkategorija, niti ne sme nastati posredni cikel. PHP mora pred spremembo preveriti hierarhijo.
- V drugi fazi, če izberemo razširitev za slike, ima artikel lahko več slik, med njimi največ eno glavno. To zagotavlja aplikacija v transakciji, saj sam stolpec `glavna` tega ne omejuje. Preveri dejansko vrsto in dovoljeno velikost naložene slike.
- V drugi fazi, če izberemo razširitev za ocenjevanje, je ocena artikla med 1 in 5. Sestavljeni ključ prepreči več ocen istega artikla iste stranke.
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

Migracija ne briše tabel ali obstoječih vrstic. Obstoječim artiklom dodeli kategorijo `Nerazvrščeno` brez spreminjanja njihovih ID-jev, opisov in cen. Obstoječi uporabniki dobijo `email_potrjen = FALSE`, ker prejšnji model ni hranil potrditev e-pošte; v prvi fazi to ni pogoj za prijavo. Če v drugi fazi izberemo potrditveno e-pošto, potrditev uredimo po dejanskem postopku. Novi žetoni, košarice, slike in ocene se napolnijo prek aplikacije. Če je kdo že implementiral košarico v PHP-seji, se mora ta logika prilagoditi novi tabeli.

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

Razporeditev za prvih 50 % ocene (osnovne storitve).

### Odgovornosti članov

| Član | Ime | Veja | Glavno področje | Prispevek k Android aplikaciji |
|---|---|---|---|---|
| A | **Gašper** | `stranka` | Skupni vizualni okvir, anonimni odjemalec, stranka, košarica in oddaja naročila | Zaslon s seznamom artiklov |
| B | **Matija** | `admin` | Strežnik, HTTPS, certifikati, skupna uporabniška logika in administrator | Skupna HTTPS-komunikacija in povezava z API-jem |
| C | **Tjaš** | `prodajalec` | Podatkovna baza, katalog, prodajalec, obdelava naročil in spletna storitev | Zaslon s podrobnostmi artikla in spletna storitev |

Vsak član je odgovoren za delovanje svojega področja, vključno s spletnim vmesnikom, pripadajočo strežniško logiko in testiranjem. Gašper pripravi začetno vizualno predlogo; Matija in Tjaš jo uporabita za svoje vmesnike. Gašper ne izdeluje celotnega uporabniškega vmesnika namesto drugih članov.

Podatkovni model in SQL-skripte je pripravil Tjaš; izdelava baze se upošteva pri njegovem prispevku. Še vedno je treba preveriti stanje skupne baze, uskladiti različico sheme z aplikacijo in opraviti integracijske teste. Razporeditev je dogovor o odgovornostih, ne potrditev, da so navedene funkcionalnosti že izdelane.

### A – Gašper: anonimni odjemalec in stranka

**Cilj:** omogočiti celoten nakupovalni proces od obiska spletne trgovine do oddaje naročila in pregleda zgodovine svojih nakupov.

**A1. Skupni vizualni okvir**

- [ ] Pripravi osnovno strukturo spletnih strani (glava, navigacija, glavna vsebina in noga).
- [ ] Pripravi skupni CSS in osnovne komponente, kot so obrazci, gumbi, tabele ter prikaz napak.
- [ ] Pripravi domačo stran trgovine in referenčno stran s katalogom, da imata Matija in Tjaš usklajen izgled svojih strani.
- [ ] V sodelovanju z Matijo in Tjašem dogovori imena skupnih datotek, povezave in strukturo projekta.
- [ ] Navigacijo prilagodi vlogi prijavljenega uporabnika; skrita povezava sama po sebi ni zaščita dostopa – Matijeva strežniška logika mora preveriti dovoljenja.

**A2. Anonimni odjemalec**

- [ ] Prikaže seznam aktivnih artiklov z nazivom, opisom in ceno. Neaktivnih artiklov ne prikaže.
- [ ] Omogoči ogled podrobnosti posameznega aktivnega artikla.
- [ ] Izdelava obrazca za registracijo stranke: ime, priimek, e-pošta, geslo, ulica, hišna številka in izbira pošte/poštne številke.
- [ ] Poveže registracijo s skupnimi funkcijami uporabniških računov, ki jih izdela Matija, in prikaže napake validacije.
- [ ] Registracijski obrazec in pošiljanje podatkov potekata prek HTTPS; običajen anonimen ogled kataloga je dostopen prek javnega in zavarovanega kanala v skladu z navodili.

**A3. Prijava, odjava in profil stranke**

- [ ] Pripravi prijavni obrazec in ga poveže z Matijevim skupnim sistemom prijave.
- [ ] Omogoči odjavo in ustrezen preusmeritveni tok.
- [ ] Izdelava uporabniškega profila za pregled in spremembo imena, priimka, e-pošte in naslova.
- [ ] Omogoči varno spremembo gesla prek Matijeve skupne funkcije; gesla nikoli ne prikazuje ali shranjuje neposredno.
- [ ] Vse strani stranke delujejo prek HTTPS in so dostopne le aktivni stranki z ustreznimi dovoljenji.

**A4. Košarica in nakup**

- [ ] Omogoči dodajanje aktivnih artiklov v košarico prijavljene stranke.
- [ ] Prikaže vsebino košarice, količine, cene posameznih enot, vmesne zneske in končno vrednost.
- [ ] Omogoči spreminjanje pozitivnih celoštevilskih količin, odstranitev artikla in praznjenje košarice.
- [ ] Košarico poveže s tabelo `kosarica` in zagotovi, da uporabnik dostopa samo do svoje košarice.
- [ ] Pred zaključkom nakupa prikaže povzetek izdelkov in predračun; za osnovno fazo ni potrebna integracija plačilnih sistemov.
- [ ] Ob potrditvi preveri, da košarica ni prazna in da so artikli še aktivni; cene pridobi iz baze, ne iz vrednosti, ki jih pošlje odjemalec.
- [ ] V eni transakciji ustvari naročilo s statusom `neobdelano`, pripadajoče postavke s ceno ob nakupu in odstrani naročene postavke iz košarice.
- [ ] Ob napaki zagotovi, da se ne ustvari delno naročilo in ne izgubi vsebina košarice.
- [ ] S Tjašem preveri, da se uspešno oddano naročilo pojavi med prodajalčevimi neobdelanimi naročili.

**A5. Pregled preteklih nakupov**

- [ ] Prikaže seznam lastnih naročil, njihov datum, skupno vrednost in status.
- [ ] Prikaže podrobnosti naročila, artikle, količine in shranjene cene ob nakupu.
- [ ] Podpira vsa štiri stanja iz navodil: neobdelano, potrjeno, preklicano in stornirano.
- [ ] Preveri, da stranka ne more dostopati do naročil druge stranke.

**A6. Android (po integraciji spletnega dela)**

- [ ] Izdelava prvega zaslona s seznamom aktivnih artiklov.
- [ ] Uporabi Matijev skupni HTTP/HTTPS-odjemalec in Tjašev API.
- [ ] Omogoči izbiro artikla in posreduje njegov ID Tjaševemu zaslonu s podrobnostmi.
- [ ] Prikaže stanje nalaganja ter razumljivo sporočilo ob napaki ali praznem seznamu.

**Zaključek dela A:** gost se lahko registrira, aktivna stranka se prijavi, uredi profil, nakupuje, odda naročilo in pregleda svojo zgodovino; Android seznam se napolni iz dejanskega API-ja.

### B – Matija: administrator, infrastruktura in skupna uporabniška logika

**Cilj:** pripraviti zavarovano in ponovno uporabljivo osnovo aplikacije, preko katere vsi člani preverjajo uporabnike in upravljajo račune.

**B1. Razvojno okolje, Apache in povezava z bazo**

- [ ] Vzpostavi skupno razvojno oziroma demonstracijsko okolje Linux, Apache in PHP.
- [ ] Pripravi eno skupno konfiguracijo PDO za dostop do MySQL, ki jo uporabljajo vsi člani.
- [ ] Pripravi dokumentirane nastavitve za lokalni zagon in vzorčno datoteko `.env.example` brez dejanskih gesel.
- [ ] Zagotovi, da konfiguracija, ključi in poverilnice niso javno dostopni ali vključeni v Git.
- [ ] Usmeri spletne poti na dogovorjeni javni direktorij aplikacije.

**B2. HTTPS in certifikatna agencija**

- [ ] Vzpostavi lastno certifikatno agencijo (CA) za projekt.
- [ ] Z lastno CA izdela strežniško digitalno potrdilo in ga namesti v Apache.
- [ ] Z isto CA ročno izdela osebne certifikate za administratorja in testne prodajalce, z ustreznimi identitetnimi atributi.
- [ ] Zagotovi preverjanje odjemalskega certifikata na zaščitenih poteh za osebje in povezavo preverjene identitete s konkretnim uporabnikom v bazi (`certifikat`).
- [ ] Dostop osebja dovoli samo z veljavnim, aktivnim in ustrezno povezanim certifikatom ter aktivnim uporabniškim računom ustrezne vloge.
- [ ] Zagotovi HTTPS za vse funkcije stranke in registracijo; anonimen katalog lahko deluje tudi prek javnega kanala, kot zahteva naloga.
- [ ] Pripravi dokumentacijo konfiguracije in varen postopek namestitve zaupanja lastni CA za preizkušanje. Ne izključujemo preverjanja certifikatov.

**B3. Skupni sistem prijave, sej in uporabniških računov**

- [ ] Implementira skupno prijavno in odjavno logiko v PHP za stranko, administratorja in prodajalca, pri osebju z zahtevanim preverjanjem certifikata.
- [ ] Zagotovi varno zgoščevanje gesel z `password_hash()` in preverjanje z `password_verify()`.
- [ ] Upravlja seje, preverja aktivnost računa in ob vsaki zaščiteni zahtevi preverja ustrezno vlogo.
- [ ] Pripravi skupne funkcije, ki jih A in C uporabljata za ustvarjanje, pregled in posodabljanje uporabnikov, urejanje lastnega profila, spremembo gesla ter aktiviranje/deaktiviranje računov.
- [ ] Skupna uporabniška logika preverja obvezna polja, obliko e-pošte, njeno enoličnost in podatke o naslovu; skrbno loči registracijo stranke od privilegiranih operacij osebja.
- [ ] Podatke o strankinem uporabniku in naslovu shrani konsistentno v eni transakciji pri operacijah, ki spreminjajo oboje.
- [ ] Zagotovi, da registracija v prvi fazi ne zahteva potrditvenega e-maila, ker je to razširjena storitev; registrirani račun ima lahko `email_potrjen = FALSE` in je ob veljavnih poverilnicah in aktivnem statusu uporaben.
- [ ] Ob zavrnjenem dostopu vrne ustrezen rezultat, ne razkriva zaupnih informacij in zaščito preverja na strežniku.

**B4. Administrator**

- [ ] Ročno ustvari enega administratorja z varno zgoščenim geslom in dejanskim pripadajočim certifikatom. Drugi administrator ni dovoljen.
- [ ] Pripravi vmesnik administratorja za prijavo, odjavo in urejanje lastnih atributov ter gesla.
- [ ] Prikaže seznam prodajalcev in omogoči pregled posameznega računa.
- [ ] Omogoči ustvarjanje prodajalca, spreminjanje njegovih atributov ter aktiviranje in deaktiviranje.
- [ ] Zagotovi, da administrator pri tem ne spreminja drugih uporabniških vlog in da so osebni certifikati prodajalcev pravilno povezani.
- [ ] Preveri, da se deaktiviran prodajalec ne more prijaviti ali nadaljevati zaščitenih operacij z obstoječo sejo.

**B5. Android (po integraciji spletnega dela)**

- [ ] Pripravi skupni odjemalec za komunikacijo z API-jem in dogovor o osnovnem URL-ju.
- [ ] Nastavi ustrezno zaupanje lastni CA v razvojnem Android okolju in preverjanje identitete strežnika, brez izključitve preverjanja certifikata.
- [ ] Pripravi skupno obdelavo omrežnih napak in HTTP-odzivov ter rešitev posreduje Gašperju in Tjašu.
- [ ] Preveri delovanje povezave z dejansko spletno storitvijo na testni napravi ali emulatorju.

**Zaključek dela B:** vse spletne vloge uporabljajo skupni sistem identitete, osebje se pravilno overi s certifikatom, stranka deluje prek HTTPS, administrator upravlja prodajalce, mobilni odjemalec pa se lahko varno poveže s spletno storitvijo.

### C – Tjaš: prodajalec, podatkovna baza in poslovna logika

**Cilj:** omogočiti upravljanje prodaje, od vzdrževanja kataloga do obdelave naročil in upravljanja strank, ter omogočiti mobilni aplikaciji prikaz kataloga.

**C1. Podatkovna baza in integracija**

- [x] Izdelava podatkovnega modela fitnes trgovine in vzpostavitev skupne MySQL baze.
- [x] Priprava SQL-sheme, začetnih podatkov in migracije razširjenega modela.
- [ ] Preveri dejansko strukturo skupne baze in po potrebi koordinira enkratno izvedbo migracije po postopku v dokumentaciji.
- [ ] Članoma razloži tabele, relacije, ključe, obvezne atribute, osnovne indekse in razlog za 3NF.
- [ ] Uskladi dostop do testnih podatkov, pripravo varnostne kopije ter spremembe strukture.
- [ ] Preveri, da aktivni artikli pripadajo kategoriji in da so količine, cene, ključi ter povezave dosledni.

**C2. Katalog – upravljanje artiklov**

Katalog pomeni podatkovni in poslovni del artiklov, ne kupčevega vizualnega vmesnika, ki ga izdeluje Gašper.

- [ ] Izdelava prodajalčevega pregleda aktivnih in neaktivnih artiklov ter podrobnosti artikla.
- [ ] Izdelava obrazca za dodajanje artikla (naziv, opis, cena in kategorija, ki jo zahteva shema).
- [ ] Izdelava obrazca za urejanje atributov obstoječega artikla.
- [ ] Omogoči aktiviranje in deaktiviranje artiklov z atributom `aktiven` brez fizičnega brisanja.
- [ ] Preveri pravilnost podatkov, zlasti ceno in obvezne atribute.
- [ ] Za osnovno fazo uporabi že obstoječo oziroma privzeto kategorijo `Nerazvrščeno`; upravljanje celotne hierarhije kategorij, slike, ocene in zaloge niso del te naloge.
- [ ] Pripravi skupne poizvedbe/funkcije za seznam aktivnih artiklov in podrobnosti aktivnega artikla, ki jih lahko uporabi tudi Gašper.

**C3. Obdelava naročil**

- [ ] Izdelava seznama še neobdelanih naročil; naročilo se prikaže šele po strankini potrditvi nakupa.
- [ ] Prikaže podrobnosti naročila: stranko, datum, artikle, količine, cene ob nakupu in skupno vrednost.
- [ ] Omogoči potrditev ali preklic oddanega, neobdelanega naročila.
- [ ] Prikaže zgodovino potrjenih naročil in omogoči storniranje izključno že potrjenega naročila.
- [ ] Na strežniku preveri trenutni status in prepreči nedovoljene prehode; pri hkratnih spremembah preveri uspeh pogojne posodobitve.
- [ ] Sodeluje z Gašperjem pri preverjanju celotnega toka: košarica → oddano naročilo → prodajalčeva obdelava → osvežen status pri stranki.
- [ ] Ohrani zgodovinske postavke in cene naročil tudi po deaktivaciji ali spremembi cene artikla.

**C4. Upravljanje strank in vmesnik prodajalca**

- [ ] Pripravi strani prodajalca za prijavo, odjavo in urejanje lastnega profila z uporabo Matijeve skupne uporabniške logike.
- [ ] Prikaže seznam računov tipa stranka in podrobnosti stranke.
- [ ] Omogoči ustvarjanje, urejanje, aktiviranje in deaktiviranje računov strank z uporabo Matijevih skupnih funkcij.
- [ ] Omogoči urejanje naslovnih podatkov stranke; pravilnost podatkov in zapis v povezane tabele preveri skupna uporabniška logika.
- [ ] Preveri, da prodajalec upravlja samo dovoljene račune strank, ne računov administratorja ali drugih prodajalcev.
- [ ] Vmesnik za prodajalca uporablja HTTPS, preverjen X.509 certifikat ter ustrezno vlogo in aktivnost računa.

**C5. Spletna storitev (PHP/JSON API)**

Android aplikacija se ne poveže neposredno z MySQL, temveč pošlje zahtevo PHP spletni storitvi, ta uporabi PDO in vrne podatke v obliki JSON.

```mermaid
flowchart TD
    A["Android aplikacija"] <-->|"HTTPS / JSON"| B["PHP spletna storitev"]
    B <-->|"PDO / SQL"| C["MySQL"]
```

Predvideni minimalni končni točki za prvo fazo:

| Metoda | Pot | Namen |
|---|---|---|
| GET | `/api/artikli.php` | Seznam vseh aktivnih artiklov |
| GET | `/api/artikel.php?id=1` | Podrobnosti izbranega aktivnega artikla |

- [ ] Pripravi obe končni točki ter uporabi skupne poizvedbe iz kataloga.
- [ ] Dogovori se z Gašperjem in Matijo o obliki JSON, imenih atributov in osnovnem URL-ju.
- [ ] Seznam vrne vsaj ID, naziv in ceno artikla; podrobnosti vrnejo tudi opis in druge potrebne javne atribute.
- [ ] Preveri ID artikla, neveljavne in neobstoječe artikle obravnava z ustreznim HTTP-statusom, neaktivnih artiklov ne razkrije.
- [ ] Preveri, da Android dobi samo javne podatke o artiklih, brez povezovalnih podatkov ali drugih zaupnih informacij.
- [ ] Preveri odzive na testne podatke in z Matijo preizkusi povezavo prek HTTPS.

Mobilni API za prijavo, urejanje profilov, košarico in naročila v prvi fazi ni potreben. Za osnovno aplikacijo zadostujeta seznam in podrobnosti artiklov.

**C6. Android (po integraciji spletnega dela)**

- [ ] Izdelava drugega zaslona s podrobnostmi izbranega artikla.
- [ ] Sprejme ID artikla z Gašperjevega zaslona in pridobi podatke iz API-ja.
- [ ] Prikaže naziv, opis, ceno in ostale potrebne javne podatke artikla.
- [ ] Prikaže stanje nalaganja ter ustrezno obvestilo ob napaki ali nedostopnem artiklu.
- [ ] Z Gašperjem in Matijo preveri prehod med obema zaslonoma.

**Zaključek dela C:** prodajalec upravlja katalog, stranke in naročila; baza ostane konsistentna, obe API-končni točki delujeta, Android pa prikaže podrobnosti artikla.

### Skupne tehnične odgovornosti in meje področij

| Področje | Odgovorni član | Sodelovanje |
|---|---|---|
| Skupna vizualna predloga | Gašper | Matija in Tjaš izdelata svoje strani na njeni osnovi |
| Registracija in profil stranke | Gašper | Matijeve skupne funkcije za račune in gesla |
| Overjanje, seje, vloge, certifikati | Matija | Gašper in Tjaš uporabita skupno zaščito na svojih straneh |
| Administratorjevo upravljanje prodajalcev | Matija | Skupna uporabniška logika |
| Prodajalčevo upravljanje strank | Tjaš | Matijeve skupne funkcije za račune in naslove |
| Seznam in podrobnosti artiklov na spletu | Gašper | Tjaševe funkcije za pridobivanje aktivnih artiklov |
| Upravljanje kataloga in statusov naročil | Tjaš | Gašper uporablja dogovorjena stanja in podatke |
| Košarica in oddaja naročila | Gašper | Tjaš preveri integracijo s prodajalčevim seznamom |
| Podatkovna baza | Tjaš | Vsi člani spremembe predhodno uskladijo |
| Android seznam, povezava in podrobnosti | Vsi trije | Gašper – seznam; Matija – HTTPS-komunikacija; Tjaš – API in podrobnosti |

Matija zagotovi skupne varnostne gradnike, vendar vsak član preverja vnose, dostop in lastništvo podatkov na svojih funkcionalnostih. Ne uvajamo treh ločenih sistemov prijave, povezav z bazo ali podvojenih funkcij uporabniških računov.

### Vrstni red izvedbe

| Korak | Gašper | Matija | Tjaš | Pogoj za nadaljevanje |
|---|---|---|---|---|
| 1. Priprava osnove | Vizualna predloga in skupna struktura | Apache/PHP, PDO in dogovor o skupnih funkcijah | Preverjanje baze, testni podatki in pogodba za katalog | Vsi uporabijo isto osnovo in lahko lokalno razvijajo |
| 2. Vzporedni razvoj spleta | Gost, registracija, stranka, košarica in nakup | HTTPS, certifikati, prijava in administrator | Prodajalec, artikli, stranke in naročila | Vsak član preizkusi svoje funkcije |
| 3. Spletna integracija | Oddaja in zgodovina naročila | Skupna zaščita in dostopi | Obdelava naročila in kontrola baze | Delujoč proces od registracije do storniranja potrjenega naročila |
| 4. Android | Zaslon seznama artiklov | Omrežna/HTTPS-osnova | PHP API in zaslon podrobnosti | Delujeta oba obvezna zaslona in dejanska komunikacija z bazo prek PHP |
| 5. Zaključek prve faze | Testi stranke/gosta | Testi overjanja in administratorja | Testi prodajalca, podatkov in API-ja | Izpolnjene vse osnovne zahteve za predvidenih 50 % |
| 6. Razširjene storitve | Šele po skupnem pregledu | Šele po skupnem pregledu | Šele po skupnem pregledu | Ekipa izbere razširitve in se znova dogovori o nalogah |

Ni potrebno, da Matija in Tjaš čakata na dokončan celoten Gašperjev del. Ko je začetna struktura in vizualna predloga dogovorjena, se spletni razvoj odvija vzporedno. Tudi skupne PHP-funkcije se dogovorijo dovolj zgodaj, da lahko člani svoje vmesnike razvijajo in testirajo samostojno.

### Kontrolni seznam za zaključek osnovnih storitev (50 %)

Pred začetkom razširitev ekipa skupaj preveri:

- [ ] Gost lahko uporablja javni in zavarovani kanal za ogled kataloga; registracija poteka samo prek HTTPS.
- [ ] Stranka se lahko registrira, prijavi in odjavi, uredi profil ter zaključi nakup prek HTTPS.
- [ ] Košarica omogoča dodajanje in odstranjevanje artiklov ter spremembo količine; pred oddajo je viden predračun.
- [ ] Naročilo se po potrditvi pojavi pri prodajalcu; stranka vidi izključno svoja naročila z vsemi statusi.
- [ ] Prodajalec se overi z X.509, uredi profil, upravlja artikle in stranke, potrjuje in preklicuje neobdelana naročila ter stornira samo potrjena naročila.
- [ ] Administrator se overi z X.509, uredi svoj profil ter ustvari, uredi, aktivira ali deaktivira prodajalca; v bazi je največ en administrator.
- [ ] Deaktivirani računi in artikli ohranijo podatke, vendar niso več aktivno dostopni za nepooblaščene operacije oziroma nakup.
- [ ] Apache uporablja strežniško potrdilo lastne CA; osebni certifikati osebja so izdani z isto CA in ustrezno povezani z računi.
- [ ] Android aplikacija prek spletne storitve prikaže seznam aktivnih artiklov in podrobnosti izbranega artikla na drugem zaslonu.
- [ ] Vsi deli preverjajo vhodne podatke, uporabljajo parametrizirane poizvedbe, varno izpisujejo vsebino in preverjajo dostop na strežniku.
- [ ] GET uporabljamo za bralne operacije, POST za spremembe stanja in občutljive pošiljke obrazcev; gesla hranimo varno zgoščena.
- [ ] Podatkovna baza je usklajena z dokumentirano shemo in modelom 3NF, testni podatki in varnostna kopija so pripravljeni.
- [ ] Vsi člani lahko samostojno razložijo tako svoj del kot delovanje celotne rešitve; avtorstvo posameznih delov je zapisano za končno poročilo.

Osnovna Android aplikacija je že vključena v zahteve prve faze, čeprav jo izdelamo po spletnem delu. CAPTCHA, potrjevanje e-pošte, prikaz in upravljanje slik artiklov, napredno iskanje, ocenjevanje, napredni uporabniški vmesnik (npr. AJAX) ter razširjene mobilne funkcionalnosti niso pogoj za zaključek osnovnih storitev.

Tehnična zasnova celotnega razširjenega podatkovnega modela je v tem README ohranjena, vendar se funkcije druge faze ne štejejo za že implementirane. V seminarski nalogi lahko razširjene storitve prinesejo največ dodatnih 50 %; manjkajočih osnovnih zahtev z njimi ni mogoče nadomestiti.


## Git potek dela

- `main` – stabilna različica projekta.
- `develop` – skupna integracijska veja.
- `stranka` – Gašper: funkcionalnosti gosta in stranke.
- `admin` – Matija: prijava, varnost, skupni uporabniški gradniki in administrator.
- `prodajalec` – Tjaš: funkcionalnosti prodajalca, podatkovna baza, katalog in API.

Pred začetkom dela preklopimo na svojo vejo, na primer:

```bash
git fetch origin
git switch stranka
git pull
```

Po opravljeni nalogi:

```bash
git status
# Pred dodajanjem preverimo spremembe in se prepricamo, da ni poverilnic.
git add .
git diff --cached
git commit -m "Implement customer product catalog"
git push
```

Končane funkcionalnosti združujemo v `develop` prek pull requestov, stabilno in preizkušeno različico pa nato v `main`. Pred delom na novih funkcijah člani po dogovoru vključijo zadnje integrirane spremembe iz `develop` v svojo vejo. Pull request pregleda vsaj še en član; vsak naj v svojih commitih jasno opiše opravljene naloge. Spremembe skupne baze vedno predhodno uskladimo z ekipo, dokumentiramo s SQL-migracijo in pred izvedbo pripravimo varnostno kopijo. Neposredno brisanje podatkov ali tabel brez dogovora ni dovoljeno.

## Varnost in testiranje

Pri razvoju uporabljamo parametrizirane PDO-poizvedbe, `password_hash()` in `password_verify()`, preverjanje dostopnih pravic na strežniku ter ustrezno kodiranje izpisanih uporabniških podatkov. Za skupno razvojno bazo uporabljamo testne podatke, ne dejanskih osebnih podatkov strank.

Pred integracijo osnovne faze preverimo:

- registracijo, prijavo in odjavo ter urejanje profilnih podatkov;
- dostop glede na vloge, aktivnost računa in veljavnost certifikata;
- javni in zavarovani kanal, uporabo HTTPS pri registraciji in vseh operacijah stranke;
- pravilnost ustvarjanja in deaktiviranja računov ter artiklov;
- ohranitev košarice med prijavami, količine in zaščito dostopa do tujih košaric;
- konsistentnost naročila, postavk in košarice ob uspešni ali neuspešni transakciji;
- dovoljene prehode statusov naročil in ohranitev cen ob nakupu;
- API za seznam in podrobnosti artiklov ter prehod med obema Android zaslonoma;
- migracijo na testni kopiji z obstoječimi uporabniki in naročili ter ohranitev podatkov in cen.

Pri izbranih razširitvah v drugi fazi dodamo še pripadajoče teste (npr. veljavnost potrditvenega žetona, slike, ocene, sinhronizacija košarice in mobilna prijava).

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
