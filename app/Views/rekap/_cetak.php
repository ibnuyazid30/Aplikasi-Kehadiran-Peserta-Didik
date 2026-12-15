<?php
/**
 * Tombol cetak PDF dengan pilihan kertas (GET, membuka tab baru).
 *
 * @var string $path   path PDF
 * @var array  $query  filter yang dipakai
 * @var string $kertas
 */

use App\Services\PdfService;
?>
<form method="get" action="<?= e(url($path)) ?>" target="_blank" class="d-flex flex-wrap align-items-center gap-2">
    <?php foreach ($query as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string) $v) ?>"><?php endforeach; ?>
    <label for="kertas" class="small text-muted">Kertas</label>
    <select id="kertas" name="kertas" class="form-select form-select-sm w-auto">
        <?php foreach (PdfService::KERTAS as $k => $label): ?>
            <option value="<?= e($k) ?>"<?= selected($kertas, $k) ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-sm btn-danger">Cetak PDF</button>
</form>
