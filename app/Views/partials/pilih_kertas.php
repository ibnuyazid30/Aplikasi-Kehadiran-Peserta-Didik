<?php
/**
 * Pilihan kertas (A4/F4) dan orientasi (portrait/landscape) untuk tombol cetak PDF.
 *
 * @var string  $id        awalan id elemen (unik per halaman)
 * @var ?string $kertas    kertas terpilih (bawaan A4)
 * @var string  $orientasi orientasi terpilih = bawaan cetakan ini
 */

use App\Services\PdfService;

$kertas ??= 'A4';
?>
<label for="<?= e($id) ?>-kertas" class="small text-muted">Kertas</label>
<select id="<?= e($id) ?>-kertas" name="kertas" class="form-select form-select-sm w-auto">
    <?php foreach (PdfService::KERTAS as $k => $label): ?>
        <option value="<?= e($k) ?>"<?= selected($kertas, $k) ?>><?= e($label) ?></option>
    <?php endforeach; ?>
</select>
<label for="<?= e($id) ?>-orientasi" class="small text-muted">Orientasi</label>
<select id="<?= e($id) ?>-orientasi" name="orientasi" class="form-select form-select-sm w-auto"
        <?= $orientasi === 'landscape' ? 'data-saran-orientasi="landscape"' : '' ?>>
    <?php foreach (PdfService::ORIENTASI as $k => $label): ?>
        <option value="<?= e($k) ?>"<?= selected($orientasi, $k) ?>><?= e($label) ?></option>
    <?php endforeach; ?>
</select>
<?php if ($orientasi === 'landscape'): ?>
    <span class="small text-warning-emphasis d-none" data-catatan-orientasi>Tabel ini disarankan landscape.</span>
<?php endif; ?>
