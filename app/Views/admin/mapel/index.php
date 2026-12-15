<?php
/** @var list<array> $mapel */
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0">Data Mata Pelajaran</h1>
    <div class="d-flex gap-2">
        <a href="<?= e(url('/admin/import', ['jenis' => 'mapel'])) ?>" class="btn btn-outline-secondary btn-sm">Import CSV</a>
        <a href="<?= e(url('/admin/mapel/tambah')) ?>" class="btn btn-primary btn-sm">+ Tambah Mapel</a>
    </div>
</div>
<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
            <tr><th style="width:3rem">No</th><th>Kode</th><th>Nama</th><th class="text-center">Jumlah Guru</th><th class="text-end">Aksi</th></tr>
            </thead>
            <tbody>
            <?php if ($mapel === []): ?>
                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada mata pelajaran.</td></tr>
            <?php endif; ?>
            <?php foreach ($mapel as $i => $m): ?>
                <tr>
                    <td><?= $i + 1 ?></td>
                    <td><code><?= e($m['kode']) ?></code></td>
                    <td><?= e($m['nama']) ?></td>
                    <td class="text-center"><?= (int) $m['jumlah_guru'] ?></td>
                    <td class="text-end text-nowrap">
                        <a href="<?= e(url('/admin/mapel/' . (int) $m['id'] . '/ubah')) ?>" class="btn btn-outline-secondary btn-sm">Ubah</a>
                        <form method="post" action="<?= e(url('/admin/mapel/' . (int) $m['id'] . '/hapus')) ?>" class="d-inline"
                              data-confirm="Hapus mata pelajaran <?= e($m['nama']) ?>?">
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
