<?php
/**
 * PDF rekap per mata pelajaran.
 *
 * @var array  $kelas
 * @var array  $semester
 * @var array  $pilihan
 * @var string $periode
 * @var array  $data
 * @var array  $ttdKiri
 * @var array  $sekolah
 * @var string $tanggalCetak
 */

use App\Core\View;
?>
<?= View::partial('pdf/_info', ['baris' => [
    'Mata Pelajaran' => $pilihan['mapel_nama'],
    'Kelas'          => $kelas['nama'],
    'Guru'           => $ttdKiri['nama'],
    'Semester / TA'  => $semester['semester'] . ' / ' . $semester['tahun_ajaran'],
    'Periode'        => $periode,
    'Pertemuan'      => $data['pertemuan_terisi'] . ' terisi dari ' . $data['pertemuan_jadwal'] . ' jam terjadwal',
    'Tanggal cetak'  => $tanggalCetak,
]]) ?>
<?= View::partial('rekap/_tabel_mapel', ['data' => $data, 'pdf' => true]) ?>
<?= View::partial('rekap/_keterangan', ['kode' => ['S', 'I', 'A', 'D', 'C'], 'pdf' => true,
    'tambahan' => ['% Hadir = (pertemuan terisi − jam tidak hadir) ÷ pertemuan terisi × 100']]) ?>
<?= View::partial('pdf/_ttd', ['ttdKiri' => $ttdKiri, 'sekolah' => $sekolah, 'tanggalCetak' => $tanggalCetak]) ?>
