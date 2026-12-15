<?php
/** @var string $aktif 'jadwal' | 'riwayat' | 'rekap' */
?>
<ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link<?= $aktif === 'jadwal' ? ' active' : '' ?>" href="<?= e(url('/mengajar')) ?>">Jadwal Hari Ini</a></li>
    <li class="nav-item"><a class="nav-link<?= $aktif === 'riwayat' ? ' active' : '' ?>" href="<?= e(url('/mengajar/riwayat')) ?>">Riwayat Input</a></li>
    <li class="nav-item"><a class="nav-link<?= $aktif === 'rekap' ? ' active' : '' ?>" href="<?= e(url('/rekap/mapel')) ?>">Rekap per Mapel</a></li>
</ul>
