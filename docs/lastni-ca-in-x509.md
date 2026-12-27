# Lastna CA in preverjanje certifikatov X.509 (testno okolje)

Ta dokument opisuje konfiguracijo in varen postopek zaupanja lastni overiteljici (**CA**) za lokalno testiranje spletne aplikacije (Apache + HTTPS) in Android odjemalca. **Preverjanje certifikatov se nikjer ne izključuje** (brez `SSLVerifyClient none`, brez izklopa CRL/OCSP ali `TrustAllCerts`).

## 1. Pravila varnosti (kaj je prepovedano)
- Zasebni ključi CA, strežnika in uporabnikov (`.key`, `.p12`, `.pfx`, `.pem`) **ne sodijo v Git** (hranijo se izven repozitorija, npr. v `/etc/apache2/ssl/ep-fitnes/` ali lokalni mapi izven projekta).
- V Apache konfiguraciji ostane vklopljeno preverjanje verige (`SSLVerifyClient optional` ali `require` na zaščitenih poteh osebja) in ustrezen `SSLVerifyDepth`.
- V PHP (`src/helpers/auth.php`) ostane obvezno preverjanje `SSL_CLIENT_VERIFY === 'SUCCESS'` ter ujemanje 64-mestnega SHA-256 prstnega odtisa z aktivnim zapisom v tabeli `certifikat`.
- V Android aplikaciji se uporablja standardni `TrustManager` s priloženim javnim certifikatom lastne CA (`.crt`/`.pem` v `res/raw` ali `network_security_config.xml`), nikoli pa se ne izklaplja preverjanja gostitelja ali verige.

## 2. Apache konfiguracija (vzorec)
Glejte tudi `config/apache-ep-fitnes.conf.example`. Ključne direktive na `VirtualHost *:443`:

~~~apache
SSLEngine on
SSLCertificateFile /etc/apache2/ssl/ep-fitnes/server.crt
SSLCertificateKeyFile /etc/apache2/ssl/ep-fitnes/server.key
SSLCACertificateFile /etc/apache2/ssl/ep-fitnes/ca.crt

# Preverjanje preklica (če uporabljate CRL)
SSLCARevocationCheck chain
SSLCARevocationFile /etc/apache2/ssl/ep-fitnes/ca.crl

SSLVerifyClient optional
SSLVerifyDepth 2
SSLOptions +StdEnvVars +ExportCertData
~~~

Po spremembi vedno preveri konfiguracijo in ponovno naloži Apache:

~~~bash
sudo apache2ctl configtest
sudo systemctl reload apache2
~~~

## 3. Varen postopek namestitve zaupanja lastni CA

### 3.1 Preverjanje javnega certifikata CA pred uvozom
Pred namestitvijo preveri, da gre res za CA certifikat (`CA:TRUE`), veljavnost in prstni odtis (ta prstni odtis uskladi z ekipo po ločenem kanalu):

~~~bash
openssl x509 -in /pot/do/ca.crt -noout -text | grep -E "Subject:|Issuer:|CA:TRUE|Not Before|Not After"
openssl x509 -in /pot/do/ca.crt -noout -fingerprint -sha256
~~~

### 3.2 Linux (sistemsko zaupanje za CLI / `curl` / PHP)
~~~bash
sudo cp /pot/do/ca.crt /usr/local/share/ca-certificates/ep-fitnes-ca.crt
sudo chmod 644 /usr/local/share/ca-certificates/ep-fitnes-ca.crt
sudo update-ca-certificates
~~~

Preverjanje (mora uspeti brez `-k`):

~~~bash
curl -I https://localhost/
~~~

### 3.3 Firefox (testni profil)
1. Odpri **Settings → Privacy & Security → Certificates → View Certificates → Authorities**.
2. Klikni **Import**, izberi `ca.crt` (samo javni certifikat, nikoli `.p12`/`.key` od CA).
3. Označi zaupanje samo za identifikacijo spletnih mest (za testiranje) in potrdi.
4. Osebne certifikate osebja (`.p12`) uvozi pod **Your Certificates**; za testiranje preklica uporabi svež CRL ali testni račun z `aktiven = 0`.

### 3.4 Android (emulator / testna naprava)
- Za razvojno/testno gradnjo dodaj `ca.crt` v `network_security_config.xml` pod `<trust-anchors>` (za testni `domain-config`), brez `cleartextTrafficPermitted="true"` za produkcijske domene.
- Preveri, da ima strežniški certifikat v SAN zapisan ustrezen naslov (`localhost` / razvojni IP oziroma domeno).

## 4. Hitri varnostni in funkcionalni preizkus
- Neprijavljen dostop na zaščiteno pot -> preusmeritev na prijavo (`302`) oz. `401` JSON za API.
- Napačna vloga -> `403` brez razkrivanja notranjih podatkov.
- Osebje brez veljavnega/aktivnega certifikata v tabeli `certifikat` -> zavrnjena prijava.
- Deaktiviran račun (`aktiven = 0`) -> takojšnja odjava ob naslednji zahtevi.
