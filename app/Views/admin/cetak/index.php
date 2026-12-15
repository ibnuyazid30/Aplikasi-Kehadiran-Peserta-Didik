<?php
/**
 * Menu Cetak PDF (Admin).
 *
 * @var list<array> $semesterList
 * @var ?array $semester
 * @var list<array> $kelasList
 * @var ?array $aktif
 */

use App\Controllers\Admin\CetakController;
use App\Models\Kelas;
use App\Models\Semester;
use App\Services\PdfService;

$kertas = static function (string $id): string {
    $h = '<select name="kertas" id="' . $id . '" class="form-select form-select-sm w-auto" aria-label="Kertas">';
    foreach (PdfService::KERTAS as $k => $l) {
        $h .= '<option value="' . e($k) . '">' . e($l) . '</option>';
    }
    return $h . '</select>';
};
$kelasAktif = $aktif !== null ? Kelas::bySemester((int) $aktif['id']) : [];
?>
<h1 class="h4 mb-3">Cetak PDF</h1>
<div class="row g-3">
    <div class="col-12 col-lg-6">
        <div class="card h-100 shadow-sm"><div class="card-body">
            <h2 class="h6">Daftar Guru</h2>
            <p class="small text-muted">Nama, NIP, username, dan mata pelajaran semua guru aktif.</p>
            <form method="get" action="<?= e(url('/admin/cetak/guru')) ?>" target="_blank" class="d-flex flex-wrap gap-2">
                <?= $kertas('k-guru') ?>
                <button class="btn btn-sm btn-danger">Cetak PDF</button>
            </form>
        </div></div>
    </div>
    <div class="col-12 col-lg-6">
        <div class="card h-100 shadow-sm"><div class="card-body">
            <h2 class="h6">Daftar Siswa per Kelas</h2>
            <p class="small text-muted">No absen, NIS, NISN, nama, L/P.</p>
            <?php if ($semester === null): ?>
                <p class="small text-muted mb-0">Belum ada semester.</p>
            <?php else: ?>
                <form method="get" action="<?= e(url('/admin/cetak')) ?>" class="d-flex flex-wrap gap-2 mb-2">
                    <select name="semester" class="form-select form-select-sm w-auto" aria-label="Semester" onchange="this.form.submit()">
                        <?php foreach ($semesterList as $s): ?>
                            <option value="<?= (int) $s['id'] ?>"<?= selected($s['id'], $semester['id']) ?>><?= e(Semester::label($s)) ?> (<?= e(ucfirst($s['status'])) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <noscript><button class="btn btn-sm btn-outline-secondary">Pilih</button></noscript>
                </form>
                <?php if ($kelasList === []): ?>
                    <p class="small text-muted mb-0">Belum ada kelas di semester ini.</p>
                <?php else: ?>
                    <form method="get" action="<?= e(url('/admin/cetak/siswa')) ?>" target="_blank" class="d-flex flex-wrap gap-2">
                        <select name="kelas" class="form-select form-select-sm w-auto" aria-label="Kelas">
                            <?php foreach ($kelasList as $k): ?><option value="<?= (int) $k['id'] ?>"><?= e($k['nama']) ?></option><?php endforeach; ?>
                        </select>
                        <?= $kertas('k-siswa') ?>
                        <button class="btn btn-sm btn-danger">Cetak PDF</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div></div>
    </div>
    <div class="col-12 col-lg-6">
        <div class="card h-100 shadow-sm"><div class="card-body">
            <h2 class="h6">Daftar Akun</h2>
            <p class="small text-muted">Nama dan username akun aktif untuk dibagikan (tanpa password). Sekretaris dari semester aktif.</p>
            <form method="get" action="<?= e(url('/admin/cetak/akun')) ?>" target="_blank" class="d-flex flex-wrap gap-2">
                <select name="jenis" class="form-select form-select-sm w-auto" aria-label="Jenis akun">
                    <?php foreach (CetakController::JENIS_AKUN as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?>
                </select>
                <select name="kelas" class="form-select form-select-sm w-auto" aria-label="Kelas sekretaris">
                    <option value="">Semua kelas</option>
                    <?php foreach ($kelasAktif as $k): ?><option value="<?= (int) $k['id'] ?>">Sekretaris <?= e($k['nama']) ?></option><?php endforeach; ?>
                </select>
                <?= $kertas('k-akun') ?>
                <button class="btn btn-sm btn-danger">Cetak PDF</button>
            </form>
            <div class="form-text">Bila kelas dipilih, hanya akun sekretaris kelas tersebut yang dicetak.</div>
        </div></div>
    </div>
    <div class="col-12 col-lg-6">
        <div class="card h-100 shadow-sm"><div class="card-body">
            <h2 class="h6">Rekap Kehadiran per Kelas</h2>
            <p class="small text-muted">Rekap ringkas, matriks bulanan, cabut terbanyak, dan rekap per mapel dicetak dari halaman rekap.</p>
            <a href="<?= e(url('/rekap')) ?>" class="btn btn-sm btn-outline-primary">Rekap Kehadiran</a>
            <a href="<?= e(url('/rekap/mapel')) ?>" class="btn btn-sm btn-outline-primary">Rekap per Mapel</a>
        </div></div>
    </div>
</div>
