<?php
/**
 * @var array $semester
 * @var list<array> $semesters
 * @var list<array> $kelas
 * @var list<array> $siswa
 * @var \App\Core\Paginator $paginator
 * @var array $filter
 * @var array $query
 */

use App\Core\View;

$semId = (int) $semester['id'];
$arsip = $semester['status'] === 'arsip';
$kelasFilter = $filter['tanpa_kelas'] ? 'tanpa' : (string) ($filter['kelas_id'] ?: '');
$kembali = '?semester=' . $semId;
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h1 class="h4 mb-0">Data Siswa</h1>
    <div class="d-flex gap-2">
        <a href="<?= e(url('/admin/import', ['jenis' => 'siswa'])) ?>" class="btn btn-outline-secondary btn-sm">Import CSV</a>
        <a href="<?= e(url('/admin/siswa/tambah', ['semester' => $semId])) ?>" class="btn btn-primary btn-sm">+ Tambah Siswa</a>
    </div>
</div>

<?= View::partial('partials/pilih_semester', ['semester' => $semester, 'semesters' => $semesters, 'path' => '/admin/siswa']) ?>

<form method="get" action="<?= e(url('/admin/siswa')) ?>" class="row g-2 mb-3">
    <input type="hidden" name="semester" value="<?= $semId ?>">
    <div class="col-12 col-md-4">
        <input type="search" name="q" value="<?= e($filter['q']) ?>" class="form-control form-control-sm" placeholder="Cari nama, NIS, atau NISN">
    </div>
    <div class="col-6 col-md-2">
        <select name="kelas" class="form-select form-select-sm">
            <option value="">Semua kelas</option>
            <option value="tanpa"<?= selected($kelasFilter, 'tanpa') ?>>Belum punya kelas</option>
            <?php foreach ($kelas as $k): ?>
                <option value="<?= (int) $k['id'] ?>"<?= selected($kelasFilter, $k['id']) ?>><?= e($k['nama']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-6 col-md-2">
        <select name="status" class="form-select form-select-sm">
            <option value="">Semua status</option>
            <?php foreach (\App\Models\Siswa::STATUS as $st): ?>
                <option value="<?= e($st) ?>"<?= selected($filter['status'], $st) ?>><?= e(label_status_siswa($st)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-6 col-md-2 d-flex align-items-center">
        <div class="form-check mb-0">
            <input class="form-check-input" type="checkbox" name="tanpa_nis" value="1" id="tanpa_nis"<?= checked($filter['tanpa_nis']) ?>>
            <label class="form-check-label small" for="tanpa_nis">NIS belum ada</label>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <button class="btn btn-outline-secondary btn-sm w-100">Filter</button>
    </div>
</form>

<div class="card shadow-sm mb-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
            <tr><th style="width:3rem">No</th><th>Nama</th><th>L/P</th><th>NIS</th><th>NISN</th><th>Kelas</th><th>No. Absen</th><th>Status</th><th class="text-end">Aksi</th></tr>
            </thead>
            <tbody>
            <?php if ($siswa === []): ?>
                <tr><td colspan="9" class="text-center text-muted py-4">Tidak ada data siswa.</td></tr>
            <?php endif; ?>
            <?php foreach ($siswa as $i => $s): ?>
                <tr>
                    <td><?= $paginator->nomorAwal() + $i ?></td>
                    <td><?= e($s['nama']) ?></td>
                    <td><?= e($s['jenis_kelamin']) ?></td>
                    <td><?= $s['nis'] !== null ? e($s['nis']) : '<span class="badge text-bg-warning">NIS belum ada</span>' ?></td>
                    <td><?= e($s['nisn']) ?></td>
                    <td><?= $s['kelas_nama'] !== null ? e($s['kelas_nama']) : '<span class="text-muted small">-</span>' ?></td>
                    <td><?= $s['no_absen'] !== null ? (int) $s['no_absen'] : '-' ?></td>
                    <td>
                        <span class="badge <?= $s['status'] === 'aktif' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e(label_status_siswa($s['status'])) ?></span>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="<?= e(url('/admin/siswa/' . (int) $s['id'] . '/ubah', ['semester' => $semId])) ?>" class="btn btn-outline-secondary btn-sm">Ubah</a>
                        <form method="post" action="<?= e(url('/admin/siswa/' . (int) $s['id'] . '/hapus', ['semester' => $semId])) ?>" class="d-inline"
                              data-confirm="Hapus siswa <?= e($s['nama']) ?>? Siswa yang sudah memiliki data kehadiran tidak bisa dihapus.">
                            <?= csrf_field() ?>
                            <button class="btn btn-outline-danger btn-sm">Hapus</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?= View::partial('partials/pagination', ['paginator' => $paginator, 'path' => '/admin/siswa', 'query' => $query]) ?>
<?php if ($arsip): ?>
    <p class="small text-muted mt-2">Semester arsip: data identitas siswa tetap bisa diperbaiki, tetapi penempatan kelas tidak dapat diubah.</p>
<?php endif; ?>
