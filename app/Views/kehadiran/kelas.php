<?php
/**
 * Data Kehadiran satu kelas per tanggal (Wali Kelas / Admin Koreksi).
 *
 * @var array   $kelas
 * @var ?array  $semester
 * @var string  $tanggal
 * @var string  $sebelum
 * @var string  $sesudah
 * @var ?string $alasanTanggal
 * @var ?array  $harian
 * @var array   $jam          jam_ke => ['jadwal' => ?array, 'sesi' => ?array]
 * @var int     $jumlahSiswa
 * @var string  $peran
 * @var string  $kembali
 */

use App\Core\View;
use App\Models\Semester;

$id = (int) $kelas['id'];
$bisaIsi = $alasanTanggal === null;
$urlHarian = url('/kelas/' . $id . '/kehadiran/harian', ['tanggal' => $tanggal]);

/** Baris info sesi (pengisi, waktu, verifikasi). */
$info = static function (?array $s): string {
    if ($s === null) {
        return '<span class="text-muted">Belum ada pengisi</span>';
    }
    $html = e($s['pengisi_nama']) . ' <span class="text-muted">(' . e(label_peran($s['peran_pengisi'])) . ') &middot; ' . e(waktu_indo($s['updated_at'])) . '</span>';
    if ($s['peran_pengisi'] === 'sekretaris') {
        $html .= ' &middot; ' . ($s['diverifikasi_oleh'] !== null
            ? '<span class="text-success">Diverifikasi ' . e($s['verifikator_nama'] ?? '') . '</span>'
            : '<span class="text-warning-emphasis">Belum diverifikasi</span>');
    }
    return $html;
};
?>
<?php if ($peran === 'admin'): ?>
    <p class="small text-muted mb-1"><a href="<?= e($kembali) ?>">&larr; Koreksi Kehadiran</a></p>
<?php endif; ?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-2">
    <div>
        <h1 class="h4 mb-0">Kelas <?= e($kelas['nama']) ?></h1>
        <div class="small text-muted">
            Wali Kelas: <?= e($kelas['wali_nama'] ?? '-') ?>
            <?php if ($semester !== null): ?> &middot; <?= e(Semester::label($semester)) ?><?php endif; ?>
            &middot; <?= $jumlahSiswa ?> siswa aktif
        </div>
    </div>
    <?php if ($peran === 'admin'): ?><span class="badge text-bg-dark">Mode Koreksi Admin</span><?php endif; ?>
</div>

<?= View::partial('wali/_nav', ['kelas' => $kelas, 'aktif' => 'kehadiran']) ?>

<form method="get" action="<?= e(url('/kelas/' . $id . '/kehadiran')) ?>" class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('/kelas/' . $id . '/kehadiran', ['tanggal' => $sebelum])) ?>" aria-label="Hari sebelumnya">&lsaquo;</a>
    <input type="date" name="tanggal" value="<?= e($tanggal) ?>" max="<?= e(today()) ?>" class="form-control form-control-sm w-auto" aria-label="Tanggal" onchange="this.form.submit()">
    <?php if ($sesudah <= today()): ?>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('/kelas/' . $id . '/kehadiran', ['tanggal' => $sesudah])) ?>" aria-label="Hari berikutnya">&rsaquo;</a>
    <?php endif; ?>
    <?php if ($tanggal !== today()): ?>
        <a class="btn btn-sm btn-link" href="<?= e(url('/kelas/' . $id . '/kehadiran')) ?>">Hari ini</a>
    <?php endif; ?>
    <noscript><button class="btn btn-sm btn-outline-secondary">Tampilkan</button></noscript>
    <span class="fw-semibold ms-1"><?= e(tanggal_indo($tanggal, true)) ?></span>
</form>

<?php if (!$bisaIsi): ?>
    <div class="alert alert-secondary py-2 small"><?= e($alasanTanggal) ?> Data hanya bisa dilihat.</div>
<?php endif; ?>

<?php
/** Satu baris sesi (judul HTML, sesi, URL form, boleh isi). */
$baris = static function (string $judulHtml, ?array $s, string $url, bool $boleh) use ($info, $kelas, $tanggal): string {
    ob_start(); ?>
    <div class="list-group-item">
        <div class="row g-2 align-items-center">
            <div class="col-12 col-md-4"><?= $judulHtml ?></div>
            <div class="col-7 col-md-2">
                <?= View::partial('kehadiran/_label_sesi', ['sesi' => $s]) ?>
                <?php if ($s !== null): ?><div class="small text-muted"><?= (int) $s['jumlah_tidak_hadir'] ?> tidak hadir</div><?php endif; ?>
            </div>
            <div class="col-5 col-md-2 order-md-last d-flex flex-wrap justify-content-end gap-1">
                <?= View::partial('kehadiran/_aksi_sesi', ['sesi' => $s, 'url' => $url, 'bisaIsi' => $boleh, 'kelas' => $kelas, 'tanggal' => $tanggal]) ?>
            </div>
            <div class="col-12 col-md-4 small"><?= $info($s) ?></div>
        </div>
    </div>
    <?php return (string) ob_get_clean();
};
?>
<div class="list-group shadow-sm">
    <?= $baris('<strong>Harian</strong><div class="small text-muted">Status awal untuk semua jam</div>', $harian, $urlHarian, $bisaIsi) ?>
    <?php if ($jam === []): ?>
        <div class="list-group-item small text-muted">Tidak ada jadwal pelajaran pada hari ini.</div>
    <?php endif; ?>
    <?php foreach ($jam as $jamKe => $row):
        $j = $row['jadwal'];
        $judul = '<strong>Jam ke-' . (int) $jamKe . '</strong>';
        if ($j !== null) {
            $judul .= ' <span class="small text-muted">' . e(substr($j['jam_mulai'], 0, 5)) . '&ndash;' . e(substr($j['jam_selesai'], 0, 5)) . '</span>'
                . '<div class="small">' . e($j['mapel']) . ' &middot; <span class="text-muted">' . e($j['guru']) . '</span></div>';
        } else {
            $judul .= '<div class="small text-muted">Tidak ada di jadwal</div>';
        }
        echo $baris($judul, $row['sesi'], url('/kelas/' . $id . '/kehadiran/jam/' . (int) $jamKe, ['tanggal' => $tanggal]), $bisaIsi && $j !== null);
    endforeach; ?>
</div>
<p class="small text-muted mt-2 mb-0">
    Wali Kelas dan Admin dapat mengisi atau mengoreksi semua sesi kelas ini. Koreksi atas input Sekretaris atau Guru Mapel
    menyimpan versi lama di audit log. "Verifikasi" menandai input Sekretaris sudah diperiksa tanpa mengubah datanya.
</p>
