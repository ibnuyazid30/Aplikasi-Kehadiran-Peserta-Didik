<?php
/**
 * @var list<array> $akun
 * @var \App\Core\Paginator $paginator
 * @var array{q:string, tipe:string, status:string} $filter
 */

use App\Core\Auth;
use App\Core\View;

$query = array_filter($filter, static fn ($v) => $v !== '');
$queryAksi = array_filter($query + ['page' => $paginator->page > 1 ? $paginator->page : null]);
$statusList = [
    'belum_ganti' => 'Belum ganti password',
    'sudah_ganti' => 'Sudah ganti password',
    'belum_login' => 'Belum pernah login',
    'nonaktif'    => 'Nonaktif',
];
?>
<h1 class="h4 mb-3">Manajemen Akun</h1>

<form method="get" action="<?= e(url('/admin/akun')) ?>" class="row g-2 mb-3">
    <div class="col-12 col-md-5">
        <input type="search" name="q" value="<?= e($filter['q']) ?>" class="form-control form-control-sm" placeholder="Cari username atau nama">
    </div>
    <div class="col-6 col-md-2">
        <select name="tipe" class="form-select form-select-sm">
            <option value="">Semua tipe</option>
            <option value="admin"<?= selected($filter['tipe'], 'admin') ?>>Admin</option>
            <option value="guru"<?= selected($filter['tipe'], 'guru') ?>>Guru</option>
            <option value="siswa"<?= selected($filter['tipe'], 'siswa') ?>>Sekretaris (siswa)</option>
        </select>
    </div>
    <div class="col-6 col-md-3">
        <select name="status" class="form-select form-select-sm">
            <option value="">Semua status</option>
            <?php foreach ($statusList as $k => $label): ?>
                <option value="<?= e($k) ?>"<?= selected($filter['status'], $k) ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-12 col-md-2">
        <button class="btn btn-outline-secondary btn-sm w-100">Filter</button>
    </div>
</form>

<div class="card shadow-sm mb-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
            <tr><th style="width:3rem">No</th><th>Username</th><th>Nama</th><th>Tipe</th><th>Password</th><th>Login Terakhir</th><th>Status</th><th class="text-end">Aksi</th></tr>
            </thead>
            <tbody>
            <?php if ($akun === []): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada akun.</td></tr>
            <?php endif; ?>
            <?php foreach ($akun as $i => $a): $diriSendiri = (int) $a['id'] === Auth::id(); ?>
                <tr>
                    <td><?= $paginator->nomorAwal() + $i ?></td>
                    <td><code><?= e($a['username']) ?></code></td>
                    <td><?= e($a['nama']) ?></td>
                    <td><?= e(['admin' => 'Admin', 'guru' => 'Guru', 'siswa' => 'Sekretaris'][$a['tipe']] ?? $a['tipe']) ?></td>
                    <td>
                        <?php if ((int) $a['wajib_ganti_password'] === 1): ?>
                            <span class="badge text-bg-warning">Belum ganti</span>
                        <?php else: ?>
                            <span class="badge text-bg-light border">Sudah ganti</span>
                        <?php endif; ?>
                    </td>
                    <td class="small text-nowrap"><?= $a['last_login_at'] ? e(waktu_indo($a['last_login_at'])) : '<span class="text-muted">Belum pernah</span>' ?></td>
                    <td>
                        <?php if ((int) $a['aktif'] === 1): ?>
                            <span class="badge text-bg-success">Aktif</span>
                        <?php else: ?>
                            <span class="badge text-bg-secondary">Nonaktif</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?php if ($a['tipe'] !== 'admin'): ?>
                            <form method="post" action="<?= e(url('/admin/akun/' . (int) $a['id'] . '/reset', $queryAksi)) ?>" class="d-inline"
                                  data-confirm="Reset password <?= e($a['username']) ?> ke password default? Pengguna wajib mengganti password saat login.">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline-warning btn-sm">Reset Password</button>
                            </form>
                        <?php endif; ?>
                        <?php if (!$diriSendiri): ?>
                            <form method="post" action="<?= e(url('/admin/akun/' . (int) $a['id'] . '/status', $queryAksi)) ?>" class="d-inline"
                                  data-confirm="<?= (int) $a['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?> akun <?= e($a['username']) ?>?">
                                <?= csrf_field() ?>
                                <button class="btn btn-sm <?= (int) $a['aktif'] === 1 ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                    <?= (int) $a['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?= View::partial('partials/pagination', ['paginator' => $paginator, 'path' => '/admin/akun', 'query' => $query]) ?>
<p class="small text-muted mt-2">Akun guru dibuat otomatis saat data guru ditambahkan. Akun sekretaris dibuat saat siswa ditunjuk sebagai sekretaris oleh wali kelas.</p>
