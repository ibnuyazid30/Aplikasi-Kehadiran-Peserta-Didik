<?php
/**
 * @var int $tahun
 * @var list<int> $tahunList
 * @var list<array> $libur
 * @var bool $pratinjau  ada pratinjau ambil/import yang belum disimpan
 */

use App\Models\Semester;

$errors = form_errors();
?>
<h1 class="h4 mb-3">Hari Libur</h1>
<div class="row g-3">
    <div class="col-12 col-lg-4 order-lg-2">
        <div class="card shadow-sm">
            <div class="card-header fw-semibold">Tambah Hari Libur</div>
            <div class="card-body">
                <form method="post" action="<?= e(url('/admin/hari-libur')) ?>" novalidate data-form-wajib>
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="tanggal" class="form-label">Tanggal <span class="text-danger">*</span></label>
                        <input type="date" id="tanggal" name="tanggal" required
                               class="form-control<?= invalid($errors, 'tanggal') ?>" value="<?= e(old('tanggal')) ?>">
                        <?= feedback($errors, 'tanggal') ?>
                    </div>
                    <div class="mb-3">
                        <label for="keterangan" class="form-label">Keterangan <span class="text-danger">*</span></label>
                        <input type="text" id="keterangan" name="keterangan" maxlength="150" required placeholder="mis. Libur Hari Raya"
                               class="form-control<?= invalid($errors, 'keterangan') ?>" value="<?= e(old('keterangan')) ?>">
                        <?= feedback($errors, 'keterangan') ?>
                    </div>
                    <button class="btn btn-primary w-100">Tambah</button>
                    <p class="small text-muted mt-2 mb-0">Pada hari libur tidak ada input kehadiran dan tanggal tersebut tidak dihitung sebagai hari efektif.</p>
                </form>
            </div>
        </div>
        <?php $ini = (int) now()->format('Y'); ?>
        <div class="card shadow-sm mt-3">
            <div class="card-header fw-semibold">Ambil Libur Nasional</div>
            <div class="card-body">
                <?php if ($pratinjau): ?>
                    <div class="alert alert-warning py-2 small">Ada pratinjau yang belum disimpan. <a href="<?= e(url('/admin/hari-libur/pratinjau')) ?>" class="alert-link">Buka pratinjau</a>.</div>
                <?php endif; ?>
                <form method="post" action="<?= e(url('/admin/hari-libur/ambil')) ?>" class="d-flex gap-2 mb-2">
                    <?= csrf_field() ?>
                    <label for="tahun-ambil" class="visually-hidden">Tahun</label>
                    <select id="tahun-ambil" name="tahun" class="form-select w-auto">
                        <?php for ($t = $ini - 1; $t <= $ini + 2; $t++): ?>
                            <option value="<?= $t ?>"<?= selected($t, $tahun >= $ini - 1 && $tahun <= $ini + 2 ? $tahun : $ini) ?>><?= $t ?></option>
                        <?php endfor; ?>
                    </select>
                    <button class="btn btn-outline-primary flex-grow-1">Ambil Libur Nasional</button>
                </form>
                <p class="small text-muted">Libur nasional dan cuti bersama diambil dari kalender publik Google (Hari libur di Indonesia); server perlu terhubung ke internet. Tanggal ditampilkan dulu di pratinjau untuk dicentang, tidak langsung disimpan.</p>
                <hr>
                <form method="post" action="<?= e(url('/admin/hari-libur/import')) ?>" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <label for="file-libur" class="form-label">Import CSV</label>
                    <input type="file" id="file-libur" name="file" accept=".csv,text/csv" class="form-control mb-2" required>
                    <button class="btn btn-outline-secondary w-100">Upload &amp; Pratinjau</button>
                </form>
                <p class="small text-muted mt-2 mb-0">Kolom <code>tanggal; keterangan</code>, tanggal <code>YYYY-MM-DD</code> atau <code>DD/MM/YYYY</code>. Cocok untuk libur khusus sekolah atau bila server tanpa internet.
                    <a href="<?= e(url('/templates/template_hari_libur.csv')) ?>">Unduh template CSV</a>.</p>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-8 order-lg-1">
        <form method="get" action="<?= e(url('/admin/hari-libur')) ?>" class="d-flex align-items-center gap-2 mb-2">
            <label for="tahun" class="small text-muted">Tahun</label>
            <select id="tahun" name="tahun" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                <?php foreach ($tahunList as $t): ?>
                    <option value="<?= (int) $t ?>"<?= selected($t, $tahun) ?>><?= (int) $t ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button class="btn btn-sm btn-outline-secondary">Tampilkan</button></noscript>
        </form>
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light"><tr><th style="width:3rem">No</th><th>Tanggal</th><th>Keterangan</th><th class="text-end">Aksi</th></tr></thead>
                    <tbody>
                    <?php if ($libur === []): ?>
                        <tr><td colspan="4" class="text-center text-muted py-4">Belum ada hari libur di tahun <?= (int) $tahun ?>.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($libur as $i => $l): $arsip = Semester::arsipPadaTanggal($l['tanggal']); ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td class="text-nowrap"><?= e(tanggal_indo($l['tanggal'], true)) ?></td>
                            <td><?= e($l['keterangan']) ?></td>
                            <td class="text-end">
                                <?php if ($arsip === null): ?>
                                    <form method="post" action="<?= e(url('/admin/hari-libur/' . $l['tanggal'] . '/hapus')) ?>" class="d-inline"
                                          data-confirm="Hapus hari libur <?= e(tanggal_indo($l['tanggal'])) ?>?">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-outline-danger btn-sm">Hapus</button>
                                    </form>
                                <?php else: ?>
                                    <span class="badge text-bg-secondary" title="Semester <?= e(Semester::label($arsip)) ?>">Arsip</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
