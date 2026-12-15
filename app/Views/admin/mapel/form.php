<?php
/**
 * @var ?array $mapel
 * @var string $title
 */
$errors = form_errors();
$aksi = $mapel === null ? '/admin/mapel' : '/admin/mapel/' . (int) $mapel['id'];
?>
<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-6">
        <h1 class="h4 mb-3"><?= e($title) ?></h1>
        <div class="card shadow-sm">
            <div class="card-body">
                <form method="post" action="<?= e(url($aksi)) ?>" novalidate data-form-wajib>
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="kode" class="form-label">Kode <span class="text-danger">*</span></label>
                        <input type="text" id="kode" name="kode" maxlength="20" required
                               class="form-control text-uppercase<?= invalid($errors, 'kode') ?>"
                               value="<?= e(old('kode', $mapel['kode'] ?? '')) ?>">
                        <?= feedback($errors, 'kode') ?>
                    </div>
                    <div class="mb-3">
                        <label for="nama" class="form-label">Nama Mata Pelajaran <span class="text-danger">*</span></label>
                        <input type="text" id="nama" name="nama" maxlength="100" required
                               class="form-control<?= invalid($errors, 'nama') ?>"
                               value="<?= e(old('nama', $mapel['nama'] ?? '')) ?>">
                        <?= feedback($errors, 'nama') ?>
                    </div>
                    <div class="d-flex gap-2">
                        <button class="btn btn-primary">Simpan</button>
                        <a href="<?= e(url('/admin/mapel')) ?>" class="btn btn-outline-secondary">Batal</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
