<div class="form-row">
    <div class="form-group">
        <label for="ime">Ime</label>
        <input id="ime" name="ime" value="<?= e($ime) ?>" maxlength="50" required>
    </div>
    <div class="form-group">
        <label for="priimek">Priimek</label>
        <input id="priimek" name="priimek" value="<?= e($priimek) ?>" maxlength="50" required>
    </div>
</div>
<div class="form-group">
    <label for="email">E-pošta</label>
    <input id="email" name="email" type="email" value="<?= e($email) ?>" maxlength="255" required>
</div>
