<?php
/**
 * @var list<array> $guru
 * @var \App\Core\Paginator $paginator
 * @var string $q
 * @var string $status
 */
$query = array_filter(['q' => $q, 'status' => $status], static fn ($v) => $v !== '');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0">Data Guru</h1>
    <div class="d-flex gap-2">
        <a href="<?= e(url('/admin/import', ['jenis' => 'guru'])) ?>" class="btn btn-outline-secondary btn-sm">Import CSV</a>
        <a href="<?= e(url('/admin/guru/tambah')) ?>" class="btn btn-primary btn-sm">+ Tambah Guru</a>
    </div>
</div>

<form method="get" action="<?= e(url('/admin/guru')) ?>" class="row g-2 mb-3">
    <div class="col-12 col-md-6">
        <input type="search" name="q" value="<?= e($q) ?>" class="form-control form-control-sm" placeholder="Cari nama, NIP, atau username">
    </div>
    <div class="col-8 col-md-3">
        <select name="status" class="form-select form-select-sm">
            <option value="">Semua status</option>
            <option value="aktif"<?= selected($status, 'aktif') ?>>Aktif</option>
            <option value="nonaktif"<?= selected($status, 'nonaktif') ?>>Nonaktif</option>
        </select>
    </div>
    <div class="col-4 col-md-3">
        <button class="btn btn-outline-secondary btn-sm w-100">Cari</button>
    </div>
</form>

<div class="card shadow-sm mb-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
            <tr><th style="width:3rem">No</th><th>Nama</th><th>NIP</th><th>Mapel Diampu</th><th>Username</th><th>Status</th><th class="text-end">Aksi</th></tr>
            </thead>
            <tbody>
            <?php if ($guru === []): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada data guru.</td></tr>
            <?php endif; ?>
            <?php foreach ($guru as $i => $g): ?>
                <tr>
                    <td><?= $paginator->nomorAwal() + $i ?></td>
                    <td>
                        <?= e($g['nama']) ?>
                        <?php if ($g['email']): ?><div class="small text-muted"><?= e($g['email']) ?></div><?php endif; ?>
                    </td>
                    <td><?= $g['nip'] ? e($g['nip']) : '<span class="text-muted small">Honorer</span>' ?></td>
                    <td class="small"><?= e($g['mapel'] ?? '-') ?></td>
                    <td><?= $g['username'] ? '<code>' . e($g['username']) . '</code>' : '<span class="text-muted">-</span>' ?></td>
                    <td>
                        <?php if ($g['status'] === 'aktif'): ?>
                            <span class="badge text-bg-success">Aktif</span>
                        <?php else: ?>
                            <span class="badge text-bg-secondary">Nonaktif</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="<?= e(url('/admin/guru/' . (int) $g['id'] . '/ubah')) ?>" class="btn btn-outline-secondary btn-sm">Ubah</a>
                        <form method="post" action="<?= e(url('/admin/guru/' . (int) $g['id'] . '/hapus')) ?>" class="d-inline"
                              data-confirm="Hapus guru <?= e($g['nama']) ?> beserta akunnya?">
                            <?= csrf_field() ?>
                            <button class="btn btn-outline-danger btn-sm">Hapus</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?= \App\Core\View::partial('partials/pagination', ['paginator' => $paginator, 'path' => '/admin/guru', 'query' => $query]) ?>
