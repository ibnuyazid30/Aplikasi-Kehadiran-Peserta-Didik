<?php
/**
 * Tombol aksi satu sesi di halaman Data Kehadiran.
 *
 * @var ?array $sesi
 * @var string $url      URL form sesi
 * @var bool   $bisaIsi  tanggal & slot boleh diisi
 * @var array  $kelas
 * @var string $tanggal
 */
?>
<?php if ($bisaIsi): ?>
    <?php if ($sesi !== null && $sesi['peran_pengisi'] === 'sekretaris' && $sesi['diverifikasi_oleh'] === null): ?>
        <form method="post" action="<?= e(url('/kelas/' . (int) $kelas['id'] . '/kehadiran/sesi/' . (int) $sesi['id'] . '/verifikasi')) ?>" class="d-inline">
            <?= csrf_field() ?>
            <button class="btn btn-sm btn-outline-success">Verifikasi</button>
        </form>
    <?php endif; ?>
    <a href="<?= e($url) ?>" class="btn btn-sm <?= $sesi === null ? 'btn-primary' : 'btn-outline-primary' ?>"><?= $sesi === null ? 'Isi' : 'Lihat / Koreksi' ?></a>
<?php elseif ($sesi !== null): ?>
    <a href="<?= e($url) ?>" class="btn btn-sm btn-outline-secondary">Lihat</a>
<?php endif; ?>
