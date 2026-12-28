<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/helpers/prodajalec.php';
require_once __DIR__ . '/../../src/helpers/users.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $stanje = filter_input(INPUT_POST, 'aktiven');
    if (!$id || $id < 1 || !in_array($stanje, ['0', '1'], true)) {
        auth_deny_access(400, 'Neveljavna stranka ali stanje.');
    }

    // Skupna funkcija preveri, ali sme prodajalec urejati izbrani račun.
    $rezultat = user_staff_set_active($pdo, $prodajalec, $id, $stanje === '1');
    if (!$rezultat['ok']) {
        auth_deny_access(403, $rezultat['error']);
    }

    $_SESSION['obvestilo_stranke'] = $stanje === '1' ? 'Račun je aktiviran.' : 'Račun je deaktiviran.';
    header('Location: stranke.php', true, 303);
    exit;
}

$rezultat = user_staff_list($pdo, $prodajalec, ROLE_STRANKA);
if (!$rezultat['ok']) {
    auth_deny_access(403, $rezultat['error']);
}
$stranke = $rezultat['users'];
$obvestilo = $_SESSION['obvestilo_stranke'] ?? '';
unset($_SESSION['obvestilo_stranke']);

$pageTitle = 'Stranke – TMG power';
require __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="seller-catalog" id="stranke-prodajalca" tabindex="-1" data-osvezi>
    <div class="cart-header">
        <h1>Stranke</h1>
        <a class="btn-details" href="stranka.php">Dodaj stranko</a>
    </div>
    <?php if ($obvestilo): ?>
        <p class="auth-success" role="status"><?= e($obvestilo) ?></p>
    <?php endif; ?>

    <?php if (!$stranke): ?>
        <p class="empty-msg">V bazi še ni strank.</p>
    <?php else: ?>
        <div class="cart-table-wrap">
            <table class="cart-table">
                <thead>
                    <tr>
                        <th>Ime in priimek</th>
                        <th>E-pošta</th>
                        <th>Račun</th>
                        <th>Dejanja</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($stranke as $stranka): ?>
                        <?php $aktiven = (bool) $stranka['aktiven']; ?>
                        <tr>
                            <td><?= e($stranka['ime'] . ' ' . $stranka['priimek']) ?></td>
                            <td><?= e($stranka['email']) ?></td>
                            <td>
                                <span class="seller-status<?= $aktiven ? ' seller-status-active' : '' ?>">
                                    <?= $aktiven ? 'Aktiven' : 'Neaktiven' ?>
                                </span>
                            </td>
                            <td>
                                <div class="seller-actions">
                                    <a href="stranka.php?id=<?= (int) $stranka['id_uporabnika'] ?>">Podrobnosti in urejanje</a>
                                    <form method="post" data-ajax>
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="id" value="<?= (int) $stranka['id_uporabnika'] ?>">
                                        <button id="racun-<?= (int) $stranka['id_uporabnika'] ?>" name="aktiven" value="<?= $aktiven ? '0' : '1' ?>">
                                            <?= $aktiven ? 'Deaktiviraj' : 'Aktiviraj' ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../../src/views/layout/footer.php'; ?>
