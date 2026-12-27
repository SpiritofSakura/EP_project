<?php
declare(strict_types=1);
ini_set('pcre.jit', '0');
require_once __DIR__ . '/../../config/db.php';

$napakaBaze = false;
$napake = [];
$uspeh = false;

$ime = '';
$priimek = '';
$email = '';
$ulica = '';
$hisnaStevilka = '';
$postnaStevilka = '';
$poste = [];

try {
    $poste = db()->query('SELECT postna_stevilka, naziv FROM posta ORDER BY postna_stevilka ASC')
                 ->fetchAll(PDO::FETCH_OBJ);
} catch (PDOException $e) {
    error_log('Napak pri branju pošt: ' . $e->getMessage());
    $napakaBaze = true;
}

if(!$napakaBaze && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $ime = trim((string) ($_POST['ime'] ?? ''));
    $priimek = trim((string) ($_POST['priimek'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $geslo = (string) ($_POST['geslo'] ?? '');
    $gesloPotrdi = (string) ($_POST['geslo_potrdi'] ?? '');
    $ulica = trim((string) ($_POST['ulica'] ?? ''));
    $hisnaStevilka = trim((string) ($_POST['hisna_stevilka'] ?? ''));
    $postnaStevilka = trim((string) ($_POST['postna_stevilka'] ?? ''));
    
    $veljavnePoste = array_map(static fn ($p): string => (string) $p->postna_stevilka,$poste);
    
    if($ime === '' || strlen($ime) > 50) $napake['ime'] = 'Vnesite ime (do 50 znakov).';
    if($priimek === '' || strlen($priimek) > 50) $napake['priimek'] = 'Vnesite priimek (do 50 znakov).';
    if(!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) $napake['email'] = 'Vnesite veljaven e-poštni naslov.';
    if(strlen($geslo) < 8) $napake['geslo'] = 'Geslo mora imeti vsaj 8 znakov.';
    if($geslo !== $gesloPotrdi) $napake['geslo_potrdi'] = 'Gesli se ne ujemata.';
    if($ulica === '' || strlen($ulica) > 100) $napake['ulica'] = 'Vnesite ulico (do 100 znakov).';
    if($hisnaStevilka === '' || strlen($hisnaStevilka) > 15) $napake['hisna_stevilka'] = 'Vnesite hišno številko (do 15 znakov).';
    if(!in_array($postnaStevilka,$veljavnePoste,true)) $napake['postna_stevilka'] = 'Izberite veljavno pošto.';
    
    if(empty($napake)) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            
            $stm = $pdo->prepare('
                INSERT INTO uporabnik (id_vloge, ime, priimek, email, geslo_hash, email_potrjen, aktiven)
                VALUES (3, :ime, :priimek, :email, :geslo_hash, 0, 1)
            ');
            $stm->execute([
                ':ime' => $ime,
                ':priimek' => $priimek,
                ':email' => $email,
                ':geslo_hash' => password_hash($geslo, PASSWORD_DEFAULT),
            ]);
            
            $stmNaslov = $pdo->prepare('
                INSERT INTO naslov_stranke (id_uporabnika, ulica, hisna_stevilka, postna_stevilka)
                VALUES (:id_uporabnika, :ulica, :hisna_stevilka, :postna_stevilka)
            ');
            $stmNaslov->execute([
                ':id_uporabnika' => (int) $pdo->lastInsertId(),
                ':ulica' => $ulica,
                ':hisna_stevilka' => $hisnaStevilka,
                ':postna_stevilka' => $postnaStevilka,
            ]);
            
            $pdo->commit();
            $uspeh = true;
        }catch (PDOException $e){
            if($pdo->inTransaction()){
                $pdo->rollBack();
            }
            
            if($e->getCode() === '23000' && (int) ($e->errorInfo[1] ?? 0) === 1062){
                $napake['email'] = 'Račun s tem e-poštnim naslovom še obstaja.';
            }else {
                error_log('Napaka pri registraciji: ' . $e->getMessage());
                $napakaBaze = true;
            }
        }
    }
}

$pageTitle = 'Registracija – TMG power';
require_once __DIR__ . '/../../src/views/layout/header.php';
?>

<section class="auth-page">
    <div class="auth-card">
        <h1>Registracija</h1>
        <p class="auth-subtitle">Ustvarite račun stranke.</p>
        
        <?php if ($napakaBaze): ?>
            <p class="empty-msg">Registracije trenutno ni mogoče izvesti. Poskusite znova pozneje.</p>
        <?php elseif ($uspeh): ?>
            <div class="auth-success">
                <p>Registracija je bila uspešna. Zdaj se lahko prijavite.</p> 
                <a href="prijava.php" class="btn-details btn-submit">Naprej na prijavo</a>
            </div>
        <?php else: ?>
            <form method="post" action="registracija.php" class="auth-form">
                <div class="form-row">
                    <div class="form-group">
                        <label for="ime">Ime</label>
                        <input type="text" id="ime" name="ime" maxlength="50" value="<?= htmlspecialchars($ime, ENT_QUOTES, 'UTF-8') ?>" required>
                        <?php if(isset($napake['ime'])): ?><span class="form-error"><?= htmlspecialchars($napake['ime'],ENT_QUOTES,'UTF-8') ?> <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label for="priimek">Priimek</label>
                        <input type="text" id="priimek" name="priimek" maxlength="50" value="<?= htmlspecialchars($priimek, ENT_QUOTES, 'UTF-8') ?>" required>
                        <?php if(isset($napake['priimek'])): ?><span class="form-error"><?= htmlspecialchars($napake['priimek'],ENT_QUOTES,'UTF-8') ?> <?php endif; ?>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="email">E-pošta</label>
                    <input type="email" id="email" name="email" maxlength="255" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" required>
                    <?php if(isset($napake['email'])): ?><span class="form-error"><?= htmlspecialchars($napake['email'],ENT_QUOTES,'UTF-8') ?> <?php endif; ?>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="geslo">Geslo</label>
                        <input type="password" id="geslo" name="geslo" minlength="8" required>
                        <?php if (isset($napake['geslo'])): ?><span class="form-error"><?= htmlspecialchars($napake['geslo'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label for="geslo_potrdi">Potrdi geslo</label>
                        <input type="password" id="geslo_potrdi" name="geslo_potrdi" minlength="8" required>
                        <?php if (isset($napake['geslo_potrdi'])): ?><span class="form-error"><?= htmlspecialchars($napake['geslo_potrdi'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                    </div>
                </div>
                <label class="show-password">
                <input type="checkbox" onclick="const t = this.checked ? 'text' : 'password'; document.getElementById('geslo').type = t; document.getElementById('geslo_potrdi').type = t;">
                    Prikaži geslo
                </label>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="ulica">Ulica</label>
                        <input type="text" id="ulica" name="ulica" maxlength="100" value="<?= htmlspecialchars($ulica, ENT_QUOTES, 'UTF-8') ?>" required>
                        <?php if (isset($napake['ulica'])): ?><span class="form-error"><?= htmlspecialchars($napake['ulica'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label for="hisna_stevilka">Hišna številka</label>
                        <input type="text" id="hisna_stevilka" name="hisna_stevilka" maxlength="15" value="<?= htmlspecialchars($hisnaStevilka, ENT_QUOTES, 'UTF-8') ?>" required>
                        <?php if (isset($napake['hisna_stevilka'])): ?><span class="form-error"><?= htmlspecialchars($napake['hisna_stevilka'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                    </div>
                </div>
                <div class="form-group">
                    <label for="postna_stevilka">Pošta</label>
                    <select id="postna_stevilka" name="postna_stevilka" required>
                        <option value="">Izberite pošto</option>
                        <?php foreach ($poste as $p): $st = (string) $p->postna_stevilka; ?>
                            <option value="<?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?>"> <?=$postnaStevilka === $st ? 'selected' : '' ?>
                                    <?= htmlspecialchars($st . ' ' . (string) $p->naziv, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($napake['postna_stevilka'])): ?><span class="form-error"><?= htmlspecialchars($napake['postna_stevilka'], ENT_QUOTES, 'UTF-8')?></span><?php endif; ?>
                </div>
                
                <button type="submit" class="btn-details btn-submit">Registriraj se</button>
            </form>
            
            <p class="auth-footer-link">Že imate račun? <a href="prijava.php">Prijavite se</a></p>
        <?php endif; ?>    
    </div>
</section>

<?php require_once __DIR__ . '/../../src/views/layout/footer.php'; ?>

