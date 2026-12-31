<?php
declare(strict_types=1);

function poslji_json(array $podatki, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    // Ob naslednjem klicu naj aplikacija dobi trenutno stanje kataloga.
    header('Cache-Control: no-store');
    echo json_encode($podatki, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function zahtevaj_get(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        header('Allow: GET');
        poslji_json(['napaka' => 'Dovoljena je samo metoda GET.'], 405);
    }
}

function zahtevaj_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        poslji_json(['napaka' => 'Dovoljena je samo metoda POST.'], 405);
    }
}

function preberi_json_telo(): array
{
    $surovo = file_get_contents('php://input');
    if ($surovo === false || trim($surovo) === '') {
        return [];
    }

    $podatki = json_decode($surovo, true);
    if (!is_array($podatki)) {
        poslji_json(['napaka' => 'Neveljavna JSON zahteva.'], 400);
    }

    return $podatki;
}

function artikel_za_api(object $artikel): array
{
    return [
        'id_artikla' => (int) $artikel->id_artikla,
        'naziv' => $artikel->naziv,
        'cena' => (string) $artikel->cena,
        'kategorija' => $artikel->kategorija_naziv,
        'id_slike' => $artikel->id_slike === null ? null : (int) $artikel->id_slike,
    ];
}

function uporabnik_za_api(array $user): array
{
    return [
        'id_uporabnika' => (int) $user['id_uporabnika'],
        'ime' => (string) $user['ime'],
        'priimek' => (string) $user['priimek'],
        'email' => (string) $user['email'],
        'id_vloge' => (int) $user['id_vloge'],
    ];
}
