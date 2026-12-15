<?php
/**
 * @var array $log
 * @var bool $adaGagal
 */

use App\Services\CsvImportService;
?>
<p class="small text-muted mb-1"><a href="<?= e(url('/admin/import', ['jenis' => $log['jenis']])) ?>">&larr; Import CSV</a></p>
<h1 class="h4 mb-1">Hasil Import <?= e(CsvImportService::LABEL[$log['jenis']] ?? $log['jenis']) ?></h1>
<p class="small text-muted mb-3"><?= e($log['nama_file']) ?> &middot; <?= e(waktu_indo($log['created_at'])) ?> &middot; <?= (int) $log['total_baris'] ?> baris</p>

<div class="row g-3 mb-3">
    <?php foreach (['berhasil' => ['Ditambahkan', ''], 'diperbarui' => ['Diperbarui', ''], 'gagal' => ['Gagal', 'text-danger']] as $k => [$label, $warna]): ?>
        <div class="col-4 col-md-3 col-xl-2">
            <div class="card shadow-sm text-center h-100">
                <div class="card-body py-3">
                    <div class="fs-3 fw-semibold<?= (int) $log[$k] > 0 && $warna !== '' ? ' ' . $warna : '' ?>"><?= (int) $log[$k] ?></div>
                    <div class="small text-muted"><?= $label ?></div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php if ((int) $log['gagal'] > 0): ?>
    <?php if ($adaGagal): ?>
        <a href="<?= e(url('/admin/import/hasil/' . (int) $log['id'] . '/gagal')) ?>" class="btn btn-outline-danger">Unduh CSV Baris Gagal</a>
        <p class="small text-muted mt-2">Berisi data asli dan alasan gagal. File dihapus dari server setelah diunduh (atau setelah 24 jam).</p>
    <?php else: ?>
        <p class="small text-muted">File baris gagal sudah diunduh atau kedaluwarsa.</p>
    <?php endif; ?>
<?php endif; ?>

<div class="mt-3 d-flex flex-wrap gap-2">
    <a href="<?= e(url('/admin/import', ['jenis' => $log['jenis']])) ?>" class="btn btn-primary">Import Lagi</a>
    <?php $daftar = ['guru' => '/admin/guru', 'siswa' => '/admin/siswa', 'mapel' => '/admin/mapel', 'kelas' => '/admin/kelas'][$log['jenis']] ?? null; ?>
    <?php if ($daftar !== null): ?>
        <a href="<?= e(url($daftar)) ?>" class="btn btn-outline-secondary">Lihat Data <?= e(CsvImportService::LABEL[$log['jenis']]) ?></a>
    <?php endif; ?>
</div>
