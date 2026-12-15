<?php
/**
 * @var array $semRow
 * @var ?array $sumber
 * @var bool $gantiTa
 * @var array $ringkasan
 * @var ?array $kenaikan   {tanpa_tujuan, diproses, terbaru} (hanya saat ganti tahun ajaran)
 * @var list<string> $syarat
 * @var ?array $aktif
 * @var bool $sudahSalin
 */

use App\Core\View;
use App\Models\Semester;

$id = (int) $semRow['id'];
$draft = $semRow['status'] === 'draft';
$no = 0;
$langkah = static function (string $judul, bool $selesai, string $isi) use (&$no): string {
    $no++;
    $badge = $selesai
        ? '<span class="badge text-bg-success">Selesai</span>'
        : '<span class="badge text-bg-light border">Belum</span>';
    return '<div class="card shadow-sm mb-3"><div class="card-header d-flex justify-content-between align-items-center">'
        . '<span class="fw-semibold">Langkah ' . $no . ' &middot; ' . $judul . '</span>' . $badge . '</div>'
        . '<div class="card-body">' . $isi . '</div></div>';
};
?>
<p class="small text-muted mb-1"><a href="<?= e(url('/admin/semester')) ?>">&larr; Semester</a></p>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0">Buka Semester Baru: <?= e(Semester::label($semRow)) ?></h1>
    <?= View::partial('admin/semester/_status', ['status' => $semRow['status']]) ?>
</div>

<?php if (!$draft): ?>
    <div class="alert alert-info">Semester ini sudah berstatus <?= e(ucfirst($semRow['status'])) ?>. Wizard hanya untuk semester Draft.</div>
    <?php return; ?>
<?php endif; ?>

<div class="row">
<div class="col-12 col-xl-9">

<?php ob_start(); ?>
    <p class="mb-2">
        Tahun ajaran <strong><?= e($semRow['tahun_ajaran']) ?></strong>, semester <strong><?= e($semRow['semester']) ?></strong>,
        <?= e(tanggal_indo($semRow['tgl_mulai'])) ?> &ndash; <?= e(tanggal_indo($semRow['tgl_selesai'])) ?>.
    </p>
    <a href="<?= e(url('/admin/semester/' . $id . '/ubah')) ?>" class="btn btn-outline-secondary btn-sm">Ubah Data Semester</a>
<?= $langkah('Buat Semester (Draft)', true, (string) ob_get_clean()) ?>

<?php ob_start(); ?>
    <?php if ($sumber === null): ?>
        <p class="text-muted mb-0">Tidak ada semester sebelumnya. Lewati langkah ini.</p>
    <?php else: ?>
        <p class="mb-2">
            Semester sumber: <strong><?= e(Semester::label($sumber)) ?></strong>
            <?php if ($gantiTa): ?>
                <span class="badge text-bg-info">Ganti tahun ajaran &mdash; siswa naik kelas</span>
            <?php else: ?>
                <span class="badge text-bg-light border">Tahun ajaran sama</span>
            <?php endif; ?>
        </p>
        <p class="small text-muted">Isi semester baru saat ini: <?= (int) $ringkasan['kelas'] ?> kelas, <?= (int) $ringkasan['anggota'] ?> anggota kelas,
            <?= (int) $ringkasan['sekretaris'] ?> sekretaris, <?= (int) $ringkasan['jam'] ?> jam pelajaran, <?= (int) $ringkasan['jadwal'] ?> slot jadwal.</p>
        <a href="<?= e(url('/admin/semester/' . $id . '/salin')) ?>" class="btn btn-primary btn-sm">Pilih Data yang Disalin</a>
    <?php endif; ?>
<?= $langkah('Salin dari Semester Sebelumnya', $sumber === null || $sudahSalin, (string) ob_get_clean()) ?>

<?php ob_start(); ?>
    <p class="mb-2">Tambahkan kelas satu per satu (nama, tingkat, wali kelas). Nama dan tingkat kelas tidak diisi otomatis.</p>
    <p class="small mb-2">
        Saat ini: <strong><?= (int) $ringkasan['kelas'] ?> kelas</strong>
        <?php if ((int) $ringkasan['kelas_tanpa_wali'] > 0): ?>
            &middot; <span class="text-warning-emphasis"><?= (int) $ringkasan['kelas_tanpa_wali'] ?> kelas belum memiliki wali</span>
        <?php endif; ?>
    </p>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('/admin/semester/' . $id . '/kelas/tambah', ['kembali' => 'wizard'])) ?>" class="btn btn-primary btn-sm">+ Tambah Kelas</a>
        <a href="<?= e(url('/admin/kelas', ['semester' => $id])) ?>" class="btn btn-outline-secondary btn-sm">Lihat Daftar Kelas</a>
        <a href="<?= e(url('/admin/jam', ['semester' => $id])) ?>" class="btn btn-outline-secondary btn-sm">Jam Pelajaran (<?= (int) $ringkasan['jam'] ?>)</a>
        <a href="<?= e(url('/admin/jadwal', ['semester' => $id])) ?>" class="btn btn-outline-secondary btn-sm">Jadwal (<?= (int) $ringkasan['jadwal'] ?>)</a>
    </div>
