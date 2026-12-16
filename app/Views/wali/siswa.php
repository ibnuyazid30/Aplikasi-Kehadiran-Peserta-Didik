<?php
/**
 * Daftar siswa kelas (Wali Kelas).
 *
 * @var array  $kelas
 * @var ?array $semester
 * @var list<array> $siswa
 */

use App\Core\View;
use App\Models\Semester;

$bisaUbah = ($semester['status'] ?? '') !== 'arsip';
?>
<h1 class="h4 mb-0">Kelas <?= e($kelas['nama']) ?></h1>
<div class="small text-muted mb-2">Wali Kelas: <?= e($kelas['wali_nama'] ?? '-') ?><?php if ($semester !== null): ?> &middot; <?= e(Semester::label($semester)) ?><?php endif; ?></div>

<?= View::partial('wali/_nav', ['kelas' => $kelas, 'aktif' => 'siswa']) ?>

<div class="d-flex flex-wrap align-items-start gap-2 mb-2">
    <p class="small text-muted mb-0 flex-grow-1" style="flex-basis:20rem">
        Wali Kelas dapat menambah siswa baru ke kelas ini, mengubah nama, jenis kelamin, NIS, NISN, dan status
        (Aktif / Pindah / Keluar). Pemindahan kelas, status Lulus, dan penghapusan siswa hanya oleh Admin.
        Semua perubahan dicatat di audit log.
    </p>
    <?php if ($bisaUbah): ?>
        <a class="btn btn-primary btn-sm" href="<?= e(url('/kelas/' . (int) $kelas['id'] . '/siswa/tambah')) ?>">+ Tambah Siswa</a>
    <?php endif; ?>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
            <tr><th class="text-end">No</th><th>Nama</th><th class="d-none d-md-table-cell">L/P</th><th class="d-none d-md-table-cell">NIS</th><th class="d-none d-md-table-cell">NISN</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
            <?php if ($siswa === []): ?>
                <tr><td colspan="7" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
            <?php endif; ?>
            <?php foreach ($siswa as $s): ?>
                <tr>
                    <td class="text-end"><?= (int) $s['no_absen'] ?></td>
                    <td>
                        <?= e($s['nama']) ?>
                        <?php if ($s['sekretaris']): ?><span class="badge text-bg-warning ms-1">Sekretaris</span><?php endif; ?>
                        <div class="small text-muted d-md-none">
                            <?= e($s['jenis_kelamin']) ?> &middot; NIS <?= $s['nis'] !== null ? e($s['nis']) : '&ndash;' ?> &middot; NISN <?= e($s['nisn']) ?>
                        </div>
                    </td>
                    <td class="d-none d-md-table-cell"><?= e($s['jenis_kelamin']) ?></td>
                    <td class="d-none d-md-table-cell"><?= $s['nis'] !== null ? e($s['nis']) : '<span class="text-muted">&ndash;</span>' ?></td>
                    <td class="d-none d-md-table-cell"><?= e($s['nisn']) ?></td>
                    <td>
                        <?php if ($s['status'] === 'aktif'): ?>
                            <span class="badge text-bg-success">Aktif</span>
                        <?php else: ?>
                            <span class="badge text-bg-secondary"><?= e(label_status_siswa($s['status'])) ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?php if ($bisaUbah): ?>
                            <a class="btn btn-sm btn-outline-primary" href="<?= e(url('/kelas/' . (int) $kelas['id'] . '/siswa/' . (int) $s['id'] . '/ubah')) ?>">Ubah</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
