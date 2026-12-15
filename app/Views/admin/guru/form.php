<?php
/**
 * @var ?array $guru
 * @var list<array> $mapel
 * @var string $title
 */

use App\Models\Guru;

$errors = form_errors();
$aksi = $guru === null ? '/admin/guru' : '/admin/guru/' . (int) $guru['id'];
$mapelDipilih = array_map('strval', (array) old('mapel_ids', array_map('strval', $guru['mapel_ids'] ?? [])));
$status = old('status', $guru['status'] ?? 'aktif');
?>
<div class="row justify-content-center">
    <div class="col-12 col-lg-8">
        <h1 class="h4 mb-3"><?= e($title) ?></h1>
        <?php if (isset($errors['_umum'])): ?>
            <div class="alert alert-danger"><?= e($errors['_umum']) ?></div>
        <?php endif; ?>
        <div class="card shadow-sm">
            <div class="card-body">
                <form method="post" action="<?= e(url($aksi)) ?>" novalidate data-form-wajib>
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="nama" class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                            <input type="text" id="nama" name="nama" maxlength="100" required
                                   class="form-control<?= invalid($errors, 'nama') ?>" value="<?= e(old('nama', $guru['nama'] ?? '')) ?>">
                            <?= feedback($errors, 'nama') ?>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="nip" class="form-label">NIP</label>
                            <input type="text" id="nip" name="nip" maxlength="18" inputmode="numeric" pattern="[0-9]{18}"
                                   class="form-control<?= invalid($errors, 'nip') ?>" value="<?= e(old('nip', $guru['nip'] ?? '')) ?>">
                            <div class="form-text">18 digit. Kosongkan untuk guru honorer.</div>
                            <?= feedback($errors, 'nip') ?>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" id="email" name="email" maxlength="100"
                                   class="form-control<?= invalid($errors, 'email') ?>" value="<?= e(old('email', $guru['email'] ?? '')) ?>">
                            <?= feedback($errors, 'email') ?>
                        </div>
                        <div class="col-12">
                            <span class="form-label d-block">Mata Pelajaran Diampu <span class="text-danger">*</span>
                                <small class="text-muted">(maksimal <?= Guru::MAKS_MAPEL ?>)</small></span>
                            <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 g-1" data-maks-centang="<?= Guru::MAKS_MAPEL ?>">
                                <?php foreach ($mapel as $m): ?>
                                    <div class="col">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="mapel_ids[]" value="<?= (int) $m['id'] ?>"
                                                   id="mapel<?= (int) $m['id'] ?>"<?= checked(in_array((string) $m['id'], $mapelDipilih, true)) ?>>
                                            <label class="form-check-label" for="mapel<?= (int) $m['id'] ?>"><?= e($m['nama']) ?></label>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php if ($mapel === []): ?>
                                <div class="text-muted small">Belum ada mata pelajaran. <a href="<?= e(url('/admin/mapel/tambah')) ?>">Tambah mapel</a>.</div>
                            <?php endif; ?>
                            <?= feedback($errors, 'mapel_ids') ?>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="username" class="form-label">Username Login</label>
                            <input type="text" id="username" name="username" maxlength="50" autocomplete="off"
                                   class="form-control<?= invalid($errors, 'username') ?>"
                                   value="<?= e(old('username', $guru['username'] ?? '')) ?>">
                            <div class="form-text">
                                <?= $guru === null || empty($guru['username'])
                                    ? 'Kosongkan agar dibuat otomatis dari nama.'
                                    : 'Huruf kecil, angka, titik, garis bawah.' ?>
                            </div>
                            <?= feedback($errors, 'username') ?>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="status" class="form-label">Status</label>
                            <select id="status" name="status" class="form-select">
                                <option value="aktif"<?= selected($status, 'aktif') ?>>Aktif</option>
                                <option value="nonaktif"<?= selected($status, 'nonaktif') ?>>Nonaktif</option>
                            </select>
                            <div class="form-text">Guru nonaktif tidak bisa login.</div>
                        </div>
                    </div>
                    <?php if ($guru === null): ?>
                        <div class="alert alert-light border small mt-3 mb-0">
                            Akun login dibuat otomatis dengan <strong>Password Default Guru</strong> dan wajib ganti password saat login pertama.
                        </div>
                    <?php endif; ?>
                    <div class="d-flex gap-2 mt-3">
                        <button class="btn btn-primary">Simpan</button>
                        <a href="<?= e(url('/admin/guru')) ?>" class="btn btn-outline-secondary">Batal</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
