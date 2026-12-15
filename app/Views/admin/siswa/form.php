<?php
/**
 * @var ?array $siswa
 * @var array $semester
 * @var list<array> $kelas
 * @var ?array $kelasSekarang
 * @var string $title
 */

use App\Models\Semester;
use App\Models\Siswa;

$errors = form_errors();
$semId = (int) $semester['id'];
$aksi = $siswa === null ? '/admin/siswa' : '/admin/siswa/' . (int) $siswa['id'];
$arsip = $semester['status'] === 'arsip';
$kelasId = old('kelas_id', (string) ($kelasSekarang['kelas_id'] ?? ''));
$jk = old('jenis_kelamin', $siswa['jenis_kelamin'] ?? '');
$status = old('status', $siswa['status'] ?? 'aktif');
?>
<div class="row justify-content-center">
    <div class="col-12 col-lg-8">
        <h1 class="h4 mb-3"><?= e($title) ?></h1>
        <div class="card shadow-sm">
            <div class="card-body">
                <form method="post" action="<?= e(url($aksi)) ?>" novalidate data-form-wajib>
                    <?= csrf_field() ?>
                    <input type="hidden" name="semester" value="<?= $semId ?>">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="nama" class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                            <input type="text" id="nama" name="nama" maxlength="100" required
                                   class="form-control<?= invalid($errors, 'nama') ?>" value="<?= e(old('nama', $siswa['nama'] ?? '')) ?>">
                            <?= feedback($errors, 'nama') ?>
                        </div>
                        <div class="col-12 col-md-4">
                            <span class="form-label d-block">Jenis Kelamin <span class="text-danger">*</span></span>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="jenis_kelamin" id="jkL" value="L" required<?= checked($jk === 'L') ?>>
                                <label class="form-check-label" for="jkL">Laki-laki</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="jenis_kelamin" id="jkP" value="P" required<?= checked($jk === 'P') ?>>
                                <label class="form-check-label" for="jkP">Perempuan</label>
                            </div>
                            <?= feedback($errors, 'jenis_kelamin') ?>
                        </div>
                        <div class="col-12 col-md-4">
                            <label for="nis" class="form-label">NIS</label>
                            <input type="text" id="nis" name="nis" maxlength="20" inputmode="numeric" pattern="[0-9]{1,20}"
                                   class="form-control<?= invalid($errors, 'nis') ?>" value="<?= e(old('nis', $siswa['nis'] ?? '')) ?>">
                            <div class="form-text">Boleh dikosongkan bila belum ada.</div>
                            <?= feedback($errors, 'nis') ?>
                        </div>
                        <div class="col-12 col-md-4">
                            <label for="nisn" class="form-label">NISN <span class="text-danger">*</span></label>
                            <input type="text" id="nisn" name="nisn" maxlength="10" inputmode="numeric" pattern="[0-9]{10}" required
                                   class="form-control<?= invalid($errors, 'nisn') ?>" value="<?= e(old('nisn', $siswa['nisn'] ?? '')) ?>">
                            <div class="form-text">10 digit angka.</div>
                            <?= feedback($errors, 'nisn') ?>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="kelas_id" class="form-label">Kelas (<?= e(Semester::label($semester)) ?>)</label>
                            <select id="kelas_id" name="kelas_id" class="form-select<?= invalid($errors, 'kelas_id') ?>"<?= $arsip ? ' disabled' : '' ?>>
                                <option value="">&mdash; Belum ada kelas &mdash;</option>
                                <?php foreach ($kelas as $k): ?>
                                    <option value="<?= (int) $k['id'] ?>"<?= selected($kelasId, $k['id']) ?>><?= e($k['nama']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($arsip): ?>
                                <div class="form-text">Semester arsip: kelas tidak dapat diubah.</div>
                            <?php else: ?>
                                <div class="form-text">Nomor absen dihitung otomatis berdasarkan urutan nama.</div>
                            <?php endif; ?>
                            <?= feedback($errors, 'kelas_id') ?>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="status" class="form-label">Status</label>
                            <select id="status" name="status" class="form-select<?= invalid($errors, 'status') ?>">
                                <?php foreach (Siswa::STATUS as $st): ?>
                                    <option value="<?= e($st) ?>"<?= selected($status, $st) ?>><?= e(label_status_siswa($st)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?= feedback($errors, 'status') ?>
                        </div>
                    </div>
                    <div class="d-flex gap-2 mt-3">
                        <button class="btn btn-primary">Simpan</button>
                        <a href="<?= e(url('/admin/siswa', ['semester' => $semId])) ?>" class="btn btn-outline-secondary">Batal</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
