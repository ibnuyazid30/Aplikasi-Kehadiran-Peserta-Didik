<?php
/**
 * Rekap mingguan: Senin s.d. Jumat/Sabtu, setiap hari dirinci per jam pelajaran + status harian (layar & PDF).
 *
 * @var array $data hasil RekapService::mingguan()
 * @var bool  $pdf
 */
$tbl = $pdf ? 'tabel matriks rekap-jam mingguan' : 'table table-sm table-bordered align-middle mb-0 small matriks rekap-jam mingguan';
$label = ['minggu' => 'Minggu', 'libur' => 'Libur', 'bukan_sekolah' => 'Bukan hari sekolah', 'luar_semester' => 'Di luar semester'];
$arsir = static fn (string $jenis): bool => isset($label[$jenis]);
$singkat = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
// Setiap hari: kolom per jam (minimal satu kolom) + kolom Hr.
$lebar = static fn (array $h): int => max(1, count($h['jam'])) + 1;
$kolom = 2 + array_sum(array_map($lebar, $data['hari'])) + 6;
// PDF: lebar kolom dibagi rata (No 2,5%, Nama 11%, 6 kolom total @2,6%, sisanya untuk kolom jam & Hr).
$w = static fn (float $persen): string => $pdf ? ' style="width:' . number_format($persen, 2, '.', '') . '%"' : '';
$wJam = ($kolom - 8) > 0 ? (100 - 2.5 - 11 - 6 * 2.6) / ($kolom - 8) : 2;
?>
<table class="<?= $tbl ?>">
    <thead<?= $pdf ? '' : ' class="table-light text-center"' ?>>
    <tr>
        <th rowspan="3"<?= $w(2.5) ?>>No</th>
        <th rowspan="3"<?= $w(11) ?>>Nama</th>
        <?php foreach ($data['hari'] as $h): ?>
            <th colspan="<?= $lebar($h) ?>" class="hari-awal<?= $arsir($h['jenis']) ? ' arsir' : '' ?>">
                <?= e($singkat[$h['hari']]) ?>, <?= (int) substr($h['tanggal'], 8, 2) ?>/<?= (int) substr($h['tanggal'], 5, 2) ?>
                <?php if ($arsir($h['jenis'])): ?><div class="jam-info"><?= e($label[$h['jenis']] . ($h['keterangan'] ? ': ' . $h['keterangan'] : '')) ?></div><?php endif; ?>
            </th>
        <?php endforeach; ?>
        <th colspan="5">Jam tidak hadir</th>
        <th rowspan="3"<?= $w(2.6) ?>>Hari tdk hadir</th>
    </tr>
    <tr>
        <?php foreach ($data['hari'] as $h): ?>
            <?php if ($h['jam'] === []): ?>
                <th rowspan="2" class="tgl hari-awal arsir"<?= $w($wJam) ?>>–</th>
            <?php else: ?>
                <?php $pertama = true; foreach ($h['jam'] as $ke => $j): ?>
                    <th class="tgl<?= $pertama ? ' hari-awal' : '' ?><?= $arsir($h['jenis']) ? ' arsir' : '' ?>"<?= $pdf ? $w($wJam) : ' title="' . e($j['mulai'] . '–' . $j['selesai'] . ($j['mapel'] ? ' ' . $j['mapel'] : '')) . '"' ?>><?= (int) $ke ?></th>
                <?php $pertama = false; endforeach; ?>
            <?php endif; ?>
            <th rowspan="2" class="tgl hr<?= $arsir($h['jenis']) ? ' arsir' : '' ?>"<?= $w($wJam) ?>>Hr</th>
        <?php endforeach; ?>
        <?php foreach (['S', 'I', 'A', 'D', 'C'] as $st): ?><th rowspan="2"<?= $w(2.6) ?>><?= $st ?></th><?php endforeach; ?>
    </tr>
    <tr>
        <?php foreach ($data['hari'] as $h): ?>
            <?php $pertama = true; foreach ($h['jam'] as $ke => $j): ?>
                <th class="tgl hari mapel<?= $pertama ? ' hari-awal' : '' ?><?= $arsir($h['jenis']) ? ' arsir' : '' ?>"><?= e($j['mapel'] ?? '') ?></th>
            <?php $pertama = false; endforeach; ?>
        <?php endforeach; ?>
    </tr>
    </thead>
    <tbody>
    <?php if ($data['baris'] === []): ?>
        <tr><td colspan="<?= $kolom ?>">Belum ada siswa di kelas ini.</td></tr>
    <?php endif; ?>
    <?php foreach ($data['baris'] as $r): ?>
        <tr>
            <td class="c"><?= (int) $r['no_absen'] ?></td>
            <td class="nama"><?= e($r['nama']) ?><?= $r['status'] !== 'aktif' ? ' (' . e(label_status_siswa($r['status'])) . ')' : '' ?></td>
            <?php foreach ($data['hari'] as $h):
                $t = $h['tanggal'];
                $efektif = $h['jenis'] === 'efektif';
                $daftarJam = $h['jam'] === [] ? [0 => null] : $h['jam'];
                $pertama = true;
                foreach ($daftarJam as $ke => $j):
                    $st = $r['jam'][$t][$ke] ?? null;
                    if ($arsir($h['jenis']) || $j === null) {
                        [$isi, $kls] = ['', 'arsir'];
                    } elseif ($st !== null) {
                        [$isi, $kls] = [$st, 'st st-' . strtolower($st)];
                    } elseif ($efektif && !$j['terisi']) {
                        [$isi, $kls] = ['–', 'belum'];
                    } else {
                        [$isi, $kls] = ['', ''];
                    }
                    ?>
                    <td class="c tgl<?= $pertama ? ' hari-awal' : '' ?> <?= $kls ?>"><?= e($isi) ?></td>
                <?php $pertama = false; endforeach;
                $hr = $r['harian'][$t] ?? null;
                if ($arsir($h['jenis'])) {
                    [$isi, $kls] = ['', 'arsir'];
                } elseif ($hr !== null) {
                    [$isi, $kls] = [$hr, 'st st-' . strtolower($hr)];
                } elseif ($efektif && !$h['terisi']) {
                    [$isi, $kls] = ['–', 'belum'];
                } else {
                    [$isi, $kls] = ['', ''];
                }
                ?>
                <td class="c tgl hr <?= $kls ?>"><?= e($isi) ?></td>
            <?php endforeach; ?>
            <?php foreach (['S', 'I', 'A', 'D', 'C'] as $st): ?><td class="c"><?= $r['j' . $st] ?: '' ?></td><?php endforeach; ?>
            <td class="c b"><?= $r['hari_tidak_hadir'] ?: '' ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
    <tr class="b">
        <td colspan="<?= $kolom - 6 ?>" class="r">Jumlah</td>
        <?php foreach (['S', 'I', 'A', 'D', 'C'] as $st): ?><td class="c"><?= (int) $data['total']['j' . $st] ?></td><?php endforeach; ?>
        <td class="c"><?= (int) $data['total']['hari'] ?></td>
    </tr>
    </tfoot>
</table>
