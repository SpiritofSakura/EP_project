# EP Fitnes – Tjaš, oseba C

Pri predmetu Elektronsko poslovanje sem na veji `prodajalec` razširil podatkovno bazo, pripravil prodajalčev del trgovine in izdelal spletno storitev za Android. Pri razširjenih zahtevah sem dodal še posodabljanje delov spletne strani brez ponovnega nalaganja ter upravljanje več slik na posameznem artiklu.

| Točka | Kaj sem naredil | Kje se vidi |
|---|---|---|
| [C1](#c1) | Razširitev baze in testni podatki | MySQL, skripte v mapi `database` |
| [C2](#c2) | Pregled, dodajanje, urejanje in spreminjanje aktivnosti artiklov | Prodajalec → Artikli |
| [C3](#c3) | Pregled in obdelava oddanih naročil | Prodajalec → Naročila |
| [C4](#c4) | Upravljanje strank in urejanje lastnih podatkov | Prodajalec → Stranke in Profil |
| [C5](#c5) | Javni PHP/JSON API za seznam in podrobnosti artiklov | `public/api/` |
| [C6, A3 in A6](#android) | Podrobnosti artikla, prikaz vseh slik in zgodovina nakupov | Android → Katalog in Moji nakupi |
| [V1](#v1) | CSS, JavaScript, asinhrone zahteve in spremembe DOM | Katalog, košarica, strani stranke, prodajalca in administratorja |
| [V2](#v2) | Shranjevanje, urejanje in prikaz več slik | Obrazec za artikel, katalog in galerija |
| [Preizkus](#preizkus) | Primer poteka od vnosa artikla do obdelave naročila | Ločena testna baza |

V1 in V2 v tem opisu spadata pod **uporabniški vmesnik**. Pri skupnih straneh opisujem svoje dopolnitve. Osnovni katalog, nakupni postopek, administracijo, prijavo in preverjanje certifikatov smo si v skupini razdelili.

## C1

### Podatkovna baza in testni podatki

Obstoječo [shemo MySQL](../../database/EP_Fitnes_schema.sql) sem razširil z 8 na 13 tabel. Za primer lahko vzamemo nahrbtnik. Njegov naziv in cena sta zapisana enkrat v tabeli `artikel`. Kategorijo dobim prek `id_kategorije`, za prikaz vseh fotografij pa poiščem vrstice v `slika_artikla` z istim `id_artikla`. Tako lahko dodam še fotografijo hrbtne strani, ne da bi moral spreminjati strukturo tabele.

| Dodana tabela | Kako sem jo povezal z ostalimi podatki |
|---|---|
| `kategorija` | `id_nadkategorije` kaže na drugo vrstico iste tabele. Glavna kategorija ima tukaj `NULL`. Vsak artikel ima eno kategorijo. |
| `slika_artikla` | Vsaka slika ima svoj ID, ID artikla, vsebino vrste `MEDIUMBLOB`, tip MIME in oznako `glavna`. |
| `kosarica` | Par uporabnik–artikel je primarni ključ. Če stranka doda isti artikel večkrat, lahko v isti vrstici povečamo količino. |
| `ocena` | Isti par ključev dovoljuje eno oceno posameznega uporabnika za artikel. Baza sprejme ocene od 1 do 5. |
| `potrditveni_zeton` | Uporabnika poveže z zgoščeno vrednostjo žetona, časom poteka in podatkom, ali je bil žeton že uporabljen. |

Dopolnil sem tudi podatke o potrjenosti e-pošte in povezavo artikla s kategorijo. Tuji ključi skrbijo za povezave med zapisi. Omejitve `CHECK` med drugim preprečijo negativno ceno in količino pod 1. Pravila, ki zahtevajo pregled več vrstic, kot je izbira ene glavne slike med vsemi slikami artikla, sem uredil v PHP-ju.

### Kako pripravim podatke za prikaz

Za prazno testno bazo MySQL 8.0.16 ali novejšo najprej izvedem [shemo](../../database/EP_Fitnes_schema.sql). Nato izberem enega od začetnih naborov.

- [EP_Fitnes_seed.sql](../../database/EP_Fitnes_seed.sql) vsebuje osnovne podatke za manjši katalog.
- [EP_Fitnes_testni_podatki.sql](../../database/EP_Fitnes_testni_podatki.sql) vsebuje primere za vseh 13 tabel, vključno s podkategorijami, slikami, strankami in naročili v vseh štirih stanjih. Skripta na koncu izpiše število vrstic po tabelah. Za izvedbo potrebuje podporo za `DELIMITER` in pravice, navedene na začetku datoteke.

Za večji katalog sem pripravil še [30 dodatnih artiklov](../../database/EP_Fitnes_dodatnih_30.sql). Kategorije poiščem po poti, artikle pa po nazivu, saj se številčni ID-ji med bazami razlikujejo. Slike JPEG so vključene v SQL. Pri fotografijah iz Magento Sample Data so v skripti navedeni viri, v isti mapi je tudi [licenca](../../database/Magento_media_LICENSE.txt).

Na obstoječi skupni bazi sheme ne zaganjam znova. Pri dopolnjevanju podatkov prva večja testna skripta ohrani že vpisane cene, opise, aktivnost in slike. Pri prvih petih artiklih lahko popravi kategorijo **Nerazvrščeno**. Ob dvoumnem ujemanju razveljavi uvoz. Vzorčni certifikat in testna gesla so podatki za preizkus strukture. Za prijavo osebja potrebujem posebej urejen račun.

## C2

### Upravljanje artiklov

Po prijavi se odpre [seznam artiklov](../../public/prodajalec/index.php). Na njem so filtri **Vsi**, **Aktivni** in **Neaktivni**. Klik na naziv razpre opis. Izbrani filter je v naslovu strani, zato ga lahko ohranim tudi po spremembi aktivnosti.

Za dodajanje in urejanje sem uporabil [isti obrazec](../../public/prodajalec/artikel.php).

1. Brez parametra `id` odprem prazen obrazec. Če obstaja kategorija **Nerazvrščeno**, jo izberem vnaprej. Pri urejanju po ID-ju preberem obstoječi artikel in izpolnim polja.
2. Pri podkategoriji prikažem tudi ime nadkategorije. Prodajalec izbira med obstoječimi kategorijami. PHP pred shranjevanjem preveri, ali je poslani ID med ponujenimi možnostmi.
3. Preverim vnos naziva do 150 znakov, obvezen opis in ceno od 0 do 99.999.999,99 € z največ dvema decimalkama. Vnos `12,50` spremenim v `12.50`, da ga lahko shranim v stolpec `DECIMAL`.
4. Za nov artikel izvedem `INSERT` in z `lastInsertId()` dobim ID za njegove slike. Pri urejanju uporabim `UPDATE`. Po uspešnem shranjevanju uporabnika preusmerim na seznam s statusom HTTP `303`, zato osvežitev seznama ne ponovi vnosa.

Z gumbom **Deaktiviraj** spremenim `aktiven` na `0`. Artikel izgine iz javne ponudbe in API-ja, prodajalec pa ga še vedno lahko uredi in znova aktivira. Tako se ohranijo tudi povezave na postavke preteklih naročil.

### Dostop do prodajalčevih strani

V [skupni datoteki za prodajalca](../../src/helpers/prodajalec.php) uporabim povezavo PDO in pokličem `require_role()` za vlogo `ROLE_PRODAJALEC`. [Skupna prijavna logika](../../src/helpers/auth.php) preveri sejo, aktivnost računa in povezavo preverjenega osebnega certifikata z računom. Ob zahtevah `POST` preverim še žeton CSRF iz obrazca. Če preverjanje ne uspe, se sprememba ne izvede.

Pri poizvedbah s podatki iz obrazcev uporabljam parametre PDO. Na primer, pri spremembi aktivnosti je SQL vnaprej določen, vrednosti za `:aktiven` in `:id` pa podam posebej. Pri izpisu besedila v HTML uporabljam skupno funkcijo `e()`.

## C3

### Obdelava naročil

V [seznamu naročil](../../public/prodajalec/narocila.php) najprej prikažem neobdelana naročila, najnovejša na vrhu. Prodajalec lahko s filtrom pregleda tudi ostala stanja. V [podrobnostih](../../public/prodajalec/narocilo.php) prikažem podatke o stranki, datum, artikle, količine, cene ob nakupu in skupni znesek.

Poizvedbe sem zbral v [modelu naročil](../../src/models/narocila.php). Uporabim tabeli `narocilo` in `postavka_narocila`, saj stranka vsebino košarice še lahko spreminja. Za seštevek uporabim `SUM(p.kolicina * p.cena_ob_nakupu)`. Če stranka kupi dva bidona po 8,50 €, ostane znesek naročila 17,00 € tudi po spremembi cene bidona na 10,00 €.

| Trenutno stanje | Možna odločitev | Novo stanje |
|---|---|---|
| Neobdelano | Potrdi naročilo | Potrjeno |
| Neobdelano | Prekliči naročilo | Preklicano |
| Potrjeno | Storniraj naročilo | Stornirano |
| Preklicano ali stornirano | Obdelava je končana | Brez spremembe |

V funkciji `spremeni_status_narocila()` določim, iz katerega stanja je dovoljen prehod. Prejšnje stanje preverim še v sami poizvedbi.

```sql
UPDATE narocilo SET status = :nov
WHERE id_narocila = :id AND status = :prejsnji
```

Če isto naročilo odprem v dveh zavihkih in ga v prvem potrdim, poskus preklica iz drugega zavihka spremeni nič vrstic. PHP vrne `409` in znova prebere trenutno stanje. S tem preprečim, da bi zastarel obrazec prepisal že sprejeto odločitev.

## C4

### Stranke in moj profil

[Seznam strank](../../public/prodajalec/stranke.php) omejim na vlogo `ROLE_STRANKA`. Na [obrazcu za stranko](../../public/prodajalec/stranka.php) preverim vlogo tudi pri neposrednem odpiranju po ID-ju. Tako prodajalec prek tega obrazca ne more urejati računa administratorja ali drugega prodajalca.

- **Dodajanje.** Vnesem ime, priimek, e-pošto, začetno geslo, ulico, hišno številko in pošto. Kličem `user_staff_create_customer()`, ki shrani račun in naslov v eni transakciji. Če shranjevanje naslova ne uspe, se razveljavi tudi vnos računa.
- **Urejanje.** S funkcijo `user_staff_update()` posodobim podatke in naslov. Pri spremembi e-poštnega naslova ponastavim `email_potrjen` in v isti transakciji razveljavim stare potrditvene povezave. Stranka lahko ob prijavi v spletni trgovini zahteva novo povezavo.
- **Geslo stranke.** V ločen obrazec dvakrat vpišem novo geslo. Funkcija `user_staff_set_password()` preveri dovoljenja in veljavnost gesla ter shrani njegovo zgoščeno vrednost.
- **Aktivnost.** Z `user_staff_set_active()` deaktiviram ali znova aktiviram stranko. Ob deaktivaciji ostanejo njena naročila v bazi.

Na strani [Moj profil](../../public/prodajalec/profil.php) sta ločena obrazca. Prvi shrani ime, priimek in e-pošto. Drugi zahteva trenutno geslo in dva enaka vnosa novega gesla. ID prodajalca dobim iz prijavljene seje. Polja, ki se ponovijo pri profilu in stranki, sem združil v [skupno predlogo](../../src/views/prodajalec/osebni-podatki.php). Za preverjanje e-pošte, pošte, gesel in dovoljenj uporabljam [skupne funkcije ekipe](../../src/helpers/users.php).

## C5

### Spletna storitev za Android

Pripravil sem dve javni poti, ki sprejmeta zahtevo `GET` in vrneta JSON v kodiranju UTF-8. Spodnje poti so zapisane glede na mapo `public/`. Android za branje javnega kataloga potrebuje povezavo HTTPS in zaupanje strežniškemu certifikatu. Osebni certifikat prodajalca in prijavni podatki za MySQL pri teh klicih niso potrebni.

| Zahteva | Odgovor |
|---|---|
| [`GET api/artikli.php`](../../public/api/artikli.php) | Polje `artikli` s seznamom aktivnih artiklov po ID-ju. Prazen katalog vrne `{"artikli":[]}`. |
| [`GET api/artikel.php?id=17`](../../public/api/artikel.php) | Objekt `artikel` s podatki enega aktivnega artikla in dodatnim poljem `opis`. |
| [`GET slika.php?id=42`](../../public/slika.php) | Vsebina slike z ID-jem 42 in pripadajočim tipom MIME. |

Primer odgovora za podrobnosti z izmišljenima ID-jema

```json
{
  "artikel": {
    "id_artikla": 17,
    "naziv": "Bidon za vodo",
    "cena": "8.50",
    "kategorija": "Bidoni",
    "id_slike": 42,
    "opis": "Bidon za vadbo s prostornino 750 ml.",
    "slike": [42, 43]
  }
}
```

Iz seznama vzamem `id_artikla` za prikaz podrobnosti. Polje `id_slike` vsebuje ID glavne slike ali `null`. Podrobnosti za Android vsebujejo še seznam `slike` z ID-ji vseh slik, glavna je prva.

V [modelu artiklov](../../src/models/artikli.php) imata `aktivni_artikli()` in `aktivni_artikel()` skupno poizvedbo s pogojem `a.aktiven = 1`. Isti model uporabim tudi na spletni strani posameznega artikla. V [pomožnih funkcijah API-ja](../../src/helpers/api.php) pripravim polja odgovora, nastavim status HTTP in s `json_encode()` ustvarim JSON.

| HTTP | Kdaj ga vrnem |
|---|---|
| `200` | Uspešno branje seznama ali podrobnosti. |
| `400` | Pri podrobnostih manjka ID ali je neveljaven, na primer `id=0`. |
| `404` | Artikel ne obstaja ali je neaktiven. |
| `405` | Klic API-ja uporablja drugo metodo kot `GET`. |
| `500` | Podatkov ni mogoče prebrati. Podrobnost napake zapišem v strežniški dnevnik. |

Napake API-ja imajo skupno obliko, na primer `{"napaka":"Artikel ni na voljo."}`. Tako lahko mobilna aplikacija loči nedosegljiv artikel od praznega seznama.

## V1

### Asinhrono posodabljanje spletne strani

Za V1 sem dopolnil [skupni CSS](../../public/assets/css/style.css) in napisal [osvezi-vmesnik.js](../../public/assets/js/osvezi-vmesnik.js). S CSS sem uredil postavitev obrazcev, prikaz aktivnosti, izbranih filtrov in slik. Skupine gumbov in sličic se pri manjši širini prelomijo v naslednjo vrstico.

Delovanje JavaScripta najlažje pokažem na [košarici](../../public/stranka/kosarica.php). Ko stranka spremeni količino z 1 na 2, se morajo hkrati spremeniti količina, znesek in števec v meniju.

1. JavaScript prestreže oddajo obrazca z oznako `data-ajax`. Z `FormData` prebere polja obrazca, žeton CSRF in izbrani gumb.
2. Funkcija `osvezi()` pošlje zahtevo s `fetch()`. Za branje filtrov uporabi `GET`, za spremembo količine pa `POST`. PHP izvede enaka preverjanja kot pri običajni oddaji obrazca.
3. PHP vrne HTML strani. Z `DOMParser` iz odgovora poiščem element z istim ID-jem, kot ga ima trenutni del z oznako `data-osvezi`. S funkcijo `replaceWith()` zamenjam ta del v brskalniku.
4. Prek `data-osvezi-dodatek` zamenjam še števec v [glavi strani](../../src/views/layout/header.php). Na enak način pri spremembi imena stranke osvežim pozdrav v meniju, pri izbiri kategorije pa označim novo izbiro. Če je bil uporabnik v polju za količino, poskusim vrniti fokus na isto polje.

Pri ročnem vnosu količine zadošča Enter ali premik iz spremenjenega polja. Poseben gumb za shranjevanje količine ni potreben. Ker PHP že zna izrisati košarico, mi v JavaScriptu ni treba še enkrat računati cen ali sestavljati vrstic tabele.

| Kje sem uporabil isti postopek | Kaj se spremeni brez ponovnega nalaganja strani |
|---|---|
| [Katalog](../../public/index.php) | Kategorije, podkategorije in razvrščanje artiklov |
| [Artikel](../../public/artikel.php) in košarica | Dodajanje artikla, količina, odstranitev, praznjenje, znesek in števec |
| [Naročila stranke](../../public/stranka/moja-narocila.php) in [profil](../../public/stranka/profil.php) | Filter naročil, osebni podatki in naslov |
| Prodajalec | Filtri artiklov in naročil, aktivnost artikla ali stranke, stanje naročila in osebni podatki |
| [Seznam prodajalcev](../../public/admin/prodajalci.php), [račun prodajalca](../../public/admin/prodajalec.php) in [profil administratorja](../../public/admin/profil.php) | Iskanje, filtri, aktivnost računa ali certifikata in osebni podatki administratorja |

**Hitri kliki in napake.** Če med nalaganjem izberem drug filter, z `AbortController` prekinem prejšnje branje. Med shranjevanjem počakam na odgovor, da dvojni klik ne pošlje dveh sprememb. Po 15 sekundah čakanja zahtevo prekinem. Pri prekinjenem shranjevanju uporabniku svetujem, naj osveži stran in preveri rezultat, saj je strežnik zapis lahko že izvedel.

**Navigacija.** S `pushState()` shranim izbrani filter v naslov, ob dogodku `popstate` pa obnovim prikaz za gumba **Nazaj** in **Naprej**. Povezave imajo še vedno svoj naslov, obrazci pa svojo metodo in cilj. Prijava, sprememba gesla, shranjevanje artikla s slikami in zaključek nakupa uporabljajo običajno oddajo obrazca.

## V2

### Dodajanje in spreminjanje slik

V [obrazec artikla](../../public/prodajalec/artikel.php) sem vključil [polja za slike](../../src/views/prodajalec/slike-artikla.php). Prodajalec lahko z enim klikom na **Shrani spremembe** shrani novo ceno, zamenja fotografijo in doda še druge slike. Obrazec uporablja `multipart/form-data`, zato PHP prejme datoteke v `$_FILES`.

| Polje | Učinek ob shranjevanju |
|---|---|
| `nove_slike[]` | Z možnostjo `multiple` lahko izberem več datotek. Vsaka dobi svojo vrstico v bazi. |
| `zamenjaj_sliko[id]` | Spremenim vsebino in tip MIME. ID obstoječe slike ostane enak. |
| `odstrani_slike[]` | Odstranim izbrane slike. Če izbrišem vse, artikel ostane brez slike. |
| `glavna_slika` | Pri več shranjenih slikah izberem glavno. Možnost **Samodejno** ohrani dosedanjo glavno sliko, če je še na voljo. |

Pri novem artiklu prva slika samodejno postane glavna. Če jo odstranim in ne izberem druge, postane glavna prva preostala slika. Če želim za glavno določiti pravkar dodano fotografijo, jo najprej shranim in nato izberem ob ponovnem urejanju.

### Preverjanje in shranjevanje

V [pomožni datoteki za slike](../../src/helpers/slike.php) z `finfo` preverim tip datoteke, s funkcijo `getimagesize()` pa preberem mere in preverim, ali se zaznana tipa ujemata. Preimenovanje besedilne datoteke v `.jpg` zato ne zadošča za uspešno nalaganje.

| Omejitev | Dovoljena vrednost |
|---|---|
| Vrste datotek | JPEG, PNG, WebP in GIF |
| Slike na artikel | Največ 8 po upoštevanju odstranitev in dodajanj |
| Velikost datoteke | Največ 2 MiB |
| Nove datoteke in zamenjave skupaj | Največ 6 MiB na eno shranjevanje |
| Mere slike | Največ 6000 pik po posamezni stranici in največ 16 milijonov pik skupaj |

V [modelu slik](../../src/models/slike.php) funkcija `shrani_slike_artikla()` preveri, ali vse izbrane slike pripadajo urejanemu artiklu. Iste slike ne morem hkrati zamenjati in odstraniti. Pri urejanju s `SELECT … FOR UPDATE` zaklenem vrstico artikla za čas transakcije. Nato shranim spremembe artikla in slik ter med preostalimi določim eno glavno sliko.

Če na primer spremenim ceno in poskusim dodati deveto sliko, se izvede `rollBack()`. Po ponovnem odprtju ostanejo prejšnja cena in vseh osem slik. Šele ko uspe celoten postopek, izvedem `commit()`.

### Galerija in hitrejše preklapljanje

[Javna pot za slike](../../public/slika.php) prikazuje samo slike aktivnih artiklov. [Prodajalčeva pot](../../public/prodajalec/slika.php) po preverjanju pravic omogoča tudi predogled slik deaktiviranih artiklov. Ker se pri zamenjavi slike njen ID ohrani, odgovor vsebuje `Cache-Control: no-store`, da lahko ob novem odpiranju dobimo trenutno vsebino.

Pri prvi izvedbi je vsak klik na sličico znova prenesel HTML podrobnosti artikla in zamenjal tudi obrazec za košarico. To sem popravil v funkciji `preklopiSliko()`.

1. Na [strani artikla](../../public/artikel.php) ima vsaka velika slika svoj element `img`. Izbrana ima nastavljen `src`, ostale imajo naslov v `data-src`.
2. Ob prvem kliku na drugo sliko nastavim njen `src`. Dokler je brskalnik ne pripravi za prikaz z `decode()`, ostane vidna prejšnja slika.
3. Pri več hitrih klikih upoštevam zadnjo izbiro. Vidnost spremenim z `hidden`, izbrano sličico označim z `aria-current` in posodobim parameter `slika` v naslovu.
4. Pri ponovnem preklopu na že pripravljeno sliko uporabim isti element. Vpisana količina ostane v obrazcu. Izbrano sliko ohranim tudi pri dodajanju v košarico.

Če je JavaScript izklopljen, sličica odpre povezavo oblike `artikel.php?id=17&slika=42`. PHP preveri, ali slika pripada artiklu. Če mu ne pripada, prikaže privzeto sliko.

Za preizkus sem v skupno razvojno bazo dodal še po eno sliko za nahrbtnika **Crown Summit** in **Fusion**, torbo **Strive** ter **vadbeno žogo z ročajema**. Te štiri dodatne fotografije so v razvojni bazi. Pri svežem uvozu iz repozitorija lahko enak primer pripravim z dvema datotekama v prodajalčevem obrazcu.

## Android

- **C6.** Ob kliku v Florjanovem katalogu pošljem ID izbranega artikla na zaslon podrobnosti. Zaslon prebere podatke iz API-ja in prikaže naziv, kategorijo, ceno in opis.
- **A3.** Na zaslonu podrobnosti iz seznama ID-jev slik sestavim galerijo. Ko uporabnik izbere naslednjo sliko, njen prikaz prenesem prek obstoječe poti `slika.php`.
- **A6.** Pod **Moji nakupi** prikažem seznam naročil in ločen pogled s postavkami, količinami, cenami ob nakupu in končnim zneskom. API vzame ID stranke iz PHP-seje. Z istim ID-jem omeji seznam in preveri lastništvo posameznega naročila. Za prijavo v ta pogled uporabim obstoječe preverjanje računa stranke.

Postopek za zagon z XAMPP in povezavo emulatorja je v [navodilih za Android](../../android/README.md).

## Preizkus

### Kako pokažem svoje delo na enem primeru

Za spremembe uporabim ločeno testno bazo. [Navodila za zagon](README.md) opisujejo nastavitev povezave in [prijavo s certifikatom](../lastni-ca-in-x509.md). Za slike potrebujem še PHP-jevo razširitev `fileinfo`. Uporabim dva ločena profila brskalnika, da sem lahko hkrati prijavljen kot prodajalec in kot stranka.

1. **C1 in C2.** Kot prodajalec dodam testni bidon po 8,50 €, izberem podkategorijo in naložim dve sliki. Preverim, ali je na seznamu aktivnih artiklov.
2. **V2.** V urejanju nastavim drugo sliko kot glavno. V javnem katalogu preverim naslovno sliko, odprem bidon in vnesem količino 2. Večkrat preklopim med slikama. Količina mora ostati 2.
3. **C5.** V `api/artikli.php` poiščem bidon. Z njegovim ID-jem odprem `api/artikel.php?id=…`, nato z vrnjenim ID-jem slike še `slika.php?id=…`. Videti moram izbrano glavno sliko.
4. **V1.** Kot stranka dodam bidon v prazno košarico. Količino spremenim na 3 in nato na 2. Skupni znesek se mora spremeniti s 25,50 € na 17,00 €, hkrati se osveži števec. V zavihku **Omrežje** v razvojnih orodjih lahko pokažem zahteve `fetch`.
5. **C3.** Oddam naročilo. Kot prodajalec spremenim ceno bidona na 10,00 € in odprem naročilo v dveh zavihkih. V prvem ga potrdim, v drugem poskusim preklicati. Stanje mora ostati potrjeno, znesek pa 17,00 €. Kot stranka preverim še zgodovino naročil.
6. **C2, C5 in V2.** Bidon deaktiviram. Izginiti mora iz javnega seznama. Prejšnja naslova za podrobnosti API-ja in javno sliko morata vrniti `404`. Pri prodajalcu pod **Neaktivni** še vedno vidim artikel in lahko uredim slike. Na koncu ga znova aktiviram.
7. **C4.** Dodam testno stranko, uredim njen naslov in preverim, ali se je sprememba shranila. Račun deaktiviram in znova aktiviram. V svojem profilu vnesem dve različni novi gesli in preverim, ali obrazec zavrne spremembo.
