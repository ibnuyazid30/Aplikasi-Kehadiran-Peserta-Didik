<?php
/**
 * Riwayat input Guru Mapel.
 *
 * @var array $semester
 * @var list<array> $riwayat
 * @var \App\Core\Paginator $paginator
 * @var int $batas
 */

use App\Core\View;
use App\Models\Semester;
use App\Services\KehadiranService;
?>
<h1 class="h4 mb-0">Riwayat Input</h1>
<div class="small text-muted mb-2"><?= e(Semester::label($semester)) ?></div>

<?= View::partial('guru/_nav', ['aktif' => 'riwayat']) ?>

<p class="small text-muted">Sesi yang terakhir Anda isi. Sesi bisa diubah sampai <?= $batas === 0 ? 'hari yang sama' : $batas . ' hari setelah tanggalnya' ?>, selama belum dikoreksi Wali Kelas/Admin.</p>

<div class="card shadow-sm mb-2">
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
            <tr><th>Tanggal</th><th>Jam</th><th>Kelas</th><th>Mapel</th><th class="text-center">Tidak hadir</th><th>Disimpan</th><th></th></tr>
            </thead>
            <tbody>
            <?php if ($riwayat === []): ?>
                <tr><td colspan="7" class="text-muted">Belum ada input.</td></tr>
            <?php endif; ?>
            <?php foreach ($riwayat as $r):
                $bisaUbah = $r['jenis'] === 'per_jam' && $r['jadwal_id'] !== null && KehadiranService::selisihHari($r['tanggal']) <= $batas;
                ?>
                <tr>
                    <td class="text-nowrap"><?= e(tanggal_indo($r['tanggal'], true)) ?></td>
                    <td><?= $r['jenis'] === 'harian' ? 'Harian' : 'Ke-' . (int) $r['jam_ke'] ?></td>
                    <td><?= e($r['kelas_nama']) ?></td>
                    <td><?= e($r['mapel_nama'] ?? '-') ?></td>
                    <td class="text-center"><?= (int) $r['jumlah_tidak_hadir'] ?></td>
                    <td class="small text-muted"><?= e(waktu_indo($r['updated_at'])) ?></td>
                    <td class="text-end">
                        <?php if ($r['jadwal_id'] !== null): ?>
                            <a class="btn btn-sm <?= $bisaUbah ? 'btn-outline-primary' : 'btn-outline-secondary' ?>"
                               href="<?= e(url('/mengajar/jadwal/' . (int) $r['jadwal_id'], ['tanggal' => $r['tanggal']])) ?>"><?= $bisaUbah ? 'Ubah' : 'Lihat' ?></a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?= View::partial('partials/pagination', ['paginator' => $paginator, 'path' => '/mengajar/riwayat', 'query' => []]) ?>
