<?php
/**
 * Matriks bulanan: baris siswa, kolom tanggal, isi S/I/A/D (layar & PDF).
 *
 * @var array $data hasil RekapService::matriks()
 * @var bool  $pdf
 */
$tbl = $pdf ? 'tabel matriks bulanan' : 'table table-sm table-bordered align-middle mb-0 small matriks';
$label = ['minggu' => 'Minggu', 'libur' => 'Hari libur', 'bukan_sekolah' => 'Bukan hari sekolah', 'luar_semester' => 'Di luar semester', 'masa_depan' => 'Belum berjalan'];
$singkat = [1 => 'Sn', 2 => 'Sl', 3 => 'Rb', 4 => 'Km', 5 => 'Jm', 6 => 'Sb', 7 => 'Mg'];
$arsir = static fn (string $jenis): bool => in_array($jenis, ['minggu', 'libur', 'bukan_sekolah', 'luar_semester'], true);
?>
<table class="<?= $tbl ?>">
    <thead<?= $pdf ? '' : ' class="table-light text-center"' ?>>
    <tr>
        <th rowspan="2">No</th>
        <th rowspan="2">Nama</th>
        <?php foreach ($data['tanggal'] as $tgl => $j): ?>
            <th class="tgl<?= $arsir($j['jenis']) ? ' arsir' : '' ?>"<?= isset($label[$j['jenis']]) ? ' title="' . e($label[$j['jenis']] . ($j['keterangan'] ? ': ' . $j['keterangan'] : '')) . '"' : '' ?>><?= (int) substr($tgl, 8, 2) ?></th>
        <?php endforeach; ?>
        <th colspan="4">Jumlah</th>
        <th rowspan="2">Total</th>
    </tr>
    <tr>
        <?php foreach ($data['tanggal'] as $tgl => $j): ?>
            <th class="tgl hari<?= $arsir($j['jenis']) ? ' arsir' : '' ?>"><?= e($singkat[(int) date('N', strtotime($tgl))]) ?></th>
        <?php endforeach; ?>
        <th>S</th><th>I</th><th>A</th><th>D</th>
    </tr>
    </thead>
    <tbody>
    <?php if ($data['baris'] === []): ?>
        <tr><td colspan="<?= count($data['tanggal']) + 7 ?>">Belum ada siswa di kelas ini.</td></tr>
    <?php endif; ?>
    <?php foreach ($data['baris'] as $r): ?>
        <tr>
            <td class="c"><?= (int) $r['no_absen'] ?></td>
            <td class="nama"><?= e($r['nama']) ?><?= $r['status'] !== 'aktif' ? ' (' . e(label_status_siswa($r['status'])) . ')' : '' ?></td>
            <?php foreach ($data['tanggal'] as $tgl => $j):
                $st = $r['hari'][$tgl] ?? null;
                if ($arsir($j['jenis'])) {
                    $isi = '';
                    $kls = 'arsir';
                } elseif ($st !== null) {
                    $isi = $st;
                    $kls = 'st st-' . strtolower($st);
                } elseif ($j['jenis'] === 'efektif' && !isset($data['terisi'][$tgl])) {
                    $isi = '·';
                    $kls = 'kosong';
                } else {
                    $isi = '';
                    $kls = '';
                }
                ?>
                <td class="c tgl <?= $kls ?>"><?= e($isi) ?></td>
            <?php endforeach; ?>
            <?php foreach (['S', 'I', 'A', 'D'] as $st): ?><td class="c"><?= $r[$st] ?: '' ?></td><?php endforeach; ?>
            <td class="c b"><?= $r['total'] ?: '' ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
    <tr class="b">
        <td colspan="<?= count($data['tanggal']) + 2 ?>" class="r">Jumlah</td>
        <?php foreach (['S', 'I', 'A', 'D'] as $st): ?><td class="c"><?= (int) $data['total'][$st] ?></td><?php endforeach; ?>
        <td class="c"><?= array_sum($data['total']) ?></td>
    </tr>
    </tfoot>
</table>
