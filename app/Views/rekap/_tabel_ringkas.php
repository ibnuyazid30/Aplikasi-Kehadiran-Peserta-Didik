<?php
/**
 * Tabel rekap ringkas per kelas (layar & PDF).
 *
 * @var array $data hasil RekapService::ringkas()
 * @var bool  $pdf
 */
$t = $data['total'];
$tbl = $pdf ? 'tabel ringkas' : 'table table-sm table-bordered table-hover align-middle mb-0 small';
$nonaktif = static fn (array $s): string => $s['status'] !== 'aktif' ? ' <span class="' . ($pdf ? 'tanda' : 'badge text-bg-secondary') . '">' . e(label_status_siswa($s['status'])) . '</span>' : '';
?>
<table class="<?= $tbl ?>">
    <thead<?= $pdf ? '' : ' class="table-light text-center"' ?>>
    <tr>
        <th rowspan="2" style="width:3%">No</th>
        <th rowspan="2" style="width:9%">NIS</th>
        <th rowspan="2" style="width:9%">NISN</th>
        <th rowspan="2">Nama</th>
        <th colspan="4">Hari</th>
        <th rowspan="2" style="width:7%">Total Tidak Hadir</th>
        <th rowspan="2" style="width:7%">% Hadir</th>
        <th colspan="5">Jam Pelajaran</th>
    </tr>
    <tr>
        <?php for ($i = 0; $i < 9; $i++): ?><th style="width:4%"><?= ['S', 'I', 'A', 'D', 'S', 'I', 'A', 'D', 'C'][$i] ?></th><?php endfor; ?>
    </tr>
    </thead>
    <tbody>
    <?php if ($data['baris'] === []): ?>
        <tr><td colspan="15" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
    <?php endif; ?>
    <?php foreach ($data['baris'] as $r): ?>
        <tr>
            <td class="c"><?= (int) $r['no_absen'] ?></td>
            <td><?= e($r['nis'] ?? '') ?></td>
            <td><?= e($r['nisn']) ?></td>
            <td class="nama"><?= e($r['nama']) ?><?= $nonaktif($r) ?></td>
            <?php foreach (['S', 'I', 'A', 'D'] as $st): ?><td class="c"><?= $r[$st] ?: '' ?></td><?php endforeach; ?>
            <td class="c b"><?= $r['tidak_hadir'] ?: '' ?></td>
            <td class="c"><?= e(persen($r['persen'])) ?></td>
            <?php foreach (['S', 'I', 'A', 'D', 'C'] as $st): ?><td class="c"><?= $r['j' . $st] ?: '' ?></td><?php endforeach; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
    <tr class="b">
        <td colspan="4" class="r">Jumlah</td>
        <?php foreach (['S', 'I', 'A', 'D'] as $st): ?><td class="c"><?= (int) $t[$st] ?></td><?php endforeach; ?>
        <td class="c"><?= (int) $t['tidak_hadir'] ?></td>
        <td class="c"><?= e(persen($t['persen'])) ?></td>
        <?php foreach (['S', 'I', 'A', 'D', 'C'] as $st): ?><td class="c"><?= (int) $t['j' . $st] ?></td><?php endforeach; ?>
    </tr>
    </tfoot>
</table>
