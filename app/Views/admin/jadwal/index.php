<?php
/**
 * @var array $semester
 * @var list<array> $semesters
 * @var list<array> $daftarKelas
 * @var ?array $kelasRow
 * @var array<int, array<int, array>> $perHari
 * @var array<string, array> $grid
 * @var array<string, array> $kini
 * @var array $mode
 * @var array<string, string> $bentrok
 * @var list<array> $pasangan
 */

use App\Core\Session;
use App\Core\View;

$errors = form_errors();
$input = Session::getFlash('_jadwal_input');
$semId = (int) $semester['id'];
$arsip = $semester['status'] === 'arsip';
?>
<h1 class="h4 mb-2">Jadwal Pelajaran</h1>
<?= View::partial('partials/pilih_semester', ['semester' => $semester, 'semesters' => $semesters, 'path' => '/admin/jadwal']) ?>

<?php if ($daftarKelas === []): ?>
    <div class="alert alert-info">Belum ada kelas di semester ini. <a href="<?= e(url('/admin/kelas', ['semester' => $semId])) ?>" class="alert-link">Tambah kelas</a> terlebih dahulu.</div>
    <?php return; ?>
<?php endif; ?>
<?php if ($perHari === []): ?>
    <div class="alert alert-info">Jam pelajaran semester ini belum diatur. <a href="<?= e(url('/admin/jam', ['semester' => $semId])) ?>" class="alert-link">Atur jam pelajaran</a> terlebih dahulu.</div>
    <?php return; ?>
<?php endif; ?>

<form method="get" action="<?= e(url('/admin/jadwal')) ?>" class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <input type="hidden" name="semester" value="<?= $semId ?>">
    <label for="pilih-kelas" class="form-label mb-0 small text-muted">Kelas</label>
    <select id="pilih-kelas" name="kelas" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
        <?php foreach ($daftarKelas as $k): ?>
            <option value="<?= (int) $k['id'] ?>"<?= selected($k['id'], $kelasRow['id'] ?? '') ?>><?= e($k['nama']) ?></option>
        <?php endforeach; ?>
    </select>
    <noscript><button class="btn btn-sm btn-outline-secondary">Tampilkan</button></noscript>
    <?php if ($kelasRow !== null): ?>
        <span class="small text-muted">Wali kelas: <?= e($kelasRow['wali_nama'] ?? '-') ?></span>
    <?php endif; ?>
</form>

<?php if ($kelasRow !== null): ?>
    <?= View::partial('partials/jadwal_grid', [
        'aksi'        => url('/admin/jadwal/' . (int) $kelasRow['id']),
        'kelasRow'    => $kelasRow,
        'perHari'     => $perHari,
        'grid'        => $grid,
        'kini'        => $kini,
        'mode'        => $mode,
        'bentrok'     => $bentrok,
        'pasangan'    => $pasangan,
        'errors'      => $errors,
        'input'       => $input,
        'bacaSaja'    => $arsip,
        'hanyaGuruId' => null,
        'keterangan'  => 'Pilihan berisi pasangan mapel – guru aktif yang mengampunya. Guru yang sudah mengajar di kelas lain pada jam yang sama tidak bisa dipilih.',
    ]) ?>
<?php endif; ?>
