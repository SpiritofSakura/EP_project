<?php
declare(strict_types=1);

const TIPI_SLIK = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
const NAJVEC_BAJTOV_SLIKE = 2 * 1024 * 1024;
const NAJVEC_BAJTOV_NALAGANJA = 6 * 1024 * 1024;

function preberi_nalozene_slike(array $datoteke, int &$skupaj): array
{
    $napakeNalaganja = $datoteke['error'] ?? [];
    if (!is_array($napakeNalaganja)) {
        throw new InvalidArgumentException('Neveljaven obrazec za slike.');
    }

    $slike = [];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    foreach ($napakeNalaganja as $kljuc => $napaka) {
        if ($napaka === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($napaka === UPLOAD_ERR_INI_SIZE || $napaka === UPLOAD_ERR_FORM_SIZE) {
            throw new InvalidArgumentException('Ena od slik presega omejitev velikosti.');
        }
        if ($napaka !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Ene od slik ni bilo mogoče naložiti.');
        }

        $pot = $datoteke['tmp_name'][$kljuc] ?? '';
        $velikost = $datoteke['size'][$kljuc] ?? 0;
        if (!is_string($pot) || !is_uploaded_file($pot) || $velikost <= 0 || $velikost > NAJVEC_BAJTOV_SLIKE) {
            throw new InvalidArgumentException('Vsaka slika mora imeti največ 2 MB in ne sme biti prazna.');
        }
        $skupaj += $velikost;
        if ($skupaj > NAJVEC_BAJTOV_NALAGANJA) {
            throw new InvalidArgumentException('V enem koraku lahko naložite skupaj največ 6 MB slik.');
        }

        // Tip preverimo iz vsebine datoteke. Imena in tipa iz obrazca ne uporabljamo.
        $tip = $finfo->file($pot);
        $mere = @getimagesize($pot);
        if (!in_array($tip, TIPI_SLIK, true) || !$mere || $mere['mime'] !== $tip || $mere[0] < 1 || $mere[1] < 1) {
            throw new InvalidArgumentException('Naložite veljavno sliko JPG, PNG, WebP ali GIF.');
        }
        if ($mere[0] > 6000 || $mere[1] > 6000 || $mere[0] * $mere[1] > 16000000) {
            throw new InvalidArgumentException('Slika ima lahko največ 6000 pik na stranico in 16 milijonov pik skupaj.');
        }

        $podatki = file_get_contents($pot);
        if ($podatki === false || strlen($podatki) !== $velikost) {
            throw new InvalidArgumentException('Ene od slik ni bilo mogoče prebrati.');
        }
        $slike[$kljuc] = ['podatki' => $podatki, 'mime_tip' => $tip];
    }

    return $slike;
}

function prikazi_sliko(?array $slika): void
{
    // Pri zamenjavi slike njen ID ostane isti.
    header('Cache-Control: no-store');
    if ($slika === null || !in_array($slika['mime_tip'], TIPI_SLIK, true)) {
        http_response_code(404);
        return;
    }

    header('Content-Type: ' . $slika['mime_tip']);
    header('X-Content-Type-Options: nosniff');
    echo $slika['podatki'];
}
