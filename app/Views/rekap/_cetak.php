<?php
/**
 * Tombol cetak PDF dengan pilihan kertas & orientasi (GET, membuka tab baru).
 *
 * @var string $path      path PDF
 * @var array  $query     filter yang dipakai
 * @var string $kertas
 * @var string $orientasi orientasi bawaan cetakan ini
 */

use App\Core\View;
?>
<form method="get" action="<?= e(url($path)) ?>" target="_blank" class="d-flex flex-wrap align-items-center gap-2">
    <?php foreach ($query as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string) $v) ?>"><?php endforeach; ?>
    <?= View::partial('partials/pilih_kertas', ['id' => 'cetak', 'kertas' => $kertas, 'orientasi' => $orientasi]) ?>
    <button class="btn btn-sm btn-danger">Cetak PDF</button>
</form>
