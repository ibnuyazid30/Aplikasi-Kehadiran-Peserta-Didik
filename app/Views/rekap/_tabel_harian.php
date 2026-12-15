<?php
/**
 * Rekap harian: jam pelajaran yang tidak dihadiri setiap siswa pada satu tanggal (layar & PDF).
 *
 * @var array $data hasil RekapService::harian()
 * @var bool  $pdf
 * @var bool  $semua
 */
$tbl = $pdf ? 'tabel matriks rekap-jam' : 'table table-sm table-bordered align-middle mb-0 small matriks rekap-jam';
$label = ['minggu' => 'hari Minggu', 'libur' => 'hari libur', 'bukan_sekolah' => 'bukan hari sekolah', 'luar_semester' => 'di luar rentang semester', 'masa_depan' => 'belum berjalan'];
$jenis = $data['jenis']['jenis'];
$jam = $data['jam'];
$kolom = count($jam) + 6;
// PDF: No 4%, NIS 9%, Nama 17%, Status Harian 6%, Jml 4%, Keterangan 22%, sisanya dibagi ke kolom jam.
$w = static fn (float $persen): string => $pdf ? ' style="width:' . number_format($persen, 2, '.', '') . '%"' : '';
$wJam = $jam !== [] ? (100 - 4 - 9 - 17 - 6 - 4 - 22) / count($jam) : 0;
?>
<table class="<?= $tbl ?>">
    <thead<?= $pdf ? '' : ' class="table-light text-center"' ?>>
    <tr>
        <th rowspan="2"<?= $w(4) ?>>No</th>
        <th rowspan="2"<?= $w(9) ?>>NIS</th>
        <th rowspan="2"<?= $w(17) ?>>Nama</th>
        <?php if ($jam !== []): ?><th colspan="<?= count($jam) ?>">Jam ke-</th><?php endif; ?>
        <th rowspan="2"<?= $w(6) ?>>Status Harian</th>
        <th rowspan="2"<?= $w(4) ?>>Jml Jam</th>
        <th rowspan="2"<?= $w(22) ?>>Keterangan</th>
    </tr>
    <tr>
        <?php foreach ($jam as $ke => $j): ?>
            <th class="tgl jam"<?= $w($wJam) ?>><?= (int) $ke ?>
                <div class="jam-info"><?= e(str_replace(':', '.', $j['mulai'])) ?><?= $pdf ? '<br>' : '–' ?><?= e(str_replace(':', '.', $j['selesai'])) ?></div>
                <div class="jam-info b"><?= e($j['mapel'] ?? '-') ?></div>
            </th>
        <?php endforeach; ?>
    </tr>
    </thead>
    <tbody>
    <?php if ($jenis !== 'efektif'): ?>
        <tr><td colspan="<?= $kolom ?>" class="c">Tanggal ini <?= e($label[$jenis] ?? $jenis) ?><?= $data['jenis']['keterangan'] ? ': ' . e($data['jenis']['keterangan']) : '' ?>; tidak ada kegiatan belajar yang direkap.</td></tr>
    <?php elseif ($jam === []): ?>
        <tr><td colspan="<?= $kolom ?>" class="c">Jam pelajaran untuk hari ini belum diatur.</td></tr>
    <?php elseif ($data['baris'] === []): ?>
        <tr><td colspan="<?= $kolom ?>" class="c"><?= $data['jumlah_siswa'] === 0 ? 'Belum ada siswa di kelas ini.' : 'Tidak ada siswa yang tidak hadir pada tanggal ini.' ?></td></tr>
    <?php else: ?>
        <?php foreach ($data['baris'] as $r): ?>
            <tr>
                <td class="c"><?= (int) $r['no_absen'] ?></td>
                <td><?= e($r['nis'] ?? '') ?></td>
                <td class="nama"><?= e($r['nama']) ?><?= $r['status'] !== 'aktif' ? ' (' . e(label_status_siswa($r['status'])) . ')' : '' ?></td>
                <?php foreach ($jam as $ke => $j):
                    $st = $r['jam'][$ke] ?? null;
                    if ($st !== null) {
                        [$isi, $kls] = [$st, 'st st-' . strtolower($st)];
                    } elseif (!$j['terisi']) {
                        [$isi, $kls] = ['–', 'belum'];
                    } else {
                        [$isi, $kls] = ['', ''];
                    }
                    ?>
                    <td class="c tgl <?= $kls ?>"><?= e($isi) ?></td>
                <?php endforeach; ?>
                <?php if ($r['harian'] !== null): ?>
                    <td class="c st st-<?= e(strtolower($r['harian'])) ?>"><?= e($r['harian']) ?></td>
                <?php elseif (!$data['hari_terisi']): ?>
                    <td class="c belum">–</td>
                <?php else: ?>
                    <td></td>
                <?php endif; ?>
                <td class="c b"><?= $r['jumlah_jam'] ?: '' ?></td>
                <td class="ket"><?= e(implode('; ', $r['keterangan'])) ?></td>
            </tr>
        <?php endforeach; ?>
    <?php endif; ?>
    </tbody>
    <?php if ($jenis === 'efektif' && $jam !== [] && $data['baris'] !== []): ?>
        <tfoot>
        <tr class="b">
            <td colspan="3" class="r">Jumlah tidak hadir</td>
            <?php foreach ($jam as $ke => $j): ?><td class="c"><?= $j['terisi'] ? (int) $data['total_jam'][$ke] : '–' ?></td><?php endforeach; ?>
            <td colspan="3"></td>
        </tr>
        </tfoot>
    <?php endif; ?>
</table>
