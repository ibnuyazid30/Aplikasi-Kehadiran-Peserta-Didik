<?php
/**
 * @var array $semester
 * @var list<array> $semesters
 * @var list<array> $daftarKelas
 * @var ?array $kelasRow
 * @var array<int, array<int, array>> $perHari
 * @var array<string, array> $grid
 * @var array<string, string> $bentrok
 * @var list<array> $pasangan
 */

use App\Core\Session;
use App\Core\View;

$errors = form_errors();
$input = Session::getFlash('_jadwal_input');
$semId = (int) $semester['id'];
$arsip = $semester['status'] === 'arsip';
$hariList = array_keys($perHari);
$maksJam = $perHari === [] ? 0 : max(array_map('count', $perHari));
?>
<h1 class="h4 mb-2">Jadwal Pelajaran</h1>
<?= View::partial('partials/pilih_semester', ['semester' => $semester, 'semesters' => $semesters, 'path' => '/admin/jadwal']) ?>

<?php if ($daftarKelas === []): ?>
    <div class="alert alert-info">Belum ada kelas di semester ini. <a href="<?= e(url('/admin/kelas', ['semester' => $semId])) ?>" class="alert-link">Tambah kelas</a> terlebih dahulu.</div>
    <?php return; ?>
<?php endif; ?>
<?php if ($perHari === []): ?>
    <div class="alert alert-info">Jam pelajaran semester ini belum diatur. <a href="<?= e(url('/admin/jam', ['semester' => $semId])) ?>" class="alert-link">Atur jam pelajaran</a> terlebih dahulu.</div>
    <?php return; ?>
<?php endif; ?>

<form method="get" action="<?= e(url('/admin/jadwal')) ?>" class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <input type="hidden" name="semester" value="<?= $semId ?>">
    <label for="pilih-kelas" class="form-label mb-0 small text-muted">Kelas</label>
    <select id="pilih-kelas" name="kelas" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
        <?php foreach ($daftarKelas as $k): ?>
            <option value="<?= (int) $k['id'] ?>"<?= selected($k['id'], $kelasRow['id'] ?? '') ?>><?= e($k['nama']) ?></option>
        <?php endforeach; ?>
    </select>
    <noscript><button class="btn btn-sm btn-outline-secondary">Tampilkan</button></noscript>
    <?php if ($kelasRow !== null): ?>
        <span class="small text-muted">Wali kelas: <?= e($kelasRow['wali_nama'] ?? '-') ?></span>
    <?php endif; ?>
</form>

<?php if ($kelasRow !== null): ?>
<?php if ($errors !== []): ?>
    <div class="alert alert-danger">
        <strong>Slot bermasalah:</strong>
        <ul class="mb-0"><?php foreach ($errors as $pesan): ?><li><?= e($pesan) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>
<form method="post" action="<?= e(url('/admin/jadwal/' . (int) $kelasRow['id'])) ?>">
    <?= csrf_field() ?>
    <fieldset<?= $arsip ? ' disabled' : '' ?>>
    <div class="card shadow-sm mb-3">
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle mb-0 tabel-jadwal">
                <thead class="table-light">
                <tr>
                    <th class="text-center" style="width:4rem">Jam</th>
                    <?php foreach ($hariList as $hari): ?>
                        <th class="text-center" style="min-width:11rem"><?= e(nama_hari($hari)) ?></th>
                    <?php endforeach; ?>
                </tr>
                </thead>
                <tbody>
                <?php for ($ke = 1; $ke <= $maksJam; $ke++): ?>
                    <tr>
                        <th class="text-center"><?= $ke ?></th>
                        <?php foreach ($hariList as $hari):
                            $key = $hari . '-' . $ke;
                            $jam = $perHari[$hari][$ke] ?? null;
                            $ada = $grid[$key] ?? null;
                            ?>
                            <?php if ($jam === null): ?>
                                <td class="bg-body-secondary text-center text-muted small">&mdash;</td>
                                <?php continue; ?>
                            <?php endif; ?>
                            <td class="<?= isset($errors[$key]) ? 'table-danger' : '' ?>">
                                <div class="small text-muted mb-1"><?= e(substr((string) $jam['jam_mulai'], 0, 5)) ?>&ndash;<?= e(substr((string) $jam['jam_selesai'], 0, 5)) ?></div>
                                <?php if ($ada !== null && (int) $ada['terkunci'] === 1): ?>
                                    <div class="small">
                                        <strong><?= e($ada['mapel']) ?></strong><br><?= e($ada['guru']) ?>
                                        <div><span class="badge text-bg-secondary" title="Sudah ada data kehadiran">Terkunci</span></div>
                                    </div>
                                <?php else:
                                    $nilaiLama = $ada !== null ? $ada['mapel_id'] . ':' . $ada['guru_id'] : '';
                                    $nilai = is_array($input) && array_key_exists($key, $input) ? (string) $input[$key] : $nilaiLama;
                                    $adaDiPasangan = false;
                                    ?>
                                    <select name="slot[<?= e($key) ?>]" class="form-select form-select-sm" aria-label="<?= e(nama_hari($hari)) ?> jam ke-<?= $ke ?>">
                                        <option value="">&mdash; Kosong &mdash;</option>
                                        <?php foreach ($pasangan as $p):
                                            $v = $p['mapel_id'] . ':' . $p['guru_id'];
                                            $adaDiPasangan = $adaDiPasangan || $v === $nilai;
                                            $kelasLain = $bentrok[$p['guru_id'] . '-' . $hari . '-' . $ke] ?? null;
                                            ?>
                                            <option value="<?= e($v) ?>"<?= selected($nilai, $v) ?><?= $kelasLain !== null && $v !== $nilai ? ' disabled' : '' ?>>
                                                <?= e($p['mapel'] . ' — ' . $p['guru']) ?><?= $kelasLain !== null ? ' (mengajar di ' . e($kelasLain) . ')' : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                        <?php if ($nilai !== '' && !$adaDiPasangan && $ada !== null && $nilai === $nilaiLama): ?>
                                            <?php $guruMasihAktif = in_array((int) $ada['guru_id'], array_map('intval', array_column($pasangan, 'guru_id')), true); ?>
                                            <option value="<?= e($nilai) ?>" selected><?= e($ada['mapel'] . ' — ' . $ada['guru']) ?> (<?= $guruMasihAktif ? 'guru tidak lagi mengampu mapel ini' : 'guru nonaktif' ?>)</option>
                                        <?php endif; ?>
                                    </select>
                                <?php endif; ?>
                                <?php if (isset($errors[$key])): ?>
                                    <div class="text-danger small mt-1"><?= e($errors[$key]) ?></div>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endfor; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php if (!$arsip): ?>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <button class="btn btn-primary">Simpan Jadwal <?= e($kelasRow['nama']) ?></button>
            <span class="small text-muted">Pilihan berisi pasangan mapel &ndash; guru aktif yang mengampunya. Guru yang sudah mengajar di kelas lain pada jam yang sama tidak bisa dipilih. Slot yang sudah memiliki data kehadiran terkunci.</span>
        </div>
    <?php endif; ?>
    </fieldset>
</form>
<?php endif; ?>
