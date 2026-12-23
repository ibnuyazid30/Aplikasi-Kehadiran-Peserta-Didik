<?php
/**
 * Sekretaris: kehadiran kelas hari ini.
 *
 * @var array   $kelas
 * @var string  $tanggal
 * @var ?string $alasanTanggal
 * @var ?array  $ringkasan  KehadiranService::ringkasanKelas(), null bila hari ini tidak bisa diisi
 * @var ?array  $harian
 * @var ?string $harianReadOnly
 * @var array   $jam  jam_ke => ['jadwal' => .., 'sesi' => ?array, 'readOnly' => ?string]
 */

use App\Core\View;

$bisa = $alasanTanggal === null;
?>
<h1 class="h4 mb-0">Kehadiran Hari Ini</h1>
<div class="small text-muted mb-3">Kelas <?= e($kelas['nama']) ?> &middot; <?= e(tanggal_indo($tanggal, true)) ?></div>

<?php if (!$bisa): ?>
    <div class="alert alert-secondary"><?= e($alasanTanggal) ?></div>
<?php endif; ?>

<?php if ($ringkasan !== null): ?>
    <?= View::partial('sekretaris/_ringkasan', ['r' => $ringkasan]) ?>
<?php endif; ?>

<div class="list-group shadow-sm mb-3">
    <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <div class="fw-semibold">Harian</div>
            <?= View::partial('kehadiran/_label_sesi', ['sesi' => $harian]) ?>
            <?php if ($harian !== null): ?><span class="small text-muted"><?= (int) $harian['jumlah_tidak_hadir'] ?> tidak hadir</span><?php endif; ?>
        </div>
        <?php if ($bisa && $harianReadOnly === null): ?>
            <a href="<?= e(url('/sekretaris/harian')) ?>" class="btn btn-sm <?= $harian === null ? 'btn-primary' : 'btn-outline-primary' ?>"><?= $harian === null ? 'Isi' : 'Ubah' ?></a>
        <?php elseif ($harian !== null): ?>
            <a href="<?= e(url('/sekretaris/harian')) ?>" class="btn btn-sm btn-outline-secondary">Lihat</a>
        <?php endif; ?>
    </div>
    <?php foreach ($jam as $jamKe => $row):
        $j = $row['jadwal'];
        $s = $row['sesi'];
        $url = url('/sekretaris/jam/' . (int) $jamKe);
        ?>
        <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <div><span class="fw-semibold">Jam ke-<?= (int) $jamKe ?></span>
                    <span class="small text-muted"><?= e(substr($j['jam_mulai'], 0, 5)) ?>&ndash;<?= e(substr($j['jam_selesai'], 0, 5)) ?> &middot; <?= e($j['mapel']) ?></span></div>
                <?= View::partial('kehadiran/_label_sesi', ['sesi' => $s]) ?>
                <?php if ($s !== null): ?><span class="small text-muted"><?= (int) $s['jumlah_tidak_hadir'] ?> tidak hadir</span><?php endif; ?>
            </div>
            <?php if ($bisa && $row['readOnly'] === null): ?>
                <a href="<?= e($url) ?>" class="btn btn-sm <?= $s === null ? 'btn-primary' : 'btn-outline-primary' ?>"><?= $s === null ? 'Isi' : 'Ubah' ?></a>
            <?php elseif ($s !== null): ?>
                <a href="<?= e($url) ?>" class="btn btn-sm btn-outline-secondary">Lihat</a>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <?php if ($jam === [] && $bisa): ?>
        <div class="list-group-item small text-muted">Tidak ada jadwal pelajaran hari ini.</div>
    <?php endif; ?>
</div>
<p class="small text-muted">
    Sekretaris hanya bisa mengisi kehadiran hari ini. Input Anda berlabel "Diisi Sekretaris" dan bisa ditimpa Guru Mapel (per jam) atau Wali Kelas.
    Setelah diverifikasi Wali Kelas, input tidak bisa diubah lagi.
</p>
