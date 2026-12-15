<?php
/**
 * @var list<array> $guru
 * @var string $tanggalCetak
 */

use App\Core\View;
?>
<?= View::partial('pdf/_info', ['baris' => ['Jumlah guru' => count($guru) . ' orang (status aktif)', 'Tanggal cetak' => $tanggalCetak]]) ?>
<table class="tabel">
    <thead><tr><th style="width:5%">No</th><th>Nama</th><th style="width:22%">NIP</th><th style="width:18%">Username</th><th style="width:28%">Mata Pelajaran</th></tr></thead>
    <tbody>
    <?php if ($guru === []): ?><tr><td colspan="5" class="c">Belum ada data guru.</td></tr><?php endif; ?>
    <?php foreach ($guru as $i => $g): ?>
        <tr>
            <td class="c"><?= $i + 1 ?></td>
            <td><?= e($g['nama']) ?></td>
            <td><?= e($g['nip'] ?? '-') ?></td>
            <td><?= e($g['username'] ?? '-') ?></td>
            <td><?= e($g['mapel'] ?? '-') ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
