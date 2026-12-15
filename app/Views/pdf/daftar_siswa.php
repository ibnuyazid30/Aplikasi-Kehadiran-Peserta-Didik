<?php
/**
 * @var array $kelas
 * @var array $semester
 * @var list<array> $siswa
 * @var array $ttdKiri
 * @var array $sekolah
 * @var string $tanggalCetak
 */

use App\Core\View;

$l = count(array_filter($siswa, static fn ($s) => $s['jenis_kelamin'] === 'L'));
$p = count($siswa) - $l;
?>
<?= View::partial('pdf/_info', ['baris' => [
    'Kelas'         => $kelas['nama'],
    'Semester / TA' => $semester['semester'] . ' / ' . $semester['tahun_ajaran'],
    'Wali Kelas'    => $kelas['wali_nama'] ?? '-',
    'Tanggal cetak' => $tanggalCetak,
]]) ?>
<table class="tabel">
    <thead><tr><th style="width:8%">No Absen</th><th style="width:16%">NIS</th><th style="width:16%">NISN</th><th>Nama</th><th style="width:7%">L/P</th></tr></thead>
    <tbody>
    <?php if ($siswa === []): ?><tr><td colspan="5" class="c">Belum ada siswa di kelas ini.</td></tr><?php endif; ?>
    <?php foreach ($siswa as $s): ?>
        <tr>
            <td class="c"><?= (int) $s['no_absen'] ?></td>
            <td><?= e($s['nis'] ?? '') ?></td>
            <td><?= e($s['nisn']) ?></td>
            <td><?= e($s['nama']) ?><?= $s['status'] !== 'aktif' ? ' <span class="tanda">(' . e(label_status_siswa($s['status'])) . ')</span>' : '' ?></td>
            <td class="c"><?= e($s['jenis_kelamin']) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<div class="keterangan">Jumlah: Laki-laki <?= $l ?>, Perempuan <?= $p ?>, Total <?= count($siswa) ?> siswa.</div>
<?= View::partial('pdf/_ttd', ['ttdKiri' => $ttdKiri, 'sekolah' => $sekolah, 'tanggalCetak' => $tanggalCetak]) ?>
