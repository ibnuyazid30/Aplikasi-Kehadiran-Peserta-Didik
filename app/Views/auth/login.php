<?php

use App\Core\Session;

$errors = Session::getFlash('_errors', []);
?>
<div class="card shadow-sm">
    <div class="card-body p-4">
        <h2 class="h5 mb-3">Masuk</h2>

        <?php if (isset($errors['login'])): ?>
            <div class="alert alert-danger py-2" role="alert"><?= e($errors['login']) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('/login')) ?>" novalidate data-form-wajib>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label for="username" class="form-label">Username</label>
                <input type="text" class="form-control" id="username" name="username"
                       value="<?= e(old('username')) ?>" autocomplete="username" autocapitalize="none"
                       spellcheck="false" maxlength="50" required autofocus>
                <div class="form-text">Guru: username dari admin. Sekretaris: NIS (atau NISN bila belum punya NIS).</div>
                <div class="invalid-feedback">Username wajib diisi.</div>
            </div>
            <div class="mb-3">
                <label for="password" class="form-label">Password</label>
                <div class="input-group has-validation">
                    <input type="password" class="form-control" id="password" name="password"
                           autocomplete="current-password" required>
                    <button class="btn btn-outline-secondary" type="button" data-toggle-password="#password">Lihat</button>
                    <div class="invalid-feedback">Password wajib diisi.</div>
                </div>
            </div>
            <button type="submit" class="btn btn-primary w-100">Masuk</button>
        </form>
    </div>
</div>
