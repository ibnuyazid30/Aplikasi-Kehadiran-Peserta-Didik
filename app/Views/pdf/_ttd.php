<?php
/**
 * Kolom tanda tangan: kiri (Wali Kelas / Guru Mapel), kanan Kepala Sekolah.
 *
 * @var array  $ttdKiri ['jabatan', 'nama', 'nip']
 * @var array  $sekolah
 * @var string $tanggalCetak
 */
$nip = static fn (?string $n): string => 'NIP. ' . (($n ?? '') !== '' ? $n : '-');
?>
<table class="ttd">
    <tr>
        <td>Mengetahui,<br>Kepala Sekolah</td>
        <td>......................, <?= e($tanggalCetak) ?><br><?= e($ttdKiri['jabatan']) ?></td>
    </tr>
    <tr><td class="ruang"></td><td class="ruang"></td></tr>
    <tr>
        <td><span class="nm"><?= e($sekolah['kepsek'] !== '' ? $sekolah['kepsek'] : '..............................') ?></span><br><?= e($nip($sekolah['kepsek_nip'])) ?></td>
        <td><span class="nm"><?= e(($ttdKiri['nama'] ?? '') !== '' ? $ttdKiri['nama'] : '..............................') ?></span><br><?= e($nip($ttdKiri['nip'] ?? null)) ?></td>
    </tr>
</table>
