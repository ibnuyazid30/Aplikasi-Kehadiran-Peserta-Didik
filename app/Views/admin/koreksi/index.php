<?php
/**
 * Koreksi Kehadiran (Admin): pilih kelas.
 *
 * @var ?array $semester
 * @var list<array> $kelas
 * @var array $hariIni        kelas_id => [harian, per_jam, belum_verifikasi]
 * @var array $jadwalHariIni  kelas_id => jumlah jam terjadwal hari ini
 */

use App\Models\Semester;
?>
<h1 class="h4 mb-1">Koreksi Kehadiran</h1>
<?php if ($semester === null): ?>
    <div class="alert alert-info">Belum ada semester aktif.</div>
    <?php return; ?>
<?php endif; ?>
<p class="small text-muted mb-3">
    <?= e(Semester::label($semester)) ?> &middot; Pilih kelas untuk melihat, mengisi, mengoreksi, atau memverifikasi data kehadiran.
    Ringkasan di bawah untuk hari ini (<?= e(tanggal_indo(today(), true)) ?>).
</p>
<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
            <tr><th>Kelas</th><th>Wali Kelas</th><th class="text-center">Siswa aktif</th><th class="text-center">Harian</th><th class="text-center">Per jam terisi</th><th class="text-center">Belum diverifikasi</th><th></th></tr>
            </thead>
            <tbody>
            <?php if ($kelas === []): ?>
                <tr><td colspan="7" class="text-muted">Belum ada kelas di semester aktif.</td></tr>
            <?php endif; ?>
            <?php foreach ($kelas as $k):
                $h = $hariIni[(int) $k['id']] ?? null;
                $nJadwal = $jadwalHariIni[(int) $k['id']] ?? 0;
                ?>
                <tr>
                    <td class="fw-semibold"><?= e($k['nama']) ?></td>
                    <td><?= e($k['wali_nama'] ?? '-') ?></td>
                    <td class="text-center"><?= (int) $k['jumlah_aktif'] ?></td>
                    <td class="text-center"><?= ($h['harian'] ?? 0) > 0 ? '<span class="text-success">&#10003;</span>' : '<span class="text-muted">&ndash;</span>' ?></td>
                    <td class="text-center"><?= (int) ($h['per_jam'] ?? 0) ?>/<?= $nJadwal ?></td>
                    <td class="text-center"><?= (int) ($h['belum_verifikasi'] ?? 0) > 0 ? '<span class="badge text-bg-warning">' . (int) $h['belum_verifikasi'] . '</span>' : '0' ?></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('/kelas/' . (int) $k['id'] . '/kehadiran')) ?>">Buka</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
