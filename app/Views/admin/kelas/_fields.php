<?php
/**
 * Field form kelas (dipakai di form kelas dan modal "Tambah Kelas Baru" pada kenaikan kelas).
 *
 * @var array $errors
 * @var string $nama
 * @var string $tingkat
 * @var string $wali
 * @var list<array> $guru
 * @var string $prefix  awalan id elemen (agar unik di satu halaman)
 */
?>
<div class="mb-3">
    <label for="<?= e($prefix) ?>nama" class="form-label">Nama Kelas <span class="text-danger">*</span></label>
    <input type="text" id="<?= e($prefix) ?>nama" name="nama" maxlength="30" required placeholder="mis. X-1, XI IPA 2"
           class="form-control<?= invalid($errors, 'nama') ?>" value="<?= e($nama) ?>">
    <?= feedback($errors, 'nama') ?>
</div>
<div class="mb-3">
    <label for="<?= e($prefix) ?>tingkat" class="form-label">Tingkat <span class="text-danger">*</span></label>
    <select id="<?= e($prefix) ?>tingkat" name="tingkat" required class="form-select<?= invalid($errors, 'tingkat') ?>">
        <option value="">&mdash; Pilih tingkat &mdash;</option>
        <?php for ($t = 7; $t <= 12; $t++): ?>
            <option value="<?= $t ?>"<?= selected($tingkat, $t) ?>><?= e(romawi($t)) ?></option>
        <?php endfor; ?>
    </select>
    <?= feedback($errors, 'tingkat') ?>
</div>
<div class="mb-1">
    <label for="<?= e($prefix) ?>wali" class="form-label">Wali Kelas</label>
    <select id="<?= e($prefix) ?>wali" name="wali_kelas_id" class="form-select<?= invalid($errors, 'wali_kelas_id') ?>">
        <option value="">&mdash; Belum ditentukan &mdash;</option>
        <?php foreach ($guru as $g): ?>
            <option value="<?= (int) $g['id'] ?>"<?= selected($wali, $g['id']) ?>><?= e($g['nama']) ?></option>
        <?php endforeach; ?>
    </select>
    <div class="form-text">Satu guru hanya boleh menjadi wali satu kelas per semester.</div>
    <?= feedback($errors, 'wali_kelas_id') ?>
</div>
