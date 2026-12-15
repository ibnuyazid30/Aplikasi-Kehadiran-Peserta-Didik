<?php
/**
 * @var \App\Core\Paginator $paginator
 * @var string $path   path halaman (tanpa query)
 * @var array  $query  query string yang dipertahankan
 */
if ($paginator->pages <= 1) {
    echo '<div class="small text-muted">Menampilkan ' . (int) $paginator->total . ' data.</div>';
    return;
}
$awal = max(1, $paginator->page - 2);
$akhir = min($paginator->pages, $paginator->page + 2);
$link = static fn (int $p) => url($path, array_merge($query, ['page' => $p]));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="small text-muted">
        Menampilkan <?= (int) $paginator->nomorAwal() ?>&ndash;<?= (int) $paginator->nomorAkhir() ?> dari <?= (int) $paginator->total ?> data
    </div>
    <nav aria-label="Navigasi halaman">
        <ul class="pagination pagination-sm mb-0">
            <li class="page-item<?= $paginator->page <= 1 ? ' disabled' : '' ?>">
                <a class="page-link" href="<?= e($link($paginator->page - 1)) ?>">&laquo;</a>
            </li>
            <?php for ($p = $awal; $p <= $akhir; $p++): ?>
                <li class="page-item<?= $p === $paginator->page ? ' active' : '' ?>">
                    <a class="page-link" href="<?= e($link($p)) ?>"><?= $p ?></a>
                </li>
            <?php endfor; ?>
            <li class="page-item<?= $paginator->page >= $paginator->pages ? ' disabled' : '' ?>">
                <a class="page-link" href="<?= e($link($paginator->page + 1)) ?>">&raquo;</a>
            </li>
        </ul>
    </nav>
</div>
