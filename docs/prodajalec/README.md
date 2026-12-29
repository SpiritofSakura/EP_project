# EP Fitnes – prodajalec

Pri projektu za Elektronsko poslovanje sem na veji `prodajalec` pripravil spletni vmesnik za prodajalca. Po prijavi se odpre seznam artiklov. V zgornjem meniju so štirje zavihki.

| Zavihek | Kaj lahko naredim |
|---|---|
| Artikli | Pregledam ponudbo, dodam ali uredim artikel in določim, ali je na voljo v trgovini. |
| Naročila | Pregledam oddana naročila, jih potrdim, prekličem ali storniram. |
| Stranke | Dodam stranko, uredim njene podatke in naslov ter aktiviram ali deaktiviram račun. |
| Profil | Spremenim svoje podatke ali geslo. |

Za strani sem uporabil PHP, HTML in skupni CSS trgovine. Do baze MySQL dostopam prek PDO. Pri prijavi in urejanju računov sem uporabil skupne funkcije, ki jih je pripravil Matija.

## Kako zaženem projekt

1. Na veji `prodajalec` uporabi Apache s PHP 8.1 ali novejšim. PHP potrebuje razširitve `pdo_mysql`, `mbstring` in `openssl`.
2. V korenu projekta kopiraj [`.env.example`](../../.env.example) v `.env`. Vpiši `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` in `DB_PASSWORD`. Če povezava z bazo zahteva datoteko CA, pot do nje vpiši v `DB_SSL_CA`. Nastavitve prebere [db.php](../../config/db.php).
3. Če že uporabljaš skupno bazo s 13 tabelami, preskoči uvoz SQL. Za lastno prazno testno bazo uporabi spodnja navodila.
4. V Apache nastavi HTTPS in preverjanje osebnih certifikatov. V repozitoriju sta [primer konfiguracije](../../config/apache-ep-fitnes.conf.example) in [navodila za X.509](../lastni-ca-in-x509.md). Poti prilagodi svoji namestitvi.
5. V brskalnik uvozi svoj osebni certifikat prodajalca. Odpri prijavo prek HTTPS, izberi certifikat in vpiši e-pošto ter geslo pripadajočega računa.

