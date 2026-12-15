<?php
/** @var list<array> $semesters */

use App\Core\View;
use App\Models\Semester;
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0">Semester &amp; Kenaikan Kelas</h1>
    <a href="<?= e(url('/admin/semester/tambah')) ?>" class="btn btn-primary btn-sm">+ Buka Semester Baru</a>
</div>
<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
            <tr><th>Tahun Ajaran</th><th>Semester</th><th>Periode</th><th>Status</th><th class="text-center">Kelas</th><th class="text-center">Siswa</th><th class="text-center">Jadwal</th><th class="text-end">Aksi</th></tr>
            </thead>
            <tbody>
            <?php if ($semesters === []): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">Belum ada semester. Klik &ldquo;Buka Semester Baru&rdquo;.</td></tr>
            <?php endif; ?>
            <?php foreach ($semesters as $s): $id = (int) $s['id']; ?>
                <tr>
                    <td class="fw-semibold"><?= e($s['tahun_ajaran']) ?></td>
                    <td><?= e($s['semester']) ?></td>
                    <td class="small text-nowrap"><?= e(tanggal_indo($s['tgl_mulai'])) ?> &ndash; <?= e(tanggal_indo($s['tgl_selesai'])) ?></td>
                    <td><?= View::partial('admin/semester/_status', ['status' => $s['status']]) ?></td>
                    <td class="text-center"><?= (int) $s['ringkasan']['kelas'] ?></td>
                    <td class="text-center"><?= (int) $s['ringkasan']['anggota'] ?></td>
                    <td class="text-center"><?= (int) $s['ringkasan']['jadwal'] ?></td>
                    <td class="text-end text-nowrap">
                        <?php if ($s['status'] === 'draft'): ?>
                            <a href="<?= e(url('/admin/semester/' . $id . '/wizard')) ?>" class="btn btn-primary btn-sm">Lanjutkan Wizard</a>
                        <?php endif; ?>
                        <?php if ($s['status'] !== 'arsip'): ?>
                            <a href="<?= e(url('/admin/semester/' . $id . '/ubah')) ?>" class="btn btn-outline-secondary btn-sm">Ubah</a>
                        <?php else: ?>
                            <span class="small text-muted">Hanya baca</span>
                        <?php endif; ?>
                        <?php if ($s['status'] === 'draft'): ?>
                            <form method="post" action="<?= e(url('/admin/semester/' . $id . '/hapus')) ?>" class="d-inline"
                                  data-confirm="Hapus semester draft <?= e(Semester::label($s)) ?> beserta kelas, jam, dan jadwalnya?">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline-danger btn-sm">Hapus</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<p class="small text-muted mt-2">Hanya satu semester yang Aktif. Saat semester baru diaktifkan, semester aktif sebelumnya otomatis menjadi Arsip (hanya baca); rekap, statistik, dan PDF-nya tetap bisa dibuka lewat pemilih semester.</p>
