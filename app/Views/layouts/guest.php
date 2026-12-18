<?php
/**
 * Layout untuk halaman tamu (login) dan halaman error tanpa login.
 *
 * @var string $content
 * @var string|null $title
 */

use App\Models\Pengaturan;

$adaLogo = false;
try {
    $namaSekolah = Pengaturan::get('nama_sekolah', (string) config('app.name'));
    $adaLogo = (string) Pengaturan::get('logo_sekolah', '') !== '';
} catch (Throwable) {
    // Database belum tersedia (mis. halaman error koneksi).
    $namaSekolah = (string) config('app.name', 'Sistem Kehadiran Siswa');
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if (session_status() === PHP_SESSION_ACTIVE): ?>
        <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <?php endif; ?>
    <title><?= e(($title ?? 'Masuk') . ' - ' . $namaSekolah) ?></title>
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="bg-body-tertiary">
<main class="container py-5">
    <div class="row justify-content-center">
        <div class="col-12 col-sm-10 col-md-7 col-lg-5 col-xl-4">
            <div class="text-center mb-4 guest-brand">
                <span class="brand-mark mb-3<?= $adaLogo ? ' brand-mark-logo' : '' ?>" aria-hidden="true"><?php if ($adaLogo): ?><img src="<?= e(url('/logo')) ?>" alt=""><?php else: ?><?= e(mb_strtoupper(mb_substr($namaSekolah, 0, 1))) ?><?php endif; ?></span>
                <h1 class="h5 mb-0"><?= e($namaSekolah) ?></h1>
                <div class="text-muted small"><?= e((string) config('app.name')) ?></div>
            </div>
            <?php if (session_status() === PHP_SESSION_ACTIVE): ?>
                <?= App\Core\View::partial('partials/alerts') ?>
            <?php endif; ?>
            <?= $content ?>
        </div>
    </div>
</main>
<script src="<?= e(asset('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
