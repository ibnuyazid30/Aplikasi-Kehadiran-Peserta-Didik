<?php
/**
 * Riwayat ketidakhadiran satu siswa, dibuka dari "Siswa Perlu Perhatian" di Statistik (Admin)
 * atau di Beranda (Wali Kelas & Admin).
 *
 * @var array      $siswa
 * @var array      $f
 * @var array      $riwayat  ['harian' => [...], 'jam' => [...]]
 * @var array|null $kelas
 * @var array{0:string, 1:string} $kembali  [label, url]
 */

use App\Models\Semester;

$namaStatus = ['S' => 'Sakit', 'I' => 'Izin', 'A' => 'Alpa', 'D' => 'Dispensasi', 'C' => 'Cabut'];
$warna = ['S' => 'info', 'I' => 'primary', 'A' => 'danger', 'D' => 'secondary', 'C' => 'warning'];
$hitungHari = array_fill_keys(['S', 'I', 'A', 'D'], 0);
foreach ($riwayat['harian'] as $r) {
    if (isset($hitungHari[$r['status']])) {
        $hitungHari[$r['status']]++;
    }
}
$hitungJam = array_fill_keys(['S', 'I', 'A', 'D', 'C'], 0);
foreach ($riwayat['jam'] as $r) {
    if (isset($hitungJam[$r['status']])) {
        $hitungJam[$r['status']]++;
    }
}
$labelPeran = ['guru_mapel' => 'Guru Mapel', 'sekretaris' => 'Sekretaris', 'wali_kelas' => 'Wali Kelas', 'admin' => 'Admin'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0">Riwayat Ketidakhadiran</h1>
        <div class="text-muted small"><?= e(Semester::label($f['semester'])) ?> &middot; <?= e(tanggal_indo($f['dari'])) ?> s.d. <?= e(tanggal_indo($f['akhir'])) ?></div>
    </div>
    <a class="btn btn-sm btn-outline-secondary" href="<?= e($kembali[1]) ?>">&laquo; <?= e($kembali[0]) ?></a>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-body">
        <div class="row g-2 small">
            <div class="col-12 col-md-4"><span class="text-muted">Nama</span><div class="fw-semibold"><?= e($siswa['nama']) ?></div></div>
            <div class="col-6 col-md-2"><span class="text-muted">NIS</span><div><?= e($siswa['nis'] ?? '-') ?></div></div>
            <div class="col-6 col-md-2"><span class="text-muted">NISN</span><div><?= e($siswa['nisn']) ?></div></div>
            <div class="col-6 col-md-2"><span class="text-muted">Kelas</span><div><?= e($kelas['kelas_nama'] ?? '-') ?></div></div>
            <div class="col-6 col-md-2"><span class="text-muted">Status</span><div><?= e(label_status_siswa($siswa['status'])) ?></div></div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-lg-5">
        <div class="card shadow-sm h-100">
            <div class="card-header">Harian (hari)</div>
            <div class="card-body flex-grow-0 py-2 d-flex flex-wrap gap-2">
                <?php foreach ($hitungHari as $st => $n): ?><span class="badge text-bg-<?= $warna[$st] ?>"><?= e($namaStatus[$st]) ?>: <?= $n ?></span><?php endforeach; ?>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 small">
                    <thead class="table-light"><tr><th>Tanggal</th><th>Status</th><th>Keterangan</th><th>Sumber</th></tr></thead>
                    <tbody>
                    <?php if ($riwayat['harian'] === []): ?><tr><td colspan="4" class="text-muted">Tidak ada ketidakhadiran harian.</td></tr><?php endif; ?>
                    <?php foreach ($riwayat['harian'] as $r): ?>
                        <tr>
                            <td class="text-nowrap"><?= e(tanggal_indo($r['tanggal'], true)) ?></td>
                            <td><span class="badge text-bg-<?= $warna[$r['status']] ?? 'secondary' ?>"><?= e($r['status']) ?></span></td>
                            <td><?= e($r['keterangan'] ?? '') ?></td>
                            <td class="text-muted"><?= e($r['sumber']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-7">
        <div class="card shadow-sm h-100">
            <div class="card-header">Per Jam (jam pelajaran)</div>
            <div class="card-body flex-grow-0 py-2 d-flex flex-wrap gap-2">
                <?php foreach ($hitungJam as $st => $n): ?><span class="badge text-bg-<?= $warna[$st] ?>"><?= e($namaStatus[$st]) ?>: <?= $n ?></span><?php endforeach; ?>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 small">
                    <thead class="table-light"><tr><th>Tanggal</th><th>Jam Ke</th><th>Mapel</th><th>Status</th><th>Keterangan</th><th>Diisi</th></tr></thead>
                    <tbody>
                    <?php if ($riwayat['jam'] === []): ?><tr><td colspan="6" class="text-muted">Tidak ada ketidakhadiran per jam.</td></tr><?php endif; ?>
                    <?php foreach ($riwayat['jam'] as $r): ?>
                        <tr>
                            <td class="text-nowrap"><?= e(tanggal_indo($r['tanggal'], true)) ?></td>
                            <td><?= (int) $r['jam_ke'] ?></td>
                            <td><?= e($r['mapel'] ?? '–') ?></td>
                            <td><span class="badge text-bg-<?= $warna[$r['status']] ?? 'secondary' ?>"><?= e($r['status']) ?></span></td>
                            <td><?= e($r['keterangan'] ?? '') ?></td>
                            <td class="text-muted"><?= e($labelPeran[$r['peran_pengisi']] ?? $r['peran_pengisi']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<p class="small text-muted mt-3">Status harian mengikuti aturan hitung harian (input harian bila ada; bila tidak, diturunkan dari input per jam). Status C hanya ada pada input per jam.</p>
