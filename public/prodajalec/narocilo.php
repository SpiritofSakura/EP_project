<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/helpers/prodajalec.php';
require_once __DIR__ . '/../../src/models/narocila.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    auth_deny_access(400, 'Neveljavna številka naročila.');
}

$narocilo = podatki_narocila($pdo, $id);
if (!$narocilo) {
    auth_deny_access(404, 'Naročilo ne obstaja.');
}

if ($narocilo['skupaj'] === null) {
    auth_deny_access(409, 'Naročilo nima postavk in ga ni mogoče obdelati.');
}

$napaka = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $novStatus = (string) filter_input(INPUT_POST, 'status');
    if (spremeni_status_narocila($pdo, $id, $novStatus)) {
        $_SESSION['obvestilo_narocila'][$id] = 'Naročilo je ' . $novStatus . '.';
        header('Location: narocilo.php?id=' . $id, true, 303);
        exit;
    }

    http_response_code(409);
    $napaka = 'Sprememba ni mogoča. Preverite trenutno stanje naročila.';
    $narocilo = podatki_narocila($pdo, $id);
    if (!$narocilo) {
        auth_deny_access(404, 'Naročilo ne obstaja več.');
    }
}

$postavke = postavke_narocila($pdo, $id);
$obvestilo = $_SESSION['obvestilo_narocila'][$id] ?? '';
unset($_SESSION['obvestilo_narocila'][$id]);
$status = $narocilo['status'];

$pageTitle = 'Naročilo #' . $id;
require __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="seller-catalog" id="obdelava-narocila" tabindex="-1" data-osvezi>
    <p class="product-back">
        <a href="narocila.php?status=<?= e($status) ?>">&larr; Nazaj na naročila</a>
    </p>
    <div class="cart-header">
        <h1><?= e($pageTitle) ?></h1>
        <span class="seller-status"><?= e(ucfirst($status)) ?></span>
    </div>
    <?php if ($napaka): ?>
        <p class="auth-error" role="alert"><?= e($napaka) ?></p>
    <?php elseif ($obvestilo): ?>
        <p class="auth-success" role="status"><?= e($obvestilo) ?></p>
    <?php endif; ?>

    <div class="seller-order-info">
        <p><strong>Stranka</strong> <?= e($narocilo['ime'] . ' ' . $narocilo['priimek']) ?> (<?= e($narocilo['email']) ?>)</p>
        <p><strong>Datum oddaje</strong> <?= date('d. m. Y H:i', strtotime($narocilo['datum'])) ?></p>
    </div>

    <div class="cart-table-wrap">
        <table class="cart-table">
            <thead>
                <tr>
                    <th>Artikel</th>
                    <th>Količina</th>
                    <th>Cena ob nakupu</th>
                    <th>Znesek</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($postavke as $postavka): ?>
                    <tr>
                        <td><?= e($postavka['naziv']) ?></td>
                        <td><?= (int) $postavka['kolicina'] ?></td>
                        <td class="seller-price"><?= cena_v_evrih($postavka['cena_ob_nakupu']) ?></td>
                        <td class="seller-price"><?= cena_v_evrih($postavka['znesek']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="cart-summary">
        <strong class="cart-total">Skupaj <?= cena_v_evrih($narocilo['skupaj']) ?></strong>
        <?php if ($status === 'neobdelano' || $status === 'potrjeno'): ?>
            <form method="post" class="seller-order-actions" data-ajax>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <?php if ($status === 'neobdelano'): ?>
                    <button class="btn-details" name="status" value="potrjeno">Potrdi naročilo</button>
                    <button class="btn-link-danger" name="status" value="preklicano"
                            onclick="return confirm('Želite preklicati naročilo?')">Prekliči naročilo</button>
                <?php else: ?>
                    <button class="btn-link-danger" name="status" value="stornirano"
                            onclick="return confirm('Želite stornirati potrjeno naročilo?')">Storniraj naročilo</button>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../../src/views/layout/footer.php'; ?>
