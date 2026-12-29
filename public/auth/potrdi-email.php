<?php
declare(strict_types=1);
ini_set('pcre.jit', '0');

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/auth.php';
require_once __DIR__ . '/../../src/helpers/email_verification.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');

$zeton = (string) ($_GET['zeton'] ?? '');
$uspeh = false;
$napaka = '';

try {
    $rezultat = email_verification_confirm_token(db(), $zeton);
    if ($rezultat['ok']) {
        $uspeh = true;
    } else {
        $napaka = (string) ($rezultat['error'] ?? 'Potrditve e-poštnega naslova ni bilo mogoče izvesti.');
    }
} catch (PDOException $e) {
    error_log('Napaka pri potrditvi e-pošte: ' . $e->getMessage());
    $napaka = 'Potrditve trenutno ni mogoče izvesti. Poskusite znova pozneje.';
}

$pageTitle = 'Potrditev e-pošte – TMG power';
require_once __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="auth-page">
    <div class="auth-card">
        <h1>Potrditev e-pošte</h1>

        <?php if ($uspeh): ?>
            <div class="auth-success">
                <p>Vaš e-poštni naslov je uspešno potrjen. Zdaj se lahko prijavite v svoj račun.</p>
                <a href="prijava.php" class="btn-details btn-submit">Naprej na prijavo</a>
            </div>
        <?php else: ?>
            <p class="form-error" role="alert"><?= e($napaka) ?></p>
            <p class="auth-footer-link" style="margin-top: 1rem;">
                <a href="ponovno-poslji-potrditev.php">Pošlji novo potrditveno povezavo</a> ·
                <a href="prijava.php">Prijava</a>
            </p>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/../../src/views/layout/footer.php'; ?>
