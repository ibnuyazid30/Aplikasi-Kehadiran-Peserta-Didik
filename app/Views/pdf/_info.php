<?php
/**
 * Baris info laporan.
 *
 * @var array<string, string> $baris label => nilai
 */
$pasang = array_chunk($baris, 2, true);
?>
<table class="info">
    <?php foreach ($pasang as $p): ?>
        <tr>
            <?php foreach ($p as $label => $nilai): ?>
                <td style="width:14%"><?= e($label) ?></td><td style="width:36%">: <?= e($nilai) ?></td>
            <?php endforeach; ?>
        </tr>
    <?php endforeach; ?>
</table>
