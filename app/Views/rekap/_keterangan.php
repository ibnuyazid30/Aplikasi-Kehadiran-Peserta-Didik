<?php
/**
 * Keterangan kode status.
 *
 * @var list<string> $kode
 * @var bool $pdf
 */

use App\Services\RekapService;
?>
<div class="<?= $pdf ? 'keterangan' : 'small text-muted mt-2' ?>">
    <strong>Keterangan:</strong>
    <?php foreach ($kode as $k): ?>
        <span class="<?= $pdf ? '' : 'me-3' ?>"><strong><?= e($k) ?></strong> = <?= e(RekapService::KETERANGAN[$k]) ?><?= $pdf ? ';&nbsp; ' : '' ?></span>
    <?php endforeach; ?>
    <?php foreach ($tambahan ?? [] as $t): ?><span class="<?= $pdf ? '' : 'me-3' ?>"><?= $t ?><?= $pdf ? ';&nbsp; ' : '' ?></span><?php endforeach; ?>
</div>
