<?php
/**
 * Layout utama untuk pengguna yang sudah login.
 *
 * @var string $content
 * @var string|null $title
 */

use App\Core\Auth;
use App\Core\Menu;
use App\Core\Request;
use App\Models\Pengaturan;
use App\Models\Semester;

$user = Auth::user();
$wajibGanti = $user !== null && (int) $user['wajib_ganti_password'] === 1;
$namaSekolah = Pengaturan::get('nama_sekolah', (string) config('app.name'));
$adaLogo = (string) Pengaturan::get('logo_sekolah', '') !== '';
$semesterAktif = Semester::aktif();
$pathSekarang = Request::capture()->path;
$menu = ($user !== null && !$wajibGanti) ? Menu::untukPengguna() : [];
$peran = Auth::roles();
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e(($title ?? 'Beranda') . ' - ' . $namaSekolah) ?></title>
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="bg-body-tertiary">
<nav class="navbar navbar-expand sticky-top app-topbar">
    <div class="container-fluid">
        <?php if ($menu !== []): ?>
            <button class="btn btn-ghost btn-sm me-2 d-lg-none" type="button"
                    data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Menu">
                &#9776;
            </button>
        <?php endif; ?>
        <a class="navbar-brand" href="<?= e(url('/')) ?>">
            <span class="brand-mark<?= $adaLogo ? ' brand-mark-logo' : '' ?>" aria-hidden="true"><?php if ($adaLogo): ?><img src="<?= e(url('/logo')) ?>" alt=""><?php else: ?><?= e(mb_strtoupper(mb_substr($namaSekolah, 0, 1))) ?><?php endif; ?></span>
            <span class="text-truncate"><?= e($namaSekolah) ?></span>
        </a>
        <div class="ms-auto d-flex align-items-center gap-2">
            <?php if ($semesterAktif !== null): ?>
                <span class="pill-semester d-none d-md-inline">Semester aktif <strong><?= e(Semester::label($semesterAktif)) ?></strong></span>
            <?php endif; ?>
            <?php if ($user !== null): ?>
                <div class="dropdown">
                    <button class="btn btn-ghost btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="d-none d-sm-inline"><?= e($user['nama']) ?></span>
                        <span class="d-sm-none">Akun</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><h6 class="dropdown-header"><?= e($user['username']) ?></h6></li>
                        <?php if ($peran !== []): ?>
                            <li><span class="dropdown-item-text small text-muted"><?= e(implode(' + ', array_map('label_peran', $peran))) ?></span></li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?= e(url('/ganti-password')) ?>">Ganti Password</a></li>
                        <li>
                            <form method="post" action="<?= e(url('/logout')) ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="dropdown-item text-danger">Keluar</button>
                            </form>
                        </li>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    </div>
</nav>

<div class="container-fluid">
    <div class="row">
        <?php if ($menu !== []): ?>
            <aside class="col-lg-2 p-0 sidebar-wrapper">
                <div class="offcanvas-lg offcanvas-start" tabindex="-1" id="sidebar" aria-labelledby="sidebarLabel">
                    <div class="offcanvas-header">
                        <h5 class="offcanvas-title" id="sidebarLabel">Menu</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Tutup"></button>
                    </div>
                    <div class="offcanvas-body p-0">
                        <nav class="w-100 py-2">
                            <?php $prefixAktif = Menu::prefixAktif($menu, $pathSekarang); ?>
                            <?php foreach ($menu as $bagian): ?>
                                <?php if ($bagian['judul'] !== ''): ?>
                                    <div class="sidebar-heading"><?= e($bagian['judul']) ?></div>
                                <?php endif; ?>
                                <ul class="nav flex-column">
                                    <?php foreach ($bagian['items'] as $item): ?>
                                        <?php $aktif = $item['aktif'] === $prefixAktif; ?>
                                        <li class="nav-item">
                                            <a class="nav-link<?= $aktif ? ' active' : '' ?>" <?= $aktif ? 'aria-current="page"' : '' ?>
                                               href="<?= e(url($item['url'])) ?>"><?= e($item['label']) ?></a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endforeach; ?>
                        </nav>
                    </div>
                </div>
            </aside>
        <?php endif; ?>

        <main class="<?= $menu !== [] ? 'col-lg-10' : 'col-12' ?> px-3 px-md-4 px-xl-5 py-3 py-md-4">
            <?= App\Core\View::partial('partials/alerts') ?>
            <?= $content ?>
        </main>
    </div>
</div>

<script src="<?= e(asset('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php foreach ($scripts ?? [] as $__script): ?>
<script src="<?= e(asset($__script)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
