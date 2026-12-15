<?php
/**
 * Rekap per mata pelajaran.
 *
 * @var list<array> $semesterList
 * @var array  $semester
 * @var list<array> $pilihanList
 * @var array  $pilihan
 * @var array  $kelas
 * @var string $dari
 * @var string $sampai
 * @var string $kertas
 * @var array  $data
 */

use App\Core\View;
use App\Models\Semester;

$kunci = $pilihan['kelas_id'] . '-' . $pilihan['mapel_id'];
$query = ['semester' => (int) $semester['id'], 'pilihan' => $kunci, 'dari' => $dari, 'sampai' => $sampai];
?>
<h1 class="h4 mb-0">Rekap per Mata Pelajaran</h1>
<div class="small text-muted mb-3">
    <?= e($pilihan['mapel_nama']) ?> &middot; Kelas <?= e($kelas['nama']) ?> &middot; Guru: <?= e($pilihan['guru']) ?> &middot; <?= e(Semester::label($semester)) ?>
    <?php if ($semester['status'] === 'arsip'): ?><span class="badge text-bg-secondary">Arsip</span><?php endif; ?>
</div>

<?php if (\App\Core\Auth::hasRole('guru_mapel')): ?>
    <?= View::partial('guru/_nav', ['aktif' => 'rekap']) ?>
<?php endif; ?>

<form method="get" action="<?= e(url('/rekap/mapel')) ?>" class="card card-body shadow-sm mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-3">
            <label for="f-semester" class="form-label small mb-1">Semester</label>
            <select id="f-semester" name="semester" class="form-select form-select-sm" onchange="this.form.pilihan.selectedIndex=-1;this.form.dari.value='';this.form.sampai.value='';this.form.submit()">
                <?php foreach ($semesterList as $s): ?>
                    <option value="<?= (int) $s['id'] ?>"<?= selected($s['id'], $semester['id']) ?>><?= e(Semester::label($s)) ?> (<?= e(ucfirst($s['status'])) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-md-3">
            <label for="f-pilihan" class="form-label small mb-1">Kelas &amp; Mapel</label>
            <select id="f-pilihan" name="pilihan" class="form-select form-select-sm">
                <?php foreach ($pilihanList as $p): $k = $p['kelas_id'] . '-' . $p['mapel_id']; ?>
                    <option value="<?= e($k) ?>"<?= selected($kunci, $k) ?>><?= e($p['kelas_nama'] . ' — ' . $p['mapel_nama']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label for="f-dari" class="form-label small mb-1">Dari</label>
            <input type="date" id="f-dari" name="dari" value="<?= e($dari) ?>" min="<?= e($semester['tgl_mulai']) ?>" max="<?= e($semester['tgl_selesai']) ?>" class="form-control form-control-sm">
        </div>
        <div class="col-6 col-md-2">
            <label for="f-sampai" class="form-label small mb-1">Sampai</label>
            <input type="date" id="f-sampai" name="sampai" value="<?= e($sampai) ?>" min="<?= e($semester['tgl_mulai']) ?>" max="<?= e($semester['tgl_selesai']) ?>" class="form-control form-control-sm">
        </div>
        <div class="col-12 col-md-auto"><button class="btn btn-sm btn-primary">Tampilkan</button></div>
    </div>
</form>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <div class="small">
        Periode <strong><?= e(tanggal_indo($dari)) ?> s.d. <?= e(tanggal_indo($sampai)) ?></strong>
        &middot; pertemuan terisi <strong><?= (int) $data['pertemuan_terisi'] ?></strong> dari <?= (int) $data['pertemuan_jadwal'] ?> jam terjadwal
    </div>
    <?= View::partial('rekap/_cetak', ['path' => '/rekap/mapel/pdf', 'query' => $query, 'kertas' => $kertas, 'orientasi' => $orientasi]) ?>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <?= View::partial('rekap/_tabel_mapel', ['data' => $data, 'pdf' => false]) ?>
    </div>
</div>
<?= View::partial('rekap/_keterangan', ['kode' => ['S', 'I', 'A', 'D', 'C'], 'pdf' => false,
    'tambahan' => ['% Hadir = (pertemuan terisi − jam tidak hadir) ÷ pertemuan terisi']]) ?>
