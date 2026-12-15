<?php
/**
 * PDF rekap kelas: ringkas / matriks / cabut.
 *
 * @var array  $kelas
 * @var array  $semester
 * @var string $jenis
 * @var string $periode
 * @var array  $data
 * @var array  $ttdKiri
 * @var array  $sekolah
 * @var string $tanggalCetak
 */

use App\Core\View;
use App\Models\Semester;

$info = [
    'Kelas'          => $kelas['nama'],
    'Semester / TA'  => $semester['semester'] . ' / ' . $semester['tahun_ajaran'],
    'Wali Kelas'     => $kelas['wali_nama'] ?? '-',
    'Periode'        => $periode,
];
if ($jenis === 'harian' && $data['jenis']['jenis'] === 'efektif') {
    $info['Jam terisi'] = $data['jam_terisi'] . ' dari ' . count($data['jam']) . ' jam';
    $info['Tanggal cetak'] = $tanggalCetak;
} elseif ($jenis === 'ringkas') {
    $info['Hari terisi'] = $data['hari_terisi'] . ' dari ' . $data['hari_efektif'] . ' hari efektif';
    $info['Tanggal cetak'] = $tanggalCetak;
} else {
    $info['Tanggal cetak'] = $tanggalCetak;
}
?>
<?= View::partial('pdf/_info', ['baris' => $info]) ?>

<?php if ($jenis === 'ringkas'): ?>
    <?= View::partial('rekap/_tabel_ringkas', ['data' => $data, 'pdf' => true]) ?>
    <?= View::partial('rekap/_keterangan', ['kode' => ['S', 'I', 'A', 'D', 'C'], 'pdf' => true,
        'tambahan' => ['% Hadir = (hari terisi − hari tidak hadir) ÷ hari terisi × 100', 'Jam C tidak mengubah status harian']]) ?>
    <?php if ($data['hari_efektif'] > 0 && $data['hari_terisi'] / $data['hari_efektif'] < 0.7): ?>
        <div class="catatan">Catatan: tingkat pengisian kelas ini di bawah 70%; data mungkin belum lengkap.</div>
    <?php endif; ?>
<?php elseif ($jenis === 'harian'): ?>
    <?= View::partial('rekap/_tabel_harian', ['data' => $data, 'pdf' => true, 'semua' => $semua]) ?>
    <?= View::partial('rekap/_keterangan', ['kode' => ['S', 'I', 'A', 'D', 'C'], 'pdf' => true,
        'tambahan' => ['kosong = hadir', '– = jam belum diisi', 'Status Harian: C tidak mengubah status harian',
            $semua ? 'semua siswa ditampilkan' : 'hanya siswa yang tidak hadir minimal 1 jam atau tidak hadir harian']]) ?>
<?php elseif ($jenis === 'mingguan'): ?>
    <?= View::partial('rekap/_tabel_mingguan', ['data' => $data, 'pdf' => true]) ?>
    <?= View::partial('rekap/_keterangan', ['kode' => ['S', 'I', 'A', 'D', 'C'], 'pdf' => true,
        'tambahan' => ['kosong = hadir', '– = belum diisi', 'Hr = status harian (C tidak mengubah status harian)', 'kolom berarsir = libur / di luar semester']]) ?>
<?php elseif ($jenis === 'matriks'): ?>
    <?= View::partial('rekap/_tabel_matriks', ['data' => $data, 'pdf' => true]) ?>
    <?= View::partial('rekap/_keterangan', ['kode' => ['S', 'I', 'A', 'D'], 'pdf' => true,
        'tambahan' => ['kolom berarsir = Minggu / hari libur / bukan hari sekolah / di luar semester', '· = belum diisi']]) ?>
<?php else: ?>
    <?= View::partial('rekap/_tabel_cabut', ['cabut' => $data['cabut'], 'pdf' => true]) ?>
    <?= View::partial('rekap/_keterangan', ['kode' => ['C'], 'pdf' => true]) ?>
<?php endif; ?>

<?= View::partial('pdf/_ttd', ['ttdKiri' => $ttdKiri, 'sekolah' => $sekolah, 'tanggalCetak' => $tanggalCetak]) ?>
