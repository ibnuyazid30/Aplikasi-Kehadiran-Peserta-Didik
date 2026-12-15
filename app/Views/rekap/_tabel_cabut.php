<?php
/**
 * Daftar siswa dengan Cabut (C) terbanyak (layar & PDF).
 *
 * @var list<array> $cabut
 * @var bool $pdf
 */
$tbl = $pdf ? 'tabel' : 'table table-sm table-bordered align-middle mb-0 small';
?>
<table class="<?= $tbl ?>">
    <thead<?= $pdf ? '' : ' class="table-light text-center"' ?>>
    <tr><th>Peringkat</th><th>No Absen</th><th>Nama</th><th>Jumlah Jam C</th><th>Jumlah Hari</th><th>Mata Pelajaran</th></tr>
    </thead>
    <tbody>
    <?php if ($cabut === []): ?>
        <tr><td colspan="6" class="c">Tidak ada siswa dengan status Cabut pada periode ini.</td></tr>
    <?php endif; ?>
    <?php $peringkat = 0; $sebelum = null; foreach ($cabut as $i => $r):
        if ($sebelum !== (int) $r['jumlah']) {
            $peringkat = $i + 1;
            $sebelum = (int) $r['jumlah'];
        } ?>
        <tr>
            <td class="c"><?= $peringkat ?></td>
            <td class="c"><?= $r['no_absen'] !== null ? (int) $r['no_absen'] : '-' ?></td>
            <td class="nama"><?= e($r['nama']) ?><?= $r['status'] !== 'aktif' ? ' (' . e(label_status_siswa($r['status'])) . ')' : '' ?></td>
            <td class="c b"><?= (int) $r['jumlah'] ?></td>
            <td class="c"><?= (int) $r['hari'] ?></td>
            <td><?= e($r['mapel'] ?? '-') ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
