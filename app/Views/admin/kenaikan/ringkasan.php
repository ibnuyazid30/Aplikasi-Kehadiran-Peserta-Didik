<?php
/**
 * @var array $baru
 * @var array $sumber
 * @var array $ringkasan
 * @var ?string $waktuProses
 * @var bool $terbaru
 */

use App\Models\Semester;

$id = (int) $baru['id'];
$r = $ringkasan;
$belumSelesai = today() <= $sumber['tgl_selesai'];
?>
<p class="small text-muted mb-1"><a href="<?= e(url('/admin/semester/' . $id . '/kenaikan')) ?>">&larr; Kenaikan Kelas</a></p>
<h1 class="h4 mb-1">Ringkasan Kenaikan Kelas</h1>
<p class="text-muted small mb-3"><?= e(Semester::label($sumber)) ?> &rarr; <?= e(Semester::label($baru)) ?></p>

<?php if ($r['tanpa_tujuan'] > 0): ?>
    <div class="alert alert-warning"><strong><?= (int) $r['tanpa_tujuan'] ?> siswa belum memiliki tujuan.</strong> Lengkapi dulu sebelum memproses.</div>
<?php endif; ?>
<?php if ($belumSelesai): ?>
    <div class="alert alert-warning">
        Semester <?= e(Semester::label($sumber)) ?> masih berjalan sampai <?= e(tanggal_indo($sumber['tgl_selesai'])) ?>.
        Saat diproses, status siswa Lulus/Pindah/Keluar langsung berubah. Sebaiknya proses setelah hari sekolah terakhir.
    </div>
<?php endif; ?>
<?php if ($waktuProses !== null): ?>
    <div class="alert <?= $terbaru ? 'alert-success' : 'alert-info' ?>">
        Sudah diproses pada <?= e(waktu_indo($waktuProses)) ?>.
        <?= $terbaru ? '' : 'Draft berubah setelah itu; proses ulang agar perubahan diterapkan.' ?>
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <?php foreach (['naik' => 'Naik / pindah kelas', 'tinggal' => 'Tinggal kelas', 'lulus' => 'Lulus', 'pindah' => 'Pindah', 'keluar' => 'Keluar', 'tanpa_tujuan' => 'Belum ada tujuan'] as $k => $label): ?>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card shadow-sm h-100 text-center">
                <div class="card-body py-3">
                    <div class="fs-4 fw-semibold<?= $k === 'tanpa_tujuan' && $r[$k] > 0 ? ' text-danger' : '' ?>"><?= (int) $r[$k] ?></div>
                    <div class="small text-muted"><?= e($label) ?></div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header fw-semibold">Jumlah siswa per kelas tujuan</div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light"><tr><th>Kelas Tujuan</th><th class="text-center">Jumlah</th><th class="text-center">Naik</th><th class="text-center">Tinggal Kelas</th><th>Asal</th></tr></thead>
            <tbody>
            <?php if ($r['per_kelas'] === []): ?>
                <tr><td colspan="5" class="text-center text-muted py-3">Belum ada siswa dengan kelas tujuan.</td></tr>
            <?php endif; ?>
            <?php foreach ($r['per_kelas'] as $k): ?>
                <tr>
                    <td class="fw-semibold"><?= e($k['kelas']) ?></td>
                    <td class="text-center"><?= (int) $k['jumlah'] ?></td>
                    <td class="text-center"><?= (int) $k['naik'] ?></td>
                    <td class="text-center"><?= (int) $k['tinggal'] ?></td>
                    <td class="small">
                        <?= e(implode(', ', array_map(static fn ($asal, $n) => $asal . ': ' . $n, array_keys($k['asal']), $k['asal']))) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<form method="post" action="<?= e(url('/admin/semester/' . $id . '/kenaikan/proses')) ?>"
      data-confirm="Proses kenaikan kelas sekarang? Anggota kelas semester baru dibuat dan status siswa Lulus/Pindah/Keluar diubah.">
    <?= csrf_field() ?>
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <button class="btn btn-success"<?= $r['tanpa_tujuan'] > 0 ? ' disabled' : '' ?>><?= $waktuProses !== null ? 'Proses Ulang' : 'Konfirmasi &amp; Proses' ?></button>
        <a href="<?= e(url('/admin/semester/' . $id . '/kenaikan')) ?>" class="btn btn-outline-secondary">Ubah Pilihan</a>
        <span class="small text-muted">Diproses dalam satu transaksi dan dicatat di audit log.</span>
    </div>
</form>
