<?php
/**
 * Dashboard Guru Mapel: Jadwal Hari Ini.
 *
 * @var array   $semester
 * @var string  $tanggal
 * @var string  $minTanggal
 * @var int     $batas
 * @var ?string $pesanTanggal
 * @var ?string $alasanTanggal
 * @var list<array> $slot  ['jadwal' => .., 'sesi' => ?array, 'status' => string, 'salinDari' => ?int]
 */

use App\Core\View;
use App\Models\Semester;

$warna = [
    'Belum diisi'          => 'text-bg-light border',
    'Diisi Sekretaris'     => 'text-bg-warning',
    'Sudah diisi Guru'     => 'text-bg-success',
    'Dikoreksi Wali Kelas' => 'text-bg-primary',
    'Dikoreksi Admin'      => 'text-bg-dark',
];
?>
<h1 class="h4 mb-0">Jadwal Mengajar</h1>
<div class="small text-muted mb-2"><?= e(Semester::label($semester)) ?></div>

<?= View::partial('guru/_nav', ['aktif' => 'jadwal']) ?>

<form method="get" action="<?= e(url('/mengajar')) ?>" class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <input type="date" name="tanggal" value="<?= e($tanggal) ?>" min="<?= e($minTanggal) ?>" max="<?= e(today()) ?>"
           class="form-control form-control-sm w-auto" aria-label="Tanggal" onchange="this.form.submit()">
    <noscript><button class="btn btn-sm btn-outline-secondary">Tampilkan</button></noscript>
    <span class="fw-semibold"><?= e(tanggal_indo($tanggal, true)) ?></span>
    <span class="small text-muted">Batas isi/edit: <?= $batas === 0 ? 'hari ini saja' : $batas . ' hari ke belakang' ?></span>
</form>

<?php if ($pesanTanggal !== null): ?>
    <div class="alert alert-warning py-2 small"><?= e($pesanTanggal) ?></div>
<?php endif; ?>
<?php if ($alasanTanggal !== null): ?>
    <div class="alert alert-secondary py-2 small"><?= e($alasanTanggal) ?></div>
<?php endif; ?>

<?php if ($slot === []): ?>
    <div class="alert alert-info">Tidak ada jadwal mengajar pada <?= e(tanggal_indo($tanggal, true)) ?>.</div>
<?php else: ?>
    <div class="row g-2">
        <?php foreach ($slot as $row):
            $j = $row['jadwal'];
            $s = $row['sesi'];
            $url = url('/mengajar/jadwal/' . (int) $j['id'], ['tanggal' => $tanggal]);
            $bisaIsi = $alasanTanggal === null && ($s === null || in_array($s['peran_pengisi'], ['sekretaris', 'guru_mapel'], true));
            ?>
            <div class="col-12 col-md-6 col-xl-4">
                <div class="card h-100 shadow-sm">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="small text-muted">Jam ke-<?= (int) $j['jam_ke'] ?> &middot; <?= e(substr($j['jam_mulai'], 0, 5)) ?>&ndash;<?= e(substr($j['jam_selesai'], 0, 5)) ?></div>
                                <div class="fs-5 fw-semibold"><?= e($j['kelas_nama']) ?></div>
                                <div class="small"><?= e($j['mapel']) ?></div>
                            </div>
                            <span class="badge <?= $warna[$row['status']] ?? 'text-bg-secondary' ?>"><?= e($row['status']) ?></span>
                        </div>
                        <?php if ($s !== null): ?>
                            <div class="small text-muted mt-2">
                                <?= (int) $s['jumlah_tidak_hadir'] ?> tidak hadir &middot; <?= e($s['pengisi_nama']) ?>, <?= e(waktu_indo($s['updated_at'])) ?>
                            </div>
                        <?php endif; ?>
                        <div class="mt-auto pt-2 d-flex flex-wrap gap-1">
                            <?php if ($bisaIsi): ?>
                                <a href="<?= e($url) ?>" class="btn btn-sm <?= $s === null || $s['peran_pengisi'] === 'sekretaris' ? 'btn-primary' : 'btn-outline-primary' ?>">
                                    <?= $s === null ? 'Isi Kehadiran' : ($s['peran_pengisi'] === 'sekretaris' ? 'Periksa &amp; Simpan' : 'Ubah') ?>
                                </a>
                                <?php if ($row['salinDari'] !== null): ?>
                                    <a href="<?= e(url('/mengajar/jadwal/' . (int) $j['id'], ['tanggal' => $tanggal, 'salin' => 1])) ?>"
                                       class="btn btn-sm btn-outline-primary">Salin dari Jam ke-<?= (int) $row['salinDari'] ?></a>
                                <?php endif; ?>
                            <?php elseif ($s !== null): ?>
                                <a href="<?= e($url) ?>" class="btn btn-sm btn-outline-secondary">Lihat</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
