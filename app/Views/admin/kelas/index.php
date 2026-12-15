<?php
/**
 * @var array $semester
 * @var list<array> $semesters
 * @var list<array> $kelas
 */

use App\Core\View;

$semId = (int) $semester['id'];
$arsip = $semester['status'] === 'arsip';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h1 class="h4 mb-0">Data Kelas</h1>
    <?php if (!$arsip): ?>
        <div class="d-flex gap-2">
            <a href="<?= e(url('/admin/import', ['jenis' => 'kelas', 'semester' => $semId])) ?>" class="btn btn-outline-primary btn-sm">Import CSV</a>
            <a href="<?= e(url('/admin/semester/' . $semId . '/kelas/tambah')) ?>" class="btn btn-primary btn-sm">+ Tambah Kelas</a>
        </div>
    <?php endif; ?>
</div>

<?= View::partial('partials/pilih_semester', ['semester' => $semester, 'semesters' => $semesters, 'path' => '/admin/kelas']) ?>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
            <tr><th style="width:3rem">No</th><th>Kelas</th><th>Tingkat</th><th>Wali Kelas</th><th class="text-center">Jumlah Siswa</th><th class="text-end">Aksi</th></tr>
            </thead>
            <tbody>
            <?php if ($kelas === []): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada kelas di semester ini.</td></tr>
            <?php endif; ?>
            <?php foreach ($kelas as $i => $k): ?>
                <tr>
                    <td><?= $i + 1 ?></td>
                    <td class="fw-semibold"><?= e($k['nama']) ?></td>
                    <td><?= e(romawi((int) $k['tingkat'])) ?></td>
                    <td><?= $k['wali_nama'] !== null ? e($k['wali_nama']) : '<span class="badge text-bg-warning">Belum ada wali</span>' ?></td>
                    <td class="text-center">
                        <a href="<?= e(url('/admin/siswa', ['semester' => $semId, 'kelas' => $k['id']])) ?>"><?= (int) $k['jumlah_siswa'] ?></a>
                    </td>
                    <td class="text-end text-nowrap">
                        <?php if (!$arsip): ?>
                            <a href="<?= e(url('/admin/kelas/' . (int) $k['id'] . '/ubah')) ?>" class="btn btn-outline-secondary btn-sm">Ubah</a>
                            <form method="post" action="<?= e(url('/admin/kelas/' . (int) $k['id'] . '/hapus')) ?>" class="d-inline"
                                  data-confirm="Hapus kelas <?= e($k['nama']) ?>?">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline-danger btn-sm">Hapus</button>
                            </form>
                        <?php else: ?>
                            <span class="text-muted small">Hanya baca</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
