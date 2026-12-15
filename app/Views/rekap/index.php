<?php
/**
 * Rekap kehadiran per kelas: ringkas, matriks bulanan, cabut terbanyak.
 *
 * @var list<array> $semesterList
 * @var array  $semester
 * @var list<array> $kelasList
 * @var array  $kelas
 * @var string $jenis
 * @var string $dari
 * @var string $sampai
 * @var array  $bulanList
 * @var string $bulan
 * @var string $tanggal
 * @var array  $mingguList
 * @var string $minggu
 * @var bool   $semua
 * @var string $kertas
 * @var array  $data
 */

use App\Controllers\RekapController;
use App\Core\View;
use App\Models\Semester;

$dasar = ['semester' => (int) $semester['id'], 'kelas' => (int) $kelas['id']];
$periodeQuery = match ($jenis) {
    'matriks'  => ['bulan' => $bulan],
    'harian'   => ['tanggal' => $tanggal] + ($semua ? ['semua' => 1] : []),
    'mingguan' => ['minggu' => $minggu],
    default    => ['dari' => $dari, 'sampai' => $sampai],
};
$batasAkhir = min($semester['tgl_selesai'], max($semester['tgl_mulai'], today()));
?>
<h1 class="h4 mb-0">Rekap Kehadiran</h1>
<div class="small text-muted mb-3">
    Kelas <?= e($kelas['nama']) ?> &middot; Wali Kelas: <?= e($kelas['wali_nama'] ?? '-') ?> &middot; <?= e(Semester::label($semester)) ?>
    <?php if ($semester['status'] === 'arsip'): ?><span class="badge text-bg-secondary">Arsip</span><?php endif; ?>
</div>

