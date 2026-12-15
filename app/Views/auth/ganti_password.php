<?php
/**
 * @var bool $wajib
 */

use App\Core\Session;

$errors = Session::getFlash('_errors', []);
$min = (int) config('app.password.min_length', 5);
$fields = [
    'password_lama'       => ['Password lama', 'current-password'],
    'password_baru'       => ['Password baru', 'new-password'],
    'konfirmasi_password' => ['Ulangi password baru', 'new-password'],
];
?>
<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-6 col-xl-5">
        <h1 class="h4 mb-3">Ganti Password</h1>

        <?php if ($wajib): ?>
            <div class="alert alert-warning">
                <strong>Wajib ganti password.</strong>
                Akun Anda baru dibuat atau baru di-reset. Ganti password terlebih dahulu sebelum memakai menu lain.
            </div>
        <?php endif; ?>

        <div class="card shadow-sm">
            <div class="card-body p-4">
                <form method="post" action="<?= e(url('/ganti-password')) ?>" novalidate
                      data-form-password data-min-length="<?= $min ?>">
                    <?= csrf_field() ?>
                    <?php foreach ($fields as $name => [$label, $autocomplete]): ?>
                        <div class="mb-3">
                            <label for="<?= e($name) ?>" class="form-label"><?= e($label) ?></label>
                            <div class="input-group has-validation">
                                <input type="password" id="<?= e($name) ?>" name="<?= e($name) ?>"
                                       class="form-control<?= isset($errors[$name]) ? ' is-invalid' : '' ?>"
                                       autocomplete="<?= e($autocomplete) ?>" required
                                       <?= $name !== 'password_lama' ? 'minlength="' . $min . '"' : '' ?>>
                                <button class="btn btn-outline-secondary" type="button" data-toggle-password="#<?= e($name) ?>">Lihat</button>
                                <div class="invalid-feedback" data-feedback-for="<?= e($name) ?>"><?= e($errors[$name] ?? '') ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <ul class="small text-muted ps-3">
                        <li>Minimal <?= $min ?> karakter.</li>
                        <li>Tidak boleh sama dengan password default yang dibagikan admin.</li>
                        <li>Ketik password baru dua kali dengan sama persis.</li>
                    </ul>

                    <button type="submit" class="btn btn-primary w-100">Simpan Password Baru</button>
                </form>
            </div>
        </div>
    </div>
</div>