Če imaš projekt v NetBeansu pod potjo `/netbeans/EP_project/public/`, odpri [prijavo v lokalni trgovini](https://localhost/netbeans/EP_project/public/auth/prijava.php). Če Apache kaže neposredno na mapo `public`, odpri [prijavo na korenu strežnika](https://localhost/auth/prijava.php).

### Kako pripravim testne podatke

V prazni testni bazi MySQL 8.0.16 ali novejši izvedi skripte po vrsti. Vsako zaženi v celoti in upoštevaj navodila na začetku datoteke.

1. [EP_Fitnes_schema.sql](../../database/EP_Fitnes_schema.sql) ustvari 13 tabel.
2. [EP_Fitnes_testni_podatki.sql](../../database/EP_Fitnes_testni_podatki.sql) doda kategorije, artikle s slikami, primere strank in naročila v vseh štirih stanjih. Pri tej možnosti lahko izpustiš `EP_Fitnes_seed.sql`.
3. [EP_Fitnes_dodatnih_30.sql](../../database/EP_Fitnes_dodatnih_30.sql) po želji doda še 30 artiklov s slikami.

**Za prijavo potrebuješ aktiven račun prodajalca in pripadajoči certifikat.** Testna skripta v tabelo `certifikat` vpiše vzorčni podatek. Za prijavo mora biti pri tvojem računu shranjen aktiven prstni odtis SHA-256 tvojega osebnega certifikata. Povezavo računa s certifikatom uskladi z Matijo.

Če pri prijavi piše **»Ni predložen«**, najprej preveri naslov HTTPS in izbiro osebnega certifikata. PHP zazna certifikat, ko mu Apache posreduje `SSL_CLIENT_VERIFY=SUCCESS` in `SSL_CLIENT_CERT`. Šele nato lahko aplikacija primerja prstni odtis z zapisom v bazi.

Datoteka `.env`, zasebni ključi in osebni certifikati ostanejo na lokalnem računalniku. Ločen predogled brez prijave, ki sem ga uporabil med razvojem, ni del repozitorija.

## C2 – Artikli

Na [seznamu artiklov](../../public/prodajalec/index.php) lahko izbiram med filtri **Vsi**, **Aktivni** in **Neaktivni**. S klikom na naziv razširim opis. Gumba **Dodaj artikel** in **Uredi** odpreta [isti obrazec](../../public/prodajalec/artikel.php). Če v naslovu strani ni ID-ja, obrazec doda nov artikel. Če je ID podan, se najprej naložijo obstoječi podatki.

Vnesem naziv, opis, ceno in kategorijo. Cena je lahko zapisana kot `12,50` ali `12.50`. PHP preveri obvezna polja, zavrne negativne cene in več kot dve decimalki ter preveri, ali izbrana kategorija obstaja. Če je na voljo kategorija **Nerazvrščeno**, je pri novem artiklu izbrana vnaprej.

Pri deaktivaciji se v tabeli `artikel` spremeni samo `aktiven` na `0`. Artikel lahko pozneje spet aktiviram. V javnem katalogu se medtem ne prikaže, v preteklih naročilih pa ostane viden.

Skupni poizvedbi za aktivne artikle sta v [artikli.php](../../src/models/artikli.php). Uporablja ju API. Funkcijo `aktivni_artikel()` uporablja tudi [stran posameznega artikla](../../public/artikel.php). Pri izbiri kategorije lahko prodajalec uporabi obstoječe kategorije.

## C3 – Naročila

Ko odprem [naročila](../../public/prodajalec/narocila.php), najprej vidim neobdelana naročila. S filtri lahko pregledam tudi potrjena, preklicana in stornirana. Seznam bere tabeli `narocilo` in `postavka_narocila`, zato se artikli iz košarice prikažejo šele, ko se nakup shrani kot naročilo s postavkami.

V [podrobnostih naročila](../../public/prodajalec/narocilo.php) so številka, datum, stanje, ime in e-pošta stranke ter seznam artiklov s količinami in cenami ob nakupu.

Če je stranka kupila dve ročki po 29,99 € in bidon za 8,49 €, je skupni znesek **68,47 €**. Tudi če pozneje spremenim ceno ročke na 35 €, ostane znesek isti. Pri izračunu uporabim `kolicina * cena_ob_nakupu` za vsako postavko in zneske seštejem.

| Trenutno stanje | Gumb | Novo stanje |
|---|---|---|
| Neobdelano | Potrdi naročilo | Potrjeno |
| Neobdelano | Prekliči naročilo | Preklicano |
| Potrjeno | Storniraj naročilo | Stornirano |
| Preklicano ali stornirano | Brez nadaljnjih dejanj | Stanje ostane enako |

V [narocila.php](../../src/models/narocila.php) funkcija `spremeni_status_narocila()` preveri prejšnje stanje že pri posodobitvi.

```sql
UPDATE narocilo SET status = :nov
WHERE id_narocila = :id AND status = :prejsnji
```

Tako lahko dva prodajalca odpreta isto neobdelano naročilo. Če ga prvi potrdi, ga drugi iz starega obrazca ne more več preklicati. Poizvedba v tem primeru spremeni nič vrstic, stran pa prikaže obvestilo in trenutno stanje.

## C4 – Stranke in profil

Na [seznamu strank](../../public/prodajalec/stranke.php) so samo uporabniki z vlogo stranke. Pri [dodajanju stranke](../../public/prodajalec/stranka.php) vnesem ime, priimek, e-pošto, začetno geslo, ulico, hišno številko in pošto. Pri urejanju se podatki že izpišejo v obrazcu. Ime in priimek sta skladno s shemo omejena na 50 znakov.

Skupne funkcije v [users.php](../../src/helpers/users.php) preverijo, ali je e-pošta prosta in ali pošta obstaja. Podatki računa in naslova se shranijo v isti transakciji. Če shranjevanje naslova ne uspe, se razveljavi tudi sprememba računa. Pri novi stranki in ob spremembi e-pošte se naslov označi kot nepotrjen.

Račun lahko deaktiviram in znova aktiviram. Podatki stranke in njena naročila ostanejo v bazi. Prodajalec prek teh obrazcev ne more urejati drugih prodajalcev ali administratorja.

Na strani [Moj profil](../../public/prodajalec/profil.php) sta ločena obrazca za osebne podatke in geslo. Za spremembo gesla vpišem trenutno geslo in dvakrat novo geslo. Aplikacija uporabi ID prijavljenega prodajalca. Polja za ime, priimek in e-pošto si oba zaslona delita prek [osebni-podatki.php](../../src/views/prodajalec/osebni-podatki.php).

### Kaj je skupno vsem stranem

- [Prijava](../../public/auth/prijava.php) in [odjava](../../public/auth/odjava.php) uporabljata skupne funkcije v [auth.php](../../src/helpers/auth.php).
- Vsaka prodajalčeva stran vključi [prodajalec.php](../../src/helpers/prodajalec.php). Ta s funkcijo `require_role()` preveri prijavo, aktivnost računa, certifikat in vlogo prodajalca. Pri oddaji obrazcev preveri še varnostni žeton CSRF.
- Povezave v meniju so v [header.php](../../src/views/layout/header.php). Za tabele, gumbe in obrazce sem uporabil obstoječe sloge trgovine in jih dopolnil v [style.css](../../public/assets/css/style.css).

## Kako preverim delovanje

Spremembe preveri na testni bazi, ker se na veji `prodajalec` shranjujejo v MySQL. Za preizkus preklica in storniranja potrebuješ dve različni naročili.

| Preizkus | Pričakovani rezultat |
|---|---|
| Dodaj artikel s ceno `12,50`, nato poskusi shraniti `-1`. | Prvi vnos uspe, pri drugem se izpiše napaka. |
| Deaktiviraj artikel in odpri njegov URL v javnem katalogu. Nato ga znova aktiviraj. | Deaktiviran artikel je viden prodajalcu pod **Neaktivni**. Po aktivaciji je spet na voljo v katalogu. |
| Odpri isto neobdelano naročilo v dveh zavihkih. V prvem ga potrdi, v drugem ga poskusi preklicati. | Naročilo ostane potrjeno. V drugem zavihku se izpiše opozorilo. |
| Storniraj potrjeno naročilo in prekliči drugo neobdelano naročilo. | Vsako se prikaže pod ustreznim filtrom. Pri obeh izginejo gumbi za spremembo stanja. |
| Spremeni ceno že kupljenega artikla in ga deaktiviraj. | V naročilu ostaneta prvotna cena in skupni znesek. |
| Dodaj stranko, spremeni njen naslov ter deaktiviraj in znova aktiviraj račun. | Po ponovnem odprtju so vidni shranjeni podatki in zadnje stanje računa. |
| V profilu poskusi shraniti dve različni novi gesli. | Obrazec opozori na neujemanje. Staro geslo ostane veljavno. |

Artikle, naročila, stranke in profil sem preizkusil na ločenih lokalnih testnih podatkih. Ko bo v tej veji na voljo še Gašperjev del za oddajo naročila in zgodovino nakupov, moramo skupaj preveriti celoten nakup. Stranka odda naročilo, prodajalec ga obdela, stranka pa v zgodovini vidi novo stanje.

## C5 – PHP/JSON API za Android

Obe poti sta javni in ju pokličemo z metodo `GET`. Osnovni naslov je naslov HTTPS javnega dela trgovine, na primer `https://localhost/netbeans/EP_project/public/` na razvojnem računalniku. Na telefonu ali emulatorju uporabimo naslov istega strežnika, ki ga naprava lahko doseže in za katerega velja strežniški certifikat.

| Pot glede na osnovni naslov | Odgovor |
|---|---|
| `api/artikli.php` | Objekt s poljem `artikli`, ki vsebuje seznam aktivnih artiklov. Če je katalog prazen, dobimo `{"artikli":[]}`. |
| `api/artikel.php?id=1` | Objekt s poljem `artikel`. Poleg podatkov s seznama vsebuje še opis. |

Primer odgovora za podrobnosti artikla

```json
{
  "artikel": {
    "id_artikla": 1,
    "naziv": "Elastika za vadbo",
    "cena": "12.50",
    "kategorija": "Oprema za vadbo",
    "id_slike": null,
    "opis": "Elastika za vaje za moč in gibljivost."
  }
}
```

Android s seznama vzame `id_artikla` in ga pošlje strani za podrobnosti. Cena je decimalni niz v evrih. Če artikel ima sliko, njen celoštevilski `id_slike` uporabimo v poti `slika.php?id=...` glede na isti osnovni naslov.

Ob uspehu dobimo status `200`. Ob napaki dobimo objekt s poljem `napaka`. Manjkajoči ali neveljavni ID vrne `400`, neaktiven ali neobstoječ artikel `404`, napačna metoda `405`, težava z bazo pa `500`.

## V1 – Uporabniški vmesnik

Skupni [JavaScript](../../public/assets/js/osvezi-vmesnik.js) prestreže povezave in obrazce, označene z `data-ajax`, ter pošlje zahtevo s `fetch()`. Filtri uporabijo `GET`, spremembe pa `POST` z obstoječim CSRF-žetonom. PHP preveri dostop in pripravi HTML. JavaScript v odgovoru poišče del z enakim ID-jem ter ga vstavi na mesto dela, označenega z `data-osvezi`. Po potrebi se osvežijo še kategorije ali števec košarice v meniju. URL ohrani izbrani filter za gumba **Nazaj** in **Naprej**.

| Del trgovine | Kaj se osveži brez ponovnega nalaganja strani |
|---|---|
| Javni katalog | Kategorije in razvrščanje artiklov |
| Podrobnosti artikla in košarica | Dodajanje artikla, količina, odstranitev, praznjenje, skupni znesek in števec |
| Stranka | Filter zgodovine naročil ter shranjevanje osebnih podatkov in naslova |
| Prodajalec | Filtri artiklov in naročil, obdelava naročila, sprememba aktivnosti artiklov in računov strank ter shranjevanje osebnih podatkov |
| Administrator | Iskanje in filtriranje prodajalcev, sprememba aktivnosti računa ali certifikata ter shranjevanje osebnih podatkov |

Prijava, sprememba gesla, oddaja naročila in prehodi med stranmi uporabljajo običajno navigacijo. Uporabniške račune deaktiviramo z obstoječim poljem `aktiven`, da ohranimo povezave z naročili. Označene povezave in obrazci delujejo tudi ob izklopljenem JavaScriptu.

Če med nalaganjem izberem drug filter, JavaScript prekine prejšnje branje in prikaže zadnjo izbiro. Pri shranjevanju počaka na odgovor in z drugim klikom ne pošlje še iste zahteve. Če povezava odpove med shranjevanjem, moram pred ponovnim poskusom preveriti stanje, ker je strežnik spremembo morda že shranil.

Za preizkus na testni bazi dodaj artikel v košarico, spremeni količino in preveri, ali se hkrati osvežita znesek in števec. Pri prodajalcu izberi **Aktivni**, deaktiviraj testni artikel in ga pod **Neaktivni** znova aktiviraj.

## V2 – Več slik na artikel

V istem [obrazcu za artikel](../../public/prodajalec/artikel.php) lahko pri dodajanju ali urejanju izberem več datotek. Pri že shranjeni sliki lahko izberem drugo datoteko za zamenjavo ali označim odstranitev. V seznamu **Glavna slika** lahko izberem katerokoli shranjeno sliko. Če izberem **Samodejno**, se ohrani trenutna glavna slika. Pri novem artiklu ali po odstranitvi glavne se izbere prva preostala slika.

Obrazec uporablja `multipart/form-data`, zato PHP prejme datoteke v `$_FILES`. [Preverjanje datotek](../../src/helpers/slike.php) preveri velikost, mere in tip iz vsebine. Sprejme JPG, PNG, WebP in GIF. Dodam lahko do osem slik na artikel, največ 2 MB na datoteko in 6 MB v enem shranjevanju. PHP potrebuje vklopljen `fileinfo`, `upload_max_filesize` vsaj 2 MB in `post_max_size` vsaj 8 MB.

Po preverjanju PHP v isti transakciji shrani artikel in njegove spremembe v tabeli `slika_artikla`. MySQL shrani vsebino slike v stolpcu `podatki`. Pri zamenjavi ostane ID slike enak. Če slika ne pripada artiklu ali shranjevanje ne uspe, se razveljavijo tudi spremembe podatkov artikla.

Katalog in API uporabljata glavno sliko. V podrobnostih artikla JavaScript ob kliku na sličico zamenja samo veliko sliko. Trenutna ostane vidna, dokler nova ni pripravljena. Že odprte slike ostanejo na strani, zato jih pri ponovnem ogledu ni treba nalagati. Brez JavaScripta sličica odpre isto stran z izbrano sliko. Slike deaktiviranega artikla so vidne v prodajalčevem obrazcu. Javni naslov slike jih takrat ne prikaže.

Za preizkus na testni bazi dodaj artikel z dvema slikama. Znova odpri urejanje, zamenjaj prvo in drugo nastavi kot glavno. Po shranjevanju preveri katalog in galerijo. Nato odstrani glavno sliko in preveri, ali preostala postane glavna.
