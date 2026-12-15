<?php
/**
 * PDF Laporan Statistik: filter, kartu ringkas, tabel utama, siswa perlu perhatian, grafik.
 *
 * @var array  $filter     label => nilai
 * @var array  $keaktifan
 * @var array  $absensi
 * @var array  $grafik     nama => ['judul', 'src']
 * @var string $tanggalCetak
 */

use App\Core\View;

$t = $keaktifan['total'];
$a = $absensi['total'];
$info = $filter + ['Tanggal cetak' => $tanggalCetak];
$tampilGrafik = static function (string $nama) use ($grafik): string {
    if (!isset($grafik[$nama])) {
        return '';
    }
    return '<div class="grafik"><div class="b">' . e($grafik[$nama]['judul']) . '</div><img src="' . $grafik[$nama]['src'] . '" alt=""></div>';
};
?>
<style>
    h2 { font-size: 11px; margin: 12px 0 4px; }
    .grafik { margin: 6px 0 10px; page-break-inside: avoid; text-align: center; }
    .grafik img { max-width: 100%; max-height: 300px; }
    table.kartu { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
    table.kartu td { border: 1px solid #999; padding: 4px 6px; width: 25%; vertical-align: top; }
    table.kartu .n { font-size: 13px; font-weight: bold; }
    table.kartu .l { font-size: 7.5px; color: #444; }
</style>

<?= View::partial('pdf/_info', ['baris' => $info]) ?>

<h2>A. Keaktifan Pengisian</h2>
<table class="kartu">
    <tr>
        <td><div class="l">Pengisian per jam</div><div class="n"><?= e(persen($t['persen_jam'])) ?></div><div class="l"><?= $t['jam_terisi'] ?> / <?= $t['jam_seharusnya'] ?> sesi</div></td>
        <td><div class="l">Pengisian harian</div><div class="n"><?= e(persen($t['persen_harian'])) ?></div><div class="l"><?= $t['harian_terisi'] ?> / <?= $t['harian_seharusnya'] ?> sesi</div></td>
        <td><div class="l">Sesi belum diisi</div><div class="n"><?= angka($t['belum']) ?></div><div class="l"><?= $t['belum_jam'] ?> per jam, <?= $t['belum_harian'] ?> harian</div></td>
        <td><div class="l">Tepat waktu</div><div class="n"><?= e(persen($t['persen_tepat'])) ?></div><div class="l">diisi pada hari yang sama</div></td>
    </tr>
</table>

<table class="tabel">
    <thead>
    <tr><th>No</th><th>Kelas</th><th>Wali Kelas</th><th>% Jam</th><th>% Harian</th><th>% Gabungan</th><th>% Tepat Waktu</th><th>% Guru</th><th>% Sekretaris</th><th>% Wali/Admin</th><th>Belum</th><th>Label</th></tr>
    </thead>
    <tbody>
    <?php if ($keaktifan['kelas'] === []): ?><tr><td colspan="12" class="c">Tidak ada kelas.</td></tr><?php endif; ?>
    <?php foreach ($keaktifan['kelas'] as $r): ?>
        <tr>
            <td class="c"><?= $r['peringkat'] ?></td>
            <td><?= e($r['nama']) ?></td>
            <td><?= e($r['wali']) ?></td>
            <td class="r"><?= e(persen($r['persen_jam'])) ?></td>
            <td class="r"><?= e(persen($r['persen_harian'])) ?></td>
            <td class="r b"><?= e(persen($r['persen'])) ?></td>
            <td class="r"><?= e(persen($r['persen_tepat'])) ?></td>
            <td class="r"><?= e(persen($r['komposisi']['guru'])) ?></td>
            <td class="r"><?= e(persen($r['komposisi']['sekretaris'])) ?></td>
            <td class="r"><?= e(persen($r['komposisi']['wali'])) ?></td>
            <td class="r"><?= angka($r['belum']) ?></td>
            <td class="c"><?= e($r['label']) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<div class="keterangan">Label dari pengisian gabungan (jam + harian): Rajin &ge; <?= (int) $keaktifan['ambang']['rajin'] ?>%, Cukup <?= (int) $keaktifan['ambang']['cukup'] ?>&ndash;<?= (int) $keaktifan['ambang']['rajin'] - 1 ?>%, Kurang &lt; <?= (int) $keaktifan['ambang']['cukup'] ?>%. Komposisi pengisi dihitung dari sesi yang terisi.</div>
<?= $tampilGrafik('peringkat') ?>
<?= $tampilGrafik('tren_pengisian') ?>

<h2>B. Rekap Absensi</h2>
<table class="kartu">
    <tr>
        <td><div class="l">Kehadiran (periode)</div><div class="n"><?= e(persen($a['persen'])) ?></div><div class="l">hari terisi saja</div></td>
        <td><div class="l">Sakit / Izin</div><div class="n"><?= angka($a['S']) ?> / <?= angka($a['I']) ?></div><div class="l">siswa-hari</div></td>
        <td><div class="l">Alpa / Dispensasi</div><div class="n"><?= angka($a['A']) ?> / <?= angka($a['D']) ?></div><div class="l">siswa-hari</div></td>
        <td><div class="l">Cabut</div><div class="n"><?= angka($a['C']) ?></div><div class="l">jam pelajaran</div></td>
    </tr>
</table>

<table class="tabel">
    <thead>
    <tr><th>No</th><th>Kelas</th><th>Siswa</th><th>Hari Terisi</th><th>% Kehadiran</th><th>Hari S</th><th>Hari I</th><th>Hari A</th><th>Hari D</th><th>Jam C</th><th>Catatan</th></tr>
    </thead>
    <tbody>
    <?php foreach ($absensi['kelas'] as $i => $r): ?>
        <tr>
            <td class="c"><?= $i + 1 ?></td>
            <td><?= e($r['nama']) ?></td>
            <td class="r"><?= $r['jumlah_siswa'] ?></td>
            <td class="r"><?= $r['hari_terisi'] ?></td>
            <td class="r b"><?= e(persen($r['persen'])) ?></td>
            <?php foreach (['S', 'I', 'A', 'D', 'C'] as $st): ?><td class="r"><?= angka($r[$st]) ?></td><?php endforeach; ?>
            <td><?= $r['catatan'] ? 'Pengisian ' . e(persen($r['pengisian'])) . ' (&lt; 70%)' : '' ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<div class="keterangan">% kehadiran = (siswa-hari terisi − siswa-hari tidak hadir) ÷ siswa-hari terisi × 100, memakai aturan hitung harian. Jam C dihitung terpisah.</div>
<?= $tampilGrafik('kehadiran') ?>
<?= $tampilGrafik('tren_kehadiran') ?>
<?= $tampilGrafik('komposisi') ?>

<h2>C. Siswa Perlu Perhatian</h2>
<table style="width:100%"><tr>
<?php foreach (['alpa' => ['Alpa Terbanyak', 'Hari A'], 'cabut' => ['Cabut Terbanyak', 'Jam C']] as $kk => [$judul, $kolom]): ?>
    <td style="width:50%; vertical-align:top; padding-right:6px">
        <div class="b"><?= e($judul) ?></div>
        <table class="tabel">
            <thead><tr><th>No</th><th>Nama</th><th>Kelas</th><th><?= e($kolom) ?></th></tr></thead>
            <tbody>
            <?php if ($absensi[$kk] === []): ?><tr><td colspan="4" class="c">Tidak ada.</td></tr><?php endif; ?>
            <?php foreach ($absensi[$kk] as $i => $s): ?>
                <tr><td class="c"><?= $i + 1 ?></td><td><?= e($s['nama']) ?></td><td><?= e($s['kelas']) ?></td><td class="r"><?= (int) $s['jumlah'] ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </td>
<?php endforeach; ?>
</tr></table>
