<?php
/**
 * Kartu ringkas statistik.
 *
 * @var string $label
 * @var string $nilai
 * @var string $ket
 */
?>
<div class="col-6 col-md-4 col-xl">
    <div class="card h-100 shadow-sm">
        <div class="card-body py-2">
            <div class="small text-muted"><?= e($label) ?></div>
            <div class="fs-4 fw-semibold"><?= e($nilai) ?></div>
            <?php if (($ket ?? '') !== ''): ?><div class="small text-muted"><?= e($ket) ?></div><?php endif; ?>
        </div>
    </div>
</div>
