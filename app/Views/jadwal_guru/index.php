<?php
/**
 * Jadwal Pelajaran untuk guru (Wali Kelas / Guru Mapel), semester Aktif dan Draft.
 *
 * @var ?array $semester
 * @var array  $guru
 * @var list<array> $semesters
 * @var list<array> $daftarKelas
 * @var ?array $kelasRow
 * @var bool   $wali        guru ini wali kelas terpilih
 * @var array<int, array<int, array>> $perHari
 * @var array<string, array> $grid
 * @var array<string, array> $kini
 * @var array $mode
 * @var array<string, string> $bentrok
 * @var list<array> $pasangan
 * @var list<int> $guruAktifIds
 * @var list<array> $ringkasan  jam mengajar guru ini per kelas & mapel
 */

use App\Core\Session;
use App\Core\View;
use App\Models\Semester;
?>
<h1 class="h4 mb-2">Jadwal Pelajaran</h1>

<?php if ($semester === null): ?>
    <div class="alert alert-info">Belum ada semester Aktif atau Draft.</div>
    <?php return; ?>
<?php endif; ?>
<?php
$errors = form_errors();
$input = Session::getFlash('_jadwal_input');
$semId = (int) $semester['id'];
?>

<form method="get" action="<?= e(url('/jadwal-pelajaran')) ?>" class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <label for="pilih-semester" class="form-label mb-0 small text-muted">Semester</label>
    <select id="pilih-semester" name="semester" class="form-select form-select-sm w-auto" onchange="this.form.kelas.value='';this.form.submit()">
        <?php foreach ($semesters as $s): ?>
            <option value="<?= (int) $s['id'] ?>"<?= selected($s['id'], $semId) ?>><?= e(Semester::label($s)) ?> (<?= e(ucfirst($s['status'])) ?>)</option>
        <?php endforeach; ?>
    </select>
    <?php if ($daftarKelas !== []): ?>
        <label for="pilih-kelas" class="form-label mb-0 small text-muted">Kelas</label>
        <select id="pilih-kelas" name="kelas" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
            <?php foreach ($daftarKelas as $k): ?>
                <option value="<?= (int) $k['id'] ?>"<?= selected($k['id'], $kelasRow['id'] ?? '') ?>>
                    <?= e($k['nama']) ?><?= (int) ($k['wali_kelas_id'] ?? 0) === (int) $guru['id'] ? ' (kelas Anda)' : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
    <?php else: ?>
        <input type="hidden" name="kelas" value="">
    <?php endif; ?>
    <noscript><button class="btn btn-sm btn-outline-secondary">Tampilkan</button></noscript>
    <?php if ($kelasRow !== null): ?>
        <span class="small text-muted">Wali kelas: <?= e($kelasRow['wali_nama'] ?? '-') ?></span>
    <?php endif; ?>
</form>

<?php if ($daftarKelas === []): ?>
    <div class="alert alert-info">Belum ada kelas di semester ini. Kelas ditambahkan oleh Admin.</div>
    <?php return; ?>
<?php endif; ?>
<?php if ($perHari === []): ?>
    <div class="alert alert-info">Jam pelajaran semester ini belum diatur oleh Admin.</div>
    <?php return; ?>
<?php endif; ?>

<?php if ($wali): ?>
    <div class="alert alert-primary py-2 small">Anda wali kelas <strong><?= e($kelasRow['nama']) ?></strong>: semua slot kelas ini bisa diisi dan diubah, dengan mapel dan guru siapa pun.</div>
<?php elseif ($pasangan === []): ?>
    <div class="alert alert-warning py-2 small">Anda belum memiliki mapel diampu. Minta Admin mengatur Mapel Diampu di Data Guru sebelum mengisi jadwal.</div>
<?php else: ?>
    <div class="alert alert-secondary py-2 small">Anda bisa mengisi slot <strong>kosong</strong> dengan diri sendiri (<?= e(implode(', ', array_unique(array_column($pasangan, 'mapel')))) ?>) serta mengubah atau menghapus slot milik Anda. Slot guru lain hanya bisa diubah Wali Kelas atau Admin.</div>
<?php endif; ?>

<?php if ($kelasRow !== null): ?>
    <?= View::partial('partials/jadwal_grid', [
        'aksi'         => url('/jadwal-pelajaran/' . (int) $kelasRow['id']),
        'kelasRow'     => $kelasRow,
        'perHari'      => $perHari,
        'grid'         => $grid,
        'kini'         => $kini,
        'mode'         => $mode,
        'bentrok'      => $bentrok,
        'pasangan'     => $pasangan,
        'guruAktifIds' => $guruAktifIds,
        'errors'       => $errors,
        'input'        => $input,
        'bacaSaja'     => !$wali && $pasangan === [],
        'hanyaGuruId'  => $wali ? null : (int) $guru['id'],
        'keterangan'   => $wali
            ? 'Guru yang sudah mengajar di kelas lain pada jam yang sama tidak bisa dipilih.'
            : 'Hanya slot kosong atau milik Anda yang bisa diubah. Jam yang bentrok dengan kelas lain tidak bisa dipilih.',
    ]) ?>
<?php endif; ?>

<?php if ($ringkasan !== []): ?>
    <div class="card shadow-sm mt-3">
        <div class="card-header fw-semibold">Jam mengajar Anda <?= $mode['mode'] === 'mingguan' ? 'mulai Senin, ' . e(tanggal_indo($mode['mulai'])) : 'di semester ini' ?></div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>Kelas</th><th>Mapel</th><th class="text-center">Jam / minggu</th></tr></thead>
                <tbody>
                <?php foreach ($ringkasan as $r): ?>
                    <tr>
                        <td><a href="<?= e(url('/jadwal-pelajaran', ['semester' => $semId, 'kelas' => $r['kelas_id']])) ?>"><?= e($r['kelas']) ?></a></td>
                        <td><?= e($r['mapel']) ?></td>
                        <td class="text-center"><?= (int) $r['jam_per_minggu'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