<form method="get" action="<?= e(url('/rekap')) ?>" class="card card-body shadow-sm mb-3">
    <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-3">
            <label for="f-semester" class="form-label small mb-1">Semester</label>
            <select id="f-semester" name="semester" class="form-select form-select-sm" onchange="this.form.kelas.selectedIndex=-1;['dari','sampai','tanggal','minggu','bulan'].forEach(n=>{if(this.form[n])this.form[n].value=''});this.form.submit()">
                <?php foreach ($semesterList as $s): ?>
                    <option value="<?= (int) $s['id'] ?>"<?= selected($s['id'], $semester['id']) ?>><?= e(Semester::label($s)) ?> (<?= e(ucfirst($s['status'])) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label for="f-kelas" class="form-label small mb-1">Kelas</label>
            <select id="f-kelas" name="kelas" class="form-select form-select-sm">
                <?php foreach ($kelasList as $k): ?>
                    <option value="<?= (int) $k['id'] ?>"<?= selected($k['id'], $kelas['id']) ?>><?= e($k['nama']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ($jenis === 'harian'): ?>
            <div class="col-6 col-md-2">
                <label for="f-tanggal" class="form-label small mb-1">Tanggal</label>
                <input type="date" id="f-tanggal" name="tanggal" value="<?= e($tanggal) ?>" min="<?= e($semester['tgl_mulai']) ?>" max="<?= e($semester['tgl_selesai']) ?>" class="form-control form-control-sm">
            </div>
            <div class="col-12 col-md-auto">
                <div class="form-check mb-1">
                    <input class="form-check-input" type="checkbox" name="semua" value="1" id="f-semua"<?= checked($semua) ?> onchange="this.form.submit()">
                    <label class="form-check-label small" for="f-semua">Tampilkan semua siswa</label>
                </div>
            </div>
            <input type="hidden" name="dari" value="<?= e($dari) ?>"><input type="hidden" name="sampai" value="<?= e($sampai) ?>">
        <?php elseif ($jenis === 'mingguan'): ?>
            <div class="col-12 col-md-3">
                <label for="f-minggu" class="form-label small mb-1">Minggu</label>
                <select id="f-minggu" name="minggu" class="form-select form-select-sm">
                    <?php foreach ($mingguList as $k => $label): ?>
                        <option value="<?= e($k) ?>"<?= selected($minggu, $k) ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <input type="hidden" name="dari" value="<?= e($dari) ?>"><input type="hidden" name="sampai" value="<?= e($sampai) ?>">
        <?php elseif ($jenis === 'matriks'): ?>
            <div class="col-6 col-md-3">
                <label for="f-bulan" class="form-label small mb-1">Bulan</label>
                <select id="f-bulan" name="bulan" class="form-select form-select-sm">
                    <?php foreach ($bulanList as $k => $label): ?>
                        <option value="<?= e($k) ?>"<?= selected($bulan, $k) ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <input type="hidden" name="dari" value="<?= e($dari) ?>"><input type="hidden" name="sampai" value="<?= e($sampai) ?>">
        <?php else: ?>
            <div class="col-6 col-md-2">
                <label for="f-dari" class="form-label small mb-1">Dari</label>
                <input type="date" id="f-dari" name="dari" value="<?= e($dari) ?>" min="<?= e($semester['tgl_mulai']) ?>" max="<?= e($semester['tgl_selesai']) ?>" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label for="f-sampai" class="form-label small mb-1">Sampai</label>
                <input type="date" id="f-sampai" name="sampai" value="<?= e($sampai) ?>" min="<?= e($semester['tgl_mulai']) ?>" max="<?= e($semester['tgl_selesai']) ?>" class="form-control form-control-sm">
            </div>
        <?php endif; ?>
        <div class="col-12 col-md-auto">
            <button class="btn btn-sm btn-primary">Tampilkan</button>
            <?php if (!in_array($jenis, ['matriks', 'harian', 'mingguan'], true)): ?>
                <a class="btn btn-sm btn-link" href="<?= e(url('/rekap', $dasar + ['jenis' => $jenis])) ?>">Seluruh semester s.d. hari ini</a>
            <?php endif; ?>
        </div>
    </div>
</form>

<ul class="nav nav-tabs mb-3">
    <?php foreach (RekapController::JENIS as $k => $label): ?>
        <li class="nav-item">
            <a class="nav-link<?= $jenis === $k ? ' active' : '' ?>" href="<?= e(url('/rekap', $dasar + ['jenis' => $k, 'dari' => $dari, 'sampai' => $sampai, 'bulan' => $bulan, 'tanggal' => $tanggal, 'minggu' => $minggu])) ?>"><?= e($label) ?></a>
        </li>
    <?php endforeach; ?>
</ul>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <div class="small">
        <?php if ($jenis === 'matriks'): ?>
            <strong><?= e($bulanList[$bulan] ?? '') ?></strong>
        <?php elseif ($jenis === 'harian'): ?>
            <strong><?= e(tanggal_indo($tanggal, true)) ?></strong>
            <?php if ($data['jenis']['jenis'] === 'efektif'): ?>
                &middot; <strong><?= (int) $data['jam_terisi'] ?></strong> dari <?= count($data['jam']) ?> jam sudah diisi
                &middot; <?= count($data['baris']) ?> siswa <?= $semua ? 'ditampilkan' : 'tidak hadir (minimal 1 jam)' ?> dari <?= (int) $data['jumlah_siswa'] ?>
            <?php endif; ?>
        <?php elseif ($jenis === 'mingguan'): ?>
            <strong><?= e($mingguList[$minggu] ?? '') ?></strong>
        <?php else: ?>
            Periode <strong><?= e(tanggal_indo($dari)) ?> s.d. <?= e(tanggal_indo($sampai)) ?></strong>
        <?php endif; ?>
        <?php if ($jenis === 'ringkas'): ?>
            &middot; hari terisi <strong><?= (int) $data['hari_terisi'] ?></strong> dari <?= (int) $data['hari_efektif'] ?> hari efektif
            &middot; <?= (int) $data['jam_terisi'] ?> sesi jam pelajaran terisi
        <?php endif; ?>
    </div>
    <?= View::partial('rekap/_cetak', ['path' => '/rekap/pdf', 'query' => $dasar + ['jenis' => $jenis] + $periodeQuery, 'kertas' => $kertas, 'orientasi' => $orientasi]) ?>
</div>

<?php if ($jenis === 'ringkas' && $data['hari_efektif'] > 0 && $data['hari_terisi'] / $data['hari_efektif'] < 0.7): ?>
    <div class="alert alert-warning py-2 small">Tingkat pengisian kelas ini di bawah 70%; data rekap mungkin belum lengkap.</div>
<?php endif; ?>

<div class="card shadow-sm">
    <div class="table-responsive">
        <?php if ($jenis === 'ringkas'): ?>
            <?= View::partial('rekap/_tabel_ringkas', ['data' => $data, 'pdf' => false]) ?>
        <?php elseif ($jenis === 'harian'): ?>
            <?= View::partial('rekap/_tabel_harian', ['data' => $data, 'pdf' => false, 'semua' => $semua]) ?>
        <?php elseif ($jenis === 'mingguan'): ?>
            <?= View::partial('rekap/_tabel_mingguan', ['data' => $data, 'pdf' => false]) ?>
        <?php elseif ($jenis === 'matriks'): ?>
            <?= View::partial('rekap/_tabel_matriks', ['data' => $data, 'pdf' => false]) ?>
        <?php else: ?>
            <?= View::partial('rekap/_tabel_cabut', ['cabut' => $data['cabut'], 'pdf' => false]) ?>
        <?php endif; ?>
    </div>
</div>

<?php if ($jenis === 'harian' || $jenis === 'mingguan'): ?>
    <?= View::partial('rekap/_keterangan', ['kode' => ['S', 'I', 'A', 'D', 'C'], 'pdf' => false,
        'tambahan' => ['kosong = hadir', '<strong>–</strong> (abu-abu) = jam belum diisi', ($jenis === 'mingguan' ? '<strong>Hr</strong>' : '<strong>Status Harian</strong>') . ' = status harian (C tidak mengubah status harian)']]) ?>
<?php elseif ($jenis === 'matriks'): ?>
    <?= View::partial('rekap/_keterangan', ['kode' => ['S', 'I', 'A', 'D'], 'pdf' => false,
        'tambahan' => ['<span class="d-inline-block border" style="width:1em;height:1em;background:#dee2e6;vertical-align:middle"></span> = Minggu / hari libur / bukan hari sekolah', '<strong>·</strong> = belum diisi']]) ?>
<?php elseif ($jenis === 'ringkas'): ?>
    <?= View::partial('rekap/_keterangan', ['kode' => ['S', 'I', 'A', 'D', 'C'], 'pdf' => false,
        'tambahan' => ['% Hadir = (hari terisi − hari tidak hadir) ÷ hari terisi']]) ?>
    <h2 class="h6 mt-4">Cabut Terbanyak</h2>
    <div class="card shadow-sm"><div class="table-responsive">
        <?= View::partial('rekap/_tabel_cabut', ['cabut' => $data['cabut'], 'pdf' => false]) ?>
    </div></div>
<?php else: ?>
    <?= View::partial('rekap/_keterangan', ['kode' => ['C'], 'pdf' => false]) ?>
<?php endif; ?>
