<?php
/**
 * Tab navigasi halaman kelas (Wali Kelas / Admin).
 *
 * @var array  $kelas
 * @var string $aktif 'kehadiran' | 'siswa' | 'sekretaris'
 */
$id = (int) $kelas['id'];
$tab = [
    'kehadiran'  => ['Data Kehadiran', '/kelas/' . $id . '/kehadiran'],
    'siswa'      => ['Siswa', '/kelas/' . $id . '/siswa'],
    'sekretaris' => ['Sekretaris', '/kelas/' . $id . '/sekretaris'],
];
$rekapUrl = url('/rekap', ['semester' => (int) $kelas['semester_id'], 'kelas' => $id]);
?>
<ul class="nav nav-tabs mb-3">
    <?php foreach ($tab as $k => [$label, $path]): ?>
        <li class="nav-item">
            <a class="nav-link<?= $aktif === $k ? ' active' : '' ?>"<?= $aktif === $k ? ' aria-current="page"' : '' ?> href="<?= e(url($path)) ?>"><?= e($label) ?></a>
        </li>
    <?php endforeach; ?>
    <li class="nav-item"><a class="nav-link" href="<?= e($rekapUrl) ?>">Rekap</a></li>
</ul>