<?= $langkah('Kelas Semester Baru', (int) $ringkasan['kelas'] > 0, (string) ob_get_clean()) ?>

<?php if ($gantiTa && $kenaikan !== null): ?>
    <?php ob_start(); ?>
        <p class="mb-2">Tentukan kelas tujuan setiap siswa dari <?= e(Semester::label($sumber)) ?>. Progres tersimpan sebagai draft.</p>
        <p class="mb-2">
            <?php if ($kenaikan['tanpa_tujuan'] > 0): ?>
                <span class="badge text-bg-danger fs-6"><?= (int) $kenaikan['tanpa_tujuan'] ?> siswa belum memiliki tujuan</span>
            <?php else: ?>
                <span class="badge text-bg-success">Semua siswa sudah memiliki tujuan</span>
            <?php endif; ?>
            <?php if ($kenaikan['diproses'] !== null): ?>
                <span class="small text-muted ms-2">Terakhir diproses <?= e(waktu_indo($kenaikan['diproses'])) ?><?= $kenaikan['terbaru'] ? '' : ' (draft berubah setelahnya, proses ulang)' ?></span>
            <?php endif; ?>
        </p>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('/admin/semester/' . $id . '/kenaikan')) ?>" class="btn btn-primary btn-sm">Atur Kenaikan Kelas</a>
            <a href="<?= e(url('/admin/semester/' . $id . '/kenaikan/ringkasan')) ?>" class="btn btn-outline-secondary btn-sm">Ringkasan &amp; Proses</a>
        </div>
    <?= $langkah('Kenaikan Kelas', $kenaikan['terbaru'], (string) ob_get_clean()) ?>
<?php endif; ?>

<?php ob_start(); ?>
    <p class="mb-2">Tambahkan guru dan siswa baru (manual atau import CSV), lalu tempatkan siswa baru ke kelasnya.</p>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('/admin/guru')) ?>" class="btn btn-outline-secondary btn-sm">Data Guru</a>
        <a href="<?= e(url('/admin/siswa', ['semester' => $id])) ?>" class="btn btn-outline-secondary btn-sm">Data Siswa Semester Ini</a>
        <a href="<?= e(url('/admin/import', ['jenis' => 'guru'])) ?>" class="btn btn-outline-secondary btn-sm">Import Guru (CSV)</a>
        <a href="<?= e(url('/admin/import', ['jenis' => 'siswa', 'semester' => $id])) ?>" class="btn btn-outline-secondary btn-sm">Import Siswa (CSV)</a>
        <a href="<?= e(url('/admin/siswa', ['semester' => $id, 'kelas' => 'tanpa'])) ?>" class="btn btn-outline-secondary btn-sm">Siswa Tanpa Kelas</a>
    </div>
<?= $langkah('Guru &amp; Siswa Baru', (int) $ringkasan['anggota'] > 0, (string) ob_get_clean()) ?>

<?php ob_start(); ?>
    <?php if ($syarat !== []): ?>
        <div class="alert alert-warning mb-2">
            <strong>Belum bisa diaktifkan:</strong>
            <ul class="mb-0"><?php foreach ($syarat as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>
    <p class="mb-2">
        Setelah diaktifkan, <strong><?= e(Semester::label($semRow)) ?></strong> menjadi semester Aktif
        <?php if ($aktif !== null): ?>dan <strong><?= e(Semester::label($aktif)) ?></strong> otomatis menjadi Arsip (hanya baca)<?php endif; ?>.
    </p>
    <form method="post" action="<?= e(url('/admin/semester/' . $id . '/aktifkan')) ?>"
          data-confirm="Aktifkan semester <?= e(Semester::label($semRow)) ?>?<?= $aktif ? ' Semester ' . e(Semester::label($aktif)) . ' akan menjadi Arsip dan tidak bisa diubah lagi.' : '' ?>">
        <?= csrf_field() ?>
        <button class="btn btn-success"<?= $syarat !== [] ? ' disabled' : '' ?>>Aktifkan Semester</button>
    </form>
<?= $langkah('Aktifkan Semester', false, (string) ob_get_clean()) ?>

</div>
</div>
