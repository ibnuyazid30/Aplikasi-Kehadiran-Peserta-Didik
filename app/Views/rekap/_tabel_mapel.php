<?php
/**
 * Tabel rekap per mapel (jam pelajaran) per siswa (layar & PDF).
 *
 * @var array $data hasil RekapService::perMapel()
 * @var bool  $pdf
 */
$tbl = $pdf ? 'tabel' : 'table table-sm table-bordered table-hover align-middle mb-0 small';
?>
<table class="<?= $tbl ?>">
    <thead<?= $pdf ? '' : ' class="table-light text-center"' ?>>
    <tr>
        <th rowspan="2" style="width:5%">No</th>
        <th rowspan="2">NIS/NISN</th>
        <th rowspan="2">Nama</th>
        <th colspan="5">Jumlah Jam Tidak Hadir</th>
        <th rowspan="2">Total</th>
        <th rowspan="2">% Hadir</th>
    </tr>
    <tr><th style="width:6%">S</th><th style="width:6%">I</th><th style="width:6%">A</th><th style="width:6%">D</th><th style="width:6%">C</th></tr>
    </thead>
    <tbody>
    <?php if ($data['baris'] === []): ?>
        <tr><td colspan="10">Belum ada siswa di kelas ini.</td></tr>
    <?php endif; ?>
    <?php foreach ($data['baris'] as $r): ?>
        <tr>
            <td class="c"><?= (int) $r['no_absen'] ?></td>
            <td><?= e($r['nis'] ?? $r['nisn']) ?></td>
            <td class="nama"><?= e($r['nama']) ?><?= $r['status'] !== 'aktif' ? ' (' . e(label_status_siswa($r['status'])) . ')' : '' ?></td>
            <?php foreach (['S', 'I', 'A', 'D', 'C'] as $st): ?><td class="c<?= $st === 'C' && $r[$st] > 0 ? ' b' : '' ?>"><?= $r[$st] ?: '' ?></td><?php endforeach; ?>
            <td class="c b"><?= $r['total'] ?: '' ?></td>
            <td class="c"><?= e(persen($r['persen'])) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
    <tr class="b">
        <td colspan="3" class="r">Jumlah</td>
        <?php foreach (['S', 'I', 'A', 'D', 'C'] as $st): ?><td class="c"><?= (int) $data['total'][$st] ?></td><?php endforeach; ?>
        <td class="c"><?= (int) $data['total']['total'] ?></td>
        <td></td>
    </tr>
    </tfoot>
</table>
