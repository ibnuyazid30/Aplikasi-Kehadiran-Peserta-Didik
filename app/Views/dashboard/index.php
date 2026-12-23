<?php
/**
 * @var array $user
 * @var array|null $semester
 * @var list<string> $roles
 * @var array|null $kelasWali
 * @var int $jumlahSiswaWali
 * @var array|null $kelasSekretaris
 * @var array $mengajar
 * @var array|null $peringatan  siswa perlu perhatian di kelas wali (PeringatanService::daftar)
 */

use App\Core\View;
use App\Models\Semester;

$totalJam = array_sum(array_map(static fn ($m) => (int) $m['jam_per_minggu'], $mengajar));
?>
<h1 class="h4 mb-3">Selamat datang, <?= e($user['nama']) ?></h1>

<?php if ($semester === null): ?>
    <div class="alert alert-warning">
        Belum ada semester yang berstatus <strong>Aktif</strong>.
        <?= in_array('admin', $roles, true) ? 'Buka menu Semester untuk membuat dan mengaktifkan semester.' : 'Hubungi admin sekolah.' ?>
    </div>
<?php endif; ?>

<?php if ($peringatan !== null): ?>
    <?= View::partial('dashboard/_peringatan', ['peringatan' => $peringatan, 'semuaKelas' => false]) ?>
<?php endif; ?>

<div class="row g-3">
    <div class="col-12 col-md-6 col-xl-4">
        <div class="card h-100 shadow-sm">
            <div class="card-body">
                <h2 class="h6 text-muted">Akun</h2>
                <dl class="row mb-0 small">
                    <dt class="col-5">Username</dt><dd class="col-7"><?= e($user['username']) ?></dd>
                    <dt class="col-5">Login terakhir</dt><dd class="col-7"><?= e(waktu_indo($user['last_login_at'])) ?></dd>
                    <dt class="col-5">Peran</dt>
                    <dd class="col-7">
                        <?php if ($roles === []): ?>
                            <span class="text-muted">Belum ada penugasan</span>
                        <?php else: ?>
                            <?php foreach ($roles as $r): ?>
                                <span class="badge text-bg-primary"><?= e(label_peran($r)) ?></span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </dd>
                    <?php if ($semester !== null): ?>
                        <dt class="col-5">Semester</dt><dd class="col-7"><?= e(Semester::label($semester)) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>

    <?php if ($kelasWali !== null): ?>
        <div class="col-12 col-md-6 col-xl-4">
            <div class="card h-100 shadow-sm">
                <div class="card-body">
                    <h2 class="h6 text-muted">Wali Kelas</h2>
                    <div class="fs-4 fw-semibold"><?= e($kelasWali['nama']) ?></div>
                    <div class="small text-muted">Tingkat <?= e(romawi((int) $kelasWali['tingkat'])) ?> &middot; <?= (int) $jumlahSiswaWali ?> siswa</div>
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <a href="<?= e(url('/kelas/' . (int) $kelasWali['id'] . '/kehadiran')) ?>" class="btn btn-sm btn-primary">Data Kehadiran</a>
                        <a href="<?= e(url('/kelas/' . (int) $kelasWali['id'] . '/kehadiran/harian')) ?>" class="btn btn-sm btn-outline-primary">Isi Harian Hari Ini</a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($mengajar !== []): ?>
        <div class="col-12 col-xl-4">
            <div class="card h-100 shadow-sm">
                <div class="card-body">
                    <h2 class="h6 text-muted">Guru Mapel &middot; <?= (int) $totalJam ?> jam/minggu</h2>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Kelas</th><th>Mapel</th><th class="text-end">Jam/minggu</th></tr></thead>
                            <tbody>
                            <?php foreach ($mengajar as $m): ?>
                                <tr>
                                    <td><?= e($m['kelas']) ?></td>
                                    <td><?= e($m['mapel']) ?></td>
                                    <td class="text-end"><?= (int) $m['jam_per_minggu'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <a href="<?= e(url('/mengajar')) ?>" class="btn btn-sm btn-primary mt-3">Jadwal Hari Ini</a>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($kelasSekretaris !== null): ?>
        <div class="col-12 col-md-6 col-xl-4">
            <div class="card h-100 shadow-sm">
                <div class="card-body">
                    <h2 class="h6 text-muted">Sekretaris Kelas</h2>
                    <div class="fs-4 fw-semibold"><?= e($kelasSekretaris['nama']) ?></div>
                    <div class="small text-muted">Anda dapat mengisi kehadiran kelas ini untuk tanggal hari ini.</div>
                    <a href="<?= e(url('/sekretaris')) ?>" class="btn btn-sm btn-primary mt-3">Isi Kehadiran Hari Ini</a>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($roles === [] && $semester !== null): ?>
        <div class="col-12">
            <div class="alert alert-info mb-0">
                Akun Anda belum memiliki penugasan di semester <?= e(Semester::label($semester)) ?>.
                <?= $user['tipe'] === 'siswa' ? 'Hubungi wali kelas Anda.' : 'Hubungi admin sekolah.' ?>
            </div>
        </div>
    <?php endif; ?>
</div>
