<?php
$pageTitle = $pageTitle ?? 'TMG power - EP Ftines';

if (!isset($baseUrl)) {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $publicPos = strpos($scriptName, '/public/');
    $baseUrl = ($publicPos !== false) ? substr($scriptName, 0, $publicPos + 7) : '';
}

if(session_status() === PHP_SESSION_NONE){
    session_start();
}

$vloga = $_SESSION['id_vloge'] ?? null; // 1=admin, 2=prodajalec, 3=stranka, null=gost
$escBaseUrl = htmlspecialchars($baseUrl,ENT_QUOTES,'UTF-8');
?>

<!DOCTYPE html>
<html lang="sl">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width", initial-scale="1.0">
        <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
        <link rel="stylesheet" href="<?= $escBaseUrl ?>/assets/css/style.css">
    </head>
    <body>
        <header class="site-header">
            <div class="header-inner">
                <a href="<?= $escBaseUrl ?>/index.php" class="logo-link" aria-label="TMG power - domača stran">
                    <img src="<?= $escBaseUrl ?>/assets/slike/TMG_logo.webp" alt="TMG power" class="logo-img">
                </a>
                
                <nav class="main-nav" aria-label="Glavna navigacija">
                    <a href="<?= $escBaseUrl ?>/index.php">Katalog</a>
                    
                    <?php if ($vloga === 3): ?>
                        <a href="<?= $escBaseUrl ?>/stranka/kosarica.php">Košarica</a>
                        <a href="<?= $escBaseUrl ?>/stranka/moja-narocila.php">Moja naročila</a>
                        <a href="<?= $escBaseUrl ?>/stranka/profil.php">Profil</a>
                        <a href="<?= $escBaseUrl ?>/auth/odjava.php" class="nav-cta">Odjava</a>
                    <?php elseif ($vloga === 2): ?>
                        <a href="<?= $escBaseUrl ?>/prodajalec/index.php">Prodajalec</a>
                        <a href="<?= $escBaseUrl ?>/auth/odjava.php" class="nav-cta">Odjava</a>
                    <?php elseif ($vloga === 1): ?>
                        <a href="<?= $escBaseUrl ?>/admin/index.php">Administrator</a>
                        <a href="<?= $escBaseUrl ?>/auth/odjava.php" class="nav-cta">Odjava</a>
                    <?php else: ?>
                        <a href="<?= $escBaseUrl ?>/auth/prijava.php">Prijava</a>
                        <a href="<?= $escBaseUrl ?>/auth/registracija.php" class="nav-cta">Registracija</a>
                    <?php endif; ?>
                </nav>
        </header>
    <main class="container">
