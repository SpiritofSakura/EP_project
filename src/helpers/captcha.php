<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

const CAPTCHA_LENGTH = 6;
const CAPTCHA_TTL_SECONDS = 600; // 10 minut
const CAPTCHA_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

function captcha_generate(): string
{
    auth_start_session();

    $alphabetLen = strlen(CAPTCHA_ALPHABET);
    $code = '';
    for ($i = 0; $i < CAPTCHA_LENGTH; $i++) {
        $code .= CAPTCHA_ALPHABET[random_int(0, $alphabetLen - 1)];
    }

    $_SESSION['captcha_code'] = $code;
    $_SESSION['captcha_expires'] = time() + CAPTCHA_TTL_SECONDS;

    return $code;
}

function captcha_verify(string $input): bool
{
    auth_start_session();

    $expected = $_SESSION['captcha_code'] ?? null;
    $expires = (int) ($_SESSION['captcha_expires'] ?? 0);

    // Enkratna uporaba: kodo vedno takoj pobrišemo iz seje
    unset($_SESSION['captcha_code'], $_SESSION['captcha_expires']);

    if (!is_string($expected) || $expected === '' || time() > $expires) {
        return false;
    }

    $normalized = strtoupper(str_replace([' ', "\t", "\r", "\n"], '', trim($input)));
    if ($normalized === '' || strlen($normalized) !== strlen($expected)) {
        return false;
    }

    return hash_equals($expected, $normalized);
}

function captcha_render_svg(string $code): string
{
    $width = 220;
    $height = 64;
    $elements = [];

    $elements[] = sprintf(
        '<rect width="%d" height="%d" rx="8" fill="#f1f5f9" stroke="#cbd5e1" stroke-width="1"/>',
        $width,
        $height
    );

    $lineColors = ['#94a3b8', '#cbd5e1', '#64748b'];
    for ($i = 0; $i < 7; $i++) {
        $elements[] = sprintf(
            '<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="%s" stroke-width="1.5" opacity="%s"/>',
            random_int(0, $width),
            random_int(0, $height),
            random_int(0, $width),
            random_int(0, $height),
            $lineColors[random_int(0, count($lineColors) - 1)],
            number_format(random_int(30, 65) / 100, 2, '.', '')
        );
    }

    for ($i = 0; $i < 24; $i++) {
        $elements[] = sprintf(
            '<circle cx="%d" cy="%d" r="%s" fill="#94a3b8" opacity="0.45"/>',
            random_int(6, $width - 6),
            random_int(6, $height - 6),
            number_format(random_int(10, 22) / 10, 1, '.', '')
        );
    }

    $textColors = ['#0f172a', '#1e293b', '#1d4ed8', '#0f766e', '#7c2d12'];
    $len = strlen($code);
    $step = (int) floor(($width - 28) / max(1, $len));

    for ($i = 0; $i < $len; $i++) {
        $x = 22 + ($i * $step) + random_int(-3, 3);
        $y = random_int(38, 48);
        $angle = random_int(-18, 18);
        $fontSize = random_int(26, 32);
        $color = $textColors[random_int(0, count($textColors) - 1)];

        $elements[] = sprintf(
            '<text x="%d" y="%d" font-family="monospace, sans-serif" font-size="%d" font-weight="700" fill="%s" transform="rotate(%d %d %d)">%s</text>',
            $x,
            $y,
            $fontSize,
            $color,
            $angle,
            $x,
            $y,
            htmlspecialchars($code[$i], ENT_XML1 | ENT_QUOTES, 'UTF-8')
        );
    }

    return sprintf(
        '<?xml version="1.0" encoding="UTF-8"?><svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d">%s</svg>',
        $width,
        $height,
        $width,
        $height,
        implode('', $elements)
    );
}
