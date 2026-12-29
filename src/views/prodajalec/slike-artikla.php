<fieldset class="seller-images">
    <legend>Slike artikla</legend>

    <?php foreach ($slike as $indeks => $slika): ?>
        <?php $idSlike = (int) $slika['id_slike']; ?>
        <div class="seller-image">
            <img src="slika.php?id=<?= $idSlike ?>" alt="Slika <?= $indeks + 1 ?>" loading="lazy">
            <div class="seller-image-fields">
                <p>Slika <?= $indeks + 1 ?><?= $indeks === 0 ? ' (glavna)' : '' ?></p>
                <div class="form-group">
                    <label for="zamenjaj-<?= $idSlike ?>">Zamenjaj sliko <?= $indeks + 1 ?></label>
                    <input type="file" id="zamenjaj-<?= $idSlike ?>" name="zamenjaj_sliko[<?= $idSlike ?>]" accept="<?= e(implode(',', TIPI_SLIK)) ?>">
                </div>
                <label class="show-password">
                    <input type="checkbox" name="odstrani_slike[]" value="<?= $idSlike ?>"<?= in_array($idSlike, $odstrani, true) ? ' checked' : '' ?>>
                    Odstrani sliko <?= $indeks + 1 ?>
                </label>
            </div>
        </div>
    <?php endforeach; ?>

    <?php if (count($slike) > 1): ?>
        <div class="form-group">
            <label for="glavna-slika">Glavna slika</label>
            <select id="glavna-slika" name="glavna_slika">
                <option value="0">Samodejno</option>
                <?php foreach ($slike as $indeks => $slika): ?>
                    <?php $idSlike = (int) $slika['id_slike']; ?>
                    <option value="<?= $idSlike ?>"<?= $glavnaSlika === $idSlike ? ' selected' : '' ?>>
                        Slika <?= $indeks + 1 ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>

    <div class="form-group">
        <label for="nove-slike">Dodaj slike</label>
        <input type="file" id="nove-slike" name="nove_slike[]" accept="<?= e(implode(',', TIPI_SLIK)) ?>" multiple aria-describedby="omejitve-slik">
        <p id="omejitve-slik" class="seller-image-hint">JPG, PNG, WebP ali GIF. Največ <?= NAJVEC_SLIK_ARTIKLA ?> slik na artikel, 2 MB na sliko in 6 MB na shranjevanje.</p>
    </div>

    <?php if (count($slike) > 0): ?>
        <p class="seller-image-hint">Pri samodejni izbiri se ohrani trenutna glavna slika, dokler je ne odstranite.</p>
    <?php endif; ?>
</fieldset>
