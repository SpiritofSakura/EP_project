<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/helpers/auth.php';

$admin = require_role(db(), [ROLE_ADMIN]);
?>
<!DOCTYPE html>
<html lang="sl">
<head><meta charset="UTF-8"><title>Admin | EP Fitnes</title></head>
<body>
    <h1>Pozdravljen, <?= e($admin['ime'] . ' ' . $admin['priimek']) ?> (Administrator)</h1>
    <p>Prijava z geslom in certifikatom X.509 je uspela.</p>
    <p><a href="../auth/odjava.php">Odjava</a></p>
</body>
</html>