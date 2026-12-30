# EP Fitnes za Android

## Zagon z XAMPP na Windows

1. Zaženi Apache. Preveri, ali katalog vrne JSON na naslovu [lokalnega API-ja](https://localhost/netbeans/EP_project/public/api/artikli.php).
2. V Android Studiu odpri mapo `android`, počakaj na Gradle Sync in zaženi emulator.
3. V PowerShellu poveži vrata emulatorja z Apachem. Uporabi pot do svojega Android SDK-ja, če se razlikuje od spodnje.

   ```powershell
   & "$env:LOCALAPPDATA\Android\Sdk\platform-tools\adb.exe" reverse tcp:8443 tcp:443
   ```

4. V Android Studiu izberi emulator in klikni **Run**. Če po ponovnem zagonu emulatorja povezava izgine, še enkrat izvedi ukaz `reverse`.

Aplikacija kliče `https://localhost:8443/netbeans/EP_project/public/`. `adb reverse` pošlje zahtevo z emulatorja na vrata 443 računalnika. Ime `localhost` je v strežniškem certifikatu. Android za to ime zaupa šolski CA iz projekta.

Če imaš projekt na drugi poti ali uporabljaš oddaljeni strežnik, nastavi `epApiBaseUrl` v svojem `~/.gradle/gradle.properties` in znova zgradi aplikacijo. Naslov mora biti HTTPS, ujemati se mora z imenom v certifikatu in končati z `/`.

## Preizkus

- **C6.** Odpri artikel iz kataloga. Preveri naziv, ceno, kategorijo in opis ter se vrni v katalog.
- **A3.** Odpri artikel z več slikami, na primer nahrbtnik Crown Summit iz skupne razvojne baze. Preklopi na naslednjo sliko in nazaj. Pri lastni bazi lahko slike dodaš v prodajalčevem obrazcu.
- **A6.** V katalogu odpri **Moji nakupi** in se prijavi s potrjenim računom stranke. Odpri naročilo in preveri količine, cene ob nakupu in končni znesek. Za preizkus oddaj naročilo v spletni trgovini prek istega računa. Račun brez naročil prikaže prazen seznam.

Za katalog in slike je dovolj dostop do javnega API-ja. Za nakupe aplikacija uporablja sejo stranke, ki ostane v pomnilniku aplikacije do odjave ali zaprtja procesa. Strežnik poišče naročila po prijavljenem računu.
