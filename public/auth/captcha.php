<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/helpers/captcha.php';

$code = captcha_generate();

header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');

echo captcha_render_svg($code);
