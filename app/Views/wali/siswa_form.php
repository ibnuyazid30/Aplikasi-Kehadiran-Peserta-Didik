<?php
/**
 * Form tambah / ubah siswa oleh Wali Kelas (nama, JK, NIS, NISN; saat ubah juga status Aktif/Pindah/Keluar).
 *
 * @var array  $kelas
 * @var ?array $siswa  null = tambah siswa baru ke kelas ini
 * @var ?array $akun
 * @var string $title
 */
$errors = form_errors();
$baru = $siswa === null;
$jk = old('jenis_kelamin', $siswa['jenis_kelamin'] ?? '');
$status = old('status', $siswa['status'] ?? 'aktif');
$kembali = url('/kelas/' . (int) $kelas['id'] . '/siswa');
$aksi = url('/kelas/' . (int) $kelas['id'] . '/siswa' . ($baru ? '' : '/' . (int) $siswa['id']));
?>
<div class="row justify-content-center">
    <div class="col-12 col-lg-8">
        <p class="small text-muted mb-1"><a href="<?= e($kembali) ?>">&larr; Siswa <?= e($kelas['nama']) ?></a></p>
        <h1 class="h4 mb-3"><?= e($title) ?></h1>
        <div class="card shadow-sm">
            <div class="card-body">
                <?php if ($baru): ?>
                    <p class="small text-muted">Siswa baru berstatus Aktif dan langsung masuk kelas <strong><?= e($kelas['nama']) ?></strong>; nomor absen diurutkan ulang menurut abjad. Siswa yang sudah terdaftar di kelas lain dipindahkan oleh Admin.</p>
                <?php endif; ?>
                <form method="post" action="<?= e($aksi) ?>" novalidate data-form-wajib
                      <?php if (!$baru && $siswa['status'] === 'aktif'): ?>onsubmit="var s=this.querySelector('[name=status]');return !s || s.value==='aktif' || confirm('Ubah status ' + this.querySelector('[name=nama]').value + ' menjadi ' + s.options[s.selectedIndex].text + '? Siswa tidak lagi muncul di input kehadiran; data kehadiran lamanya tetap tersimpan.')"<?php endif; ?>>
                    <?= csrf_field() ?>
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
                        <?php if (!$baru): ?>
                            <div class="col-12 col-md-4">
                                <label for="status" class="form-label">Status</label>
                                <?php if ($siswa['status'] === 'lulus'): ?>
                                    <input type="text" id="status" class="form-control" value="Lulus" disabled>
                                    <div class="form-text">Status Lulus hanya diubah Admin.</div>
                                <?php else: ?>
                                    <select id="status" name="status" class="form-select<?= invalid($errors, 'status') ?>">
                                        <?php foreach (['aktif' => 'Aktif', 'pindah' => 'Pindah', 'keluar' => 'Keluar'] as $v => $l): ?>
                                            <option value="<?= $v ?>"<?= selected($status, $v) ?>><?= $l ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text">Pindah/Keluar: tidak muncul lagi di input kehadiran; data lama tetap tersimpan.</div>
                                    <?= feedback($errors, 'status') ?>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if ($akun !== null): ?>
                        <div class="alert alert-info small mt-3 mb-0">
                            Siswa ini punya akun sekretaris (username <strong><?= e($akun['username']) ?></strong>).
                            Username otomatis mengikuti NIS (atau NISN bila NIS kosong). Bila status diubah menjadi
                            Pindah/Keluar, jabatan sekretarisnya dilepas dan akunnya dinonaktifkan.
                        </div>
                    <?php endif; ?>
                    <div class="d-flex gap-2 mt-3">
                        <button class="btn btn-primary">Simpan</button>
                        <a href="<?= e($kembali) ?>" class="btn btn-outline-secondary">Batal</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
