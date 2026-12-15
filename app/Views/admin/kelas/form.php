<?php
/**
 * @var array $semester
 * @var ?array $kelasRow
 * @var list<array> $guru
 * @var string $kembali
 * @var string $title
 */

use App\Models\Semester;

$errors = form_errors();
$semId = (int) $semester['id'];
$aksi = $kelasRow === null ? '/admin/semester/' . $semId . '/kelas' : '/admin/kelas/' . (int) $kelasRow['id'];
$tingkat = (string) old('tingkat', (string) ($kelasRow['tingkat'] ?? ''));
$wali = (string) old('wali_kelas_id', (string) ($kelasRow['wali_kelas_id'] ?? ''));
$batal = match ($kembali) {
    'wizard'   => url('/admin/semester/' . $semId . '/wizard'),
    'kenaikan' => url('/admin/semester/' . $semId . '/kenaikan'),
    default    => url('/admin/kelas', ['semester' => $semId]),
};
?>
<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-6">
        <h1 class="h4 mb-1"><?= e($title) ?></h1>
        <p class="text-muted small mb-3">Semester <?= e(Semester::label($semester)) ?></p>
        <div class="card shadow-sm">
            <div class="card-body">
                <form method="post" action="<?= e(url($aksi)) ?>" novalidate data-form-wajib>
                    <?= csrf_field() ?>
                    <input type="hidden" name="kembali" value="<?= e($kembali) ?>">
                    <?= \App\Core\View::partial('admin/kelas/_fields', ['errors' => $errors, 'nama' => (string) old('nama', $kelasRow['nama'] ?? ''), 'tingkat' => $tingkat, 'wali' => $wali, 'guru' => $guru, 'prefix' => '']) ?>
                    <div class="d-flex gap-2 mt-3">
                        <button class="btn btn-primary">Simpan</button>
                        <a href="<?= e($batal) ?>" class="btn btn-outline-secondary">Batal</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
