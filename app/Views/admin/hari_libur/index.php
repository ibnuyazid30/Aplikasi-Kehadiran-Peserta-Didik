<?php
/**
 * @var int $tahun
 * @var list<int> $tahunList
 * @var list<array> $libur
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
