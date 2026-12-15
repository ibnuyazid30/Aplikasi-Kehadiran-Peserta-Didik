<?php
/**
 * @var list<array> $akun
 * @var ?array $semester
 * @var string $tanggalCetak
 */

use App\Core\View;
?>
<?= View::partial('pdf/_info', ['baris' => [
    'Semester aktif' => $semester !== null ? $semester['semester'] . ' / ' . $semester['tahun_ajaran'] : '-',
    'Tanggal cetak'  => $tanggalCetak,
]]) ?>
<table class="tabel">
    <thead><tr><th style="width:5%">No</th><th>Nama</th><th style="width:20%">Username</th><th style="width:22%">Peran</th><th style="width:18%">Password</th></tr></thead>
    <tbody>
    <?php if ($akun === []): ?><tr><td colspan="5" class="c">Tidak ada akun aktif.</td></tr><?php endif; ?>
    <?php foreach ($akun as $i => $a): ?>
        <tr>
            <td class="c"><?= $i + 1 ?></td>
            <td><?= e($a['nama']) ?></td>
            <td class="b"><?= e($a['username']) ?></td>
            <td><?= e($a['peran']) ?></td>
            <td><?= (int) $a['wajib_ganti_password'] === 1 ? 'Belum diganti' : 'Sudah diganti' ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<div class="keterangan">
    Password tidak dicetak. Password awal (Password Default) dibagikan terpisah oleh Admin.
    Akun yang password-nya "Belum diganti" wajib mengganti password saat login pertama.
</div>
