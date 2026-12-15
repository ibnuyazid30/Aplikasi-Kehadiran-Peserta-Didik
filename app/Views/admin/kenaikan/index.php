<?php
/**
 * @var array $baru
 * @var array $sumber
 * @var list<array> $kelasAsal
 * @var list<array> $kelasBaru
 * @var int $tanpa
 * @var list<array> $guru
 */

use App\Core\View;
use App\Models\Semester;

$id = (int) $baru['id'];
?>
<p class="small text-muted mb-1"><a href="<?= e(url('/admin/semester/' . $id . '/wizard')) ?>">&larr; Wizard <?= e(Semester::label($baru)) ?></a></p>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h1 class="h4 mb-0">Kenaikan Kelas</h1>
    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalKelasBaru">+ Tambah Kelas Baru</button>
</div>
<p class="text-muted small mb-3">
    Dari <strong><?= e(Semester::label($sumber)) ?></strong> ke <strong><?= e(Semester::label($baru)) ?></strong>.
    Pilih kelas tujuan untuk setiap kelas lama. Sistem tidak mengisi tujuan secara otomatis.
</p>

<div class="alert <?= $tanpa > 0 ? 'alert-warning' : 'alert-success' ?> d-flex flex-wrap justify-content-between align-items-center gap-2" id="penghitung-tujuan">
    <span>
        <?php if ($tanpa > 0): ?>
            <strong><?= (int) $tanpa ?> siswa belum memiliki tujuan.</strong> Semester baru tidak bisa diaktifkan sebelum semua siswa aktif memiliki tujuan.
        <?php else: ?>
            <strong>Semua siswa sudah memiliki tujuan.</strong> Lanjutkan ke ringkasan untuk memproses.
        <?php endif; ?>
    </span>
    <a href="<?= e(url('/admin/semester/' . $id . '/kenaikan/ringkasan')) ?>" class="btn btn-sm <?= $tanpa > 0 ? 'btn-outline-secondary' : 'btn-success' ?>">Ringkasan &amp; Proses &rarr;</a>
</div>

<?php if ($kelasBaru === []): ?>
    <div class="alert alert-info">Semester baru belum memiliki kelas. Klik <strong>+ Tambah Kelas Baru</strong> untuk membuat kelas tujuan.</div>
<?php endif; ?>

<form method="post" action="<?= e(url('/admin/semester/' . $id . '/kenaikan')) ?>">
    <?= csrf_field() ?>
    <div class="card shadow-sm mb-3">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                <tr><th>Kelas Lama</th><th class="text-center">Jumlah Siswa</th><th style="min-width:15rem">Kelas Tujuan</th><th class="text-center">Belum Ada Tujuan</th><th class="text-end">Per Siswa</th></tr>
                </thead>
                <tbody>
                <?php if ($kelasAsal === []): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">Semester <?= e(Semester::label($sumber)) ?> tidak memiliki kelas.</td></tr>
                <?php endif; ?>
                <?php foreach ($kelasAsal as $k): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($k['nama']) ?> <span class="text-muted small">(<?= e(romawi((int) $k['tingkat'])) ?>)</span></td>
                        <td class="text-center"><?= (int) $k['jumlah_draft'] ?></td>
                        <td>
                            <select name="tujuan[<?= (int) $k['id'] ?>]" class="form-select form-select-sm" aria-label="Kelas tujuan <?= e($k['nama']) ?>"
                                    <?= (int) $k['jumlah_draft'] === (int) $k['per_siswa'] && (int) $k['jumlah_draft'] > 0 ? 'title="Semua siswa diatur per siswa"' : '' ?>>
                                <option value="">-- Pilih Kelas Tujuan --</option>
                                <?php foreach ($kelasBaru as $kb): ?>
                                    <option value="kelas:<?= (int) $kb['id'] ?>"<?= selected($k['pilihan'], 'kelas:' . $kb['id']) ?>><?= e($kb['nama']) ?></option>
                                <?php endforeach; ?>
                                <option value="lulus"<?= selected($k['pilihan'], 'lulus') ?>>Lulus</option>
                            </select>
                            <?php if ((int) $k['per_siswa'] > 0): ?>
                                <div class="small text-muted mt-1"><?= (int) $k['per_siswa'] ?> siswa diatur per siswa (tidak mengikuti pilihan kelas).</div>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php if ((int) $k['tanpa_tujuan'] > 0): ?>
                                <span class="badge text-bg-warning"><?= (int) $k['tanpa_tujuan'] ?></span>
                            <?php else: ?>
                                <span class="text-success">&#10003;</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <a href="<?= e(url('/admin/semester/' . $id . '/kenaikan/kelas/' . (int) $k['id'])) ?>" class="btn btn-outline-secondary btn-sm text-nowrap">Atur per Siswa</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <button class="btn btn-primary">Simpan Draft</button>
        <span class="small text-muted">Draft tersimpan dan bisa dilanjutkan kapan saja (juga setelah logout). Pilihan per siswa selalu mengalahkan pilihan per kelas.</span>
    </div>
</form>

<div class="modal fade" id="modalKelasBaru" tabindex="-1" aria-labelledby="modalKelasBaruJudul" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" action="<?= e(url('/admin/semester/' . $id . '/kelas')) ?>" class="modal-content" novalidate data-form-wajib>
            <?= csrf_field() ?>
            <input type="hidden" name="kembali" value="kenaikan">
            <div class="modal-header">
                <h2 class="modal-title h5" id="modalKelasBaruJudul">Tambah Kelas Baru (<?= e(Semester::label($baru)) ?>)</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <?= View::partial('admin/kelas/_fields', ['errors' => [], 'nama' => '', 'tingkat' => '', 'wali' => '', 'guru' => $guru, 'prefix' => 'kb-']) ?>
                <p class="small text-muted mt-2 mb-0">Pilihan yang belum disimpan di tabel akan hilang. Simpan draft terlebih dahulu bila perlu.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button class="btn btn-primary">Simpan Kelas</button>
            </div>
        </form>
    </div>
</div>
