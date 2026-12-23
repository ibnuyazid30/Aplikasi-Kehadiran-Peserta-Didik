<?php
/**
 * @var ?array $semester
 * @var ?array $ringkasan
 * @var DateTimeImmutable $sekarang
 * @var string|null $peringatanBackup
 * @var array|null $peringatan  siswa perlu perhatian (PeringatanService::daftar)
 */

use App\Core\View;
use App\Models\Semester;

$r = $ringkasan;
$pct = static fn (int $a, int $b): ?float => $b > 0 ? $a / $b * 100 : null;
?>
<div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-3">
    <h1 class="h4 mb-0">Beranda Admin</h1>
    <span class="text-muted small"><?= e(tanggal_indo($sekarang->format('Y-m-d'), true)) ?>, pukul <?= e($sekarang->format('H:i')) ?></span>
</div>

<?php if ($peringatanBackup !== null): ?>
    <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><strong>Backup:</strong> <?= e($peringatanBackup) ?></span>
        <a href="<?= e(url('/admin/backup')) ?>" class="btn btn-sm btn-outline-secondary">Lihat Backup</a>
    </div>
<?php endif; ?>

<?php if ($semester === null): ?>
    <div class="alert alert-info">
        Belum ada semester aktif. <a href="<?= e(url('/admin/semester')) ?>" class="alert-link">Buka atau aktifkan semester</a> terlebih dahulu.
    </div>
    <?php return; ?>
<?php endif; ?>

<p class="text-muted small">Semester aktif: <strong><?= e(Semester::label($semester)) ?></strong></p>

<?php if (!$r['efektif']): ?>
    <div class="alert alert-light border"><?= e($r['alasan']) ?> Tidak ada pengisian kehadiran yang diharapkan hari ini.</div>
<?php else:
    $total = $r['jam_seharusnya'] + $r['harian_seharusnya'];
    $terisi = $r['jam_terisi'] + $r['harian_terisi'];
    $hadir = $r['siswa_hari'] - $r['tidak_hadir'];
    ?>
    <div class="row g-3 mb-3">
        <div class="col-12 col-md-4">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Tingkat pengisian hari ini</div>
                    <div class="display-6 fw-semibold"><?= e(persen($pct($terisi, $total))) ?></div>
                    <div class="small text-muted">
                        Harian: <?= (int) $r['harian_terisi'] ?>/<?= (int) $r['harian_seharusnya'] ?> kelas &middot;
                        Per jam: <?= (int) $r['jam_terisi'] ?>/<?= (int) $r['jam_seharusnya'] ?> jam (yang sudah selesai)
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Persentase kehadiran hari ini</div>
                    <div class="display-6 fw-semibold"><?= e(persen($pct($hadir, $r['siswa_hari']))) ?></div>
                    <div class="small text-muted">
                        <?php if ($r['siswa_hari'] > 0): ?>
                            <?= (int) $hadir ?> dari <?= (int) $r['siswa_hari'] ?> siswa di kelas yang sudah mengisi
                        <?php else: ?>
                            Belum ada kelas yang mengisi kehadiran hari ini
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Tidak hadir (S/I/A/D) hari ini</div>
                    <div class="display-6 fw-semibold"><?= (int) $r['tidak_hadir'] ?></div>
                    <div class="small text-muted">siswa</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header fw-semibold">Kelas yang belum mengisi hari ini (maks. 5)</div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light"><tr><th>Kelas</th><th>Wali Kelas</th><th class="text-center">Harian</th><th class="text-center">Jam belum diisi</th></tr></thead>
                <tbody>
                <?php if ($r['kelas_belum'] === []): ?>
                    <tr><td colspan="4" class="text-center text-success py-3">Semua kelas sudah mengisi kehadiran untuk jam yang sudah lewat.</td></tr>
                <?php endif; ?>
                <?php foreach ($r['kelas_belum'] as $k): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($k['nama']) ?></td>
                        <td><?= e($k['wali_nama'] ?? '-') ?></td>
                        <td class="text-center">
                            <?= $k['belum_harian'] ? '<span class="badge text-bg-warning">Belum</span>' : '<span class="badge text-bg-success">Sudah</span>' ?>
                        </td>
                        <td class="text-center"><?= (int) $k['belum_jam'] ?> dari <?= (int) $k['jam_seharusnya'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php if ($peringatan !== null): ?>
    <div class="mt-3"><?= View::partial('dashboard/_peringatan', ['peringatan' => $peringatan, 'semuaKelas' => true]) ?></div>
<?php endif; ?>
