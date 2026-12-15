<?php
/**
 * @var ?array $semRow   null = semester baru
 * @var ?array $aktif
 * @var ?array $usulan   isian awal tahun ajaran & semester (semester baru saja)
 * @var string $title
 */

use App\Models\Semester;

$errors = form_errors();
$baru = $semRow === null;
$hanyaTanggal = !$baru && $semRow['status'] === 'aktif';
$aksi = $baru ? '/admin/semester' : '/admin/semester/' . (int) $semRow['id'];
$ta = (string) old('tahun_ajaran', $semRow['tahun_ajaran'] ?? ($usulan['tahun_ajaran'] ?? ''));
$sm = (string) old('semester', $semRow['semester'] ?? ($usulan['semester'] ?? ''));
?>
<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-6">
        <?php if ($baru): ?>
            <p class="small text-muted mb-1">Wizard Buka Semester Baru &middot; Langkah 1</p>
        <?php endif; ?>
        <h1 class="h4 mb-3"><?= e($title) ?></h1>
        <div class="card shadow-sm">
            <div class="card-body">
                <form method="post" action="<?= e(url($aksi)) ?>" novalidate data-form-wajib>
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-6">
                            <label for="tahun_ajaran" class="form-label">Tahun Ajaran <span class="text-danger">*</span></label>
                            <input type="text" id="tahun_ajaran" name="tahun_ajaran" maxlength="9" placeholder="2026/2027" required
                                   pattern="[0-9]{4}/[0-9]{4}"<?= $hanyaTanggal ? ' readonly' : '' ?>
                                   class="form-control<?= invalid($errors, 'tahun_ajaran') ?>" value="<?= e($ta) ?>">
                            <?= feedback($errors, 'tahun_ajaran') ?>
                        </div>
                        <div class="col-6">
                            <label for="semester" class="form-label">Semester <span class="text-danger">*</span></label>
                            <?php if ($hanyaTanggal): ?>
                                <input type="text" id="semester" name="semester" class="form-control" readonly value="<?= e($sm) ?>">
                            <?php else: ?>
                                <select id="semester" name="semester" required class="form-select<?= invalid($errors, 'semester') ?>">
                                    <option value="">&mdash; Pilih &mdash;</option>
                                    <option value="Ganjil"<?= selected($sm, 'Ganjil') ?>>Ganjil</option>
                                    <option value="Genap"<?= selected($sm, 'Genap') ?>>Genap</option>
                                </select>
                            <?php endif; ?>
                            <?= feedback($errors, 'semester') ?>
                        </div>
                        <div class="col-6">
                            <label for="tgl_mulai" class="form-label">Tanggal Mulai <span class="text-danger">*</span></label>
                            <input type="date" id="tgl_mulai" name="tgl_mulai" required
                                   class="form-control<?= invalid($errors, 'tgl_mulai') ?>" value="<?= e(old('tgl_mulai', $semRow['tgl_mulai'] ?? '')) ?>">
                            <?= feedback($errors, 'tgl_mulai') ?>
                        </div>
                        <div class="col-6">
                            <label for="tgl_selesai" class="form-label">Tanggal Selesai <span class="text-danger">*</span></label>
                            <input type="date" id="tgl_selesai" name="tgl_selesai" required
                                   class="form-control<?= invalid($errors, 'tgl_selesai') ?>" value="<?= e(old('tgl_selesai', $semRow['tgl_selesai'] ?? '')) ?>">
                            <?= feedback($errors, 'tgl_selesai') ?>
                        </div>
                    </div>
                    <?php if ($baru): ?>
                        <div class="alert alert-light border small mt-3 mb-0">
                            Semester baru dibuat berstatus <strong>Draft</strong>. Semester aktif saat ini
                            (<?= $aktif ? e(Semester::label($aktif)) : 'belum ada' ?>) tetap berjalan sampai semester baru diaktifkan.
                        </div>
                    <?php elseif ($hanyaTanggal): ?>
                        <div class="alert alert-light border small mt-3 mb-0">Semester aktif: hanya tanggal mulai dan selesai yang dapat diubah.</div>
                    <?php endif; ?>
                    <div class="d-flex gap-2 mt-3">
                        <button class="btn btn-primary"><?= $baru ? 'Buat Semester (Draft)' : 'Simpan' ?></button>
                        <a href="<?= e(url('/admin/semester')) ?>" class="btn btn-outline-secondary">Batal</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
