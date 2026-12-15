<?php
/**
 * @var array $semester
 * @var list<array> $semesters
 * @var array<int, array<int, array>> $perHari
 */

use App\Core\Session;
use App\Core\View;
use App\Models\JamPelajaran;

$errors = form_errors();
$input = Session::getFlash('_jam_input');
$semId = (int) $semester['id'];
$arsip = $semester['status'] === 'arsip';

$hariSekolah = $input['hari_sekolah'] ?? (isset($perHari[6]) ? 6 : 5);
$nilai = static function (string $jenis, int $hari, int $ke) use ($input, $perHari): string {
    if (is_array($input)) {
        return (string) ($input[$jenis][$hari][$ke] ?? '');
    }
    $kolom = $jenis === 'mulai' ? 'jam_mulai' : 'jam_selesai';
    return isset($perHari[$hari][$ke]) ? substr((string) $perHari[$hari][$ke][$kolom], 0, 5) : '';
};
$jumlah = static function (int $hari) use ($input, $perHari): int {
    if (is_array($input)) {
        return (int) ($input['jumlah'][$hari] ?? 0);
    }
    return isset($perHari[$hari]) ? count($perHari[$hari]) : ($hari === 5 ? 6 : 8);
};
?>
<h1 class="h4 mb-2">Jam Pelajaran</h1>
<?= View::partial('partials/pilih_semester', ['semester' => $semester, 'semesters' => $semesters, 'path' => '/admin/jam']) ?>

<?php if ($perHari === [] && !is_array($input)): ?>
    <div class="alert alert-info small">Jam pelajaran semester ini belum diatur. Isian di bawah adalah contoh awal; sesuaikan lalu simpan.</div>
<?php endif; ?>
<?php if (isset($errors['_simpan'])): ?>
    <div class="alert alert-danger"><?= e($errors['_simpan']) ?></div>
<?php endif; ?>
<?php if (isset($errors['hari'])): ?>
    <div class="alert alert-danger"><?= e($errors['hari']) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url('/admin/semester/' . $semId . '/jam')) ?>" novalidate>
    <?= csrf_field() ?>
    <fieldset<?= $arsip ? ' disabled' : '' ?>>
        <div class="card shadow-sm mb-3">
            <div class="card-body d-flex flex-wrap align-items-center gap-3">
                <span class="fw-semibold">Hari sekolah:</span>
                <div class="form-check form-check-inline mb-0">
                    <input class="form-check-input" type="radio" name="hari_sekolah" id="hs5" value="5"<?= checked((int) $hariSekolah === 5) ?>>
                    <label class="form-check-label" for="hs5">5 hari (Senin&ndash;Jumat)</label>
                </div>
                <div class="form-check form-check-inline mb-0">
                    <input class="form-check-input" type="radio" name="hari_sekolah" id="hs6" value="6"<?= checked((int) $hariSekolah === 6) ?>>
                    <label class="form-check-label" for="hs6">6 hari (Senin&ndash;Sabtu)</label>
                </div>
            </div>
        </div>

        <div class="alert alert-info small py-2 d-none" id="info-salin-jam" role="status" aria-live="polite"></div>

        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
            <?php for ($hari = 1; $hari <= 6; $hari++): $n = $jumlah($hari); ?>
                <div class="col"<?= $hari === 6 ? ' data-tampil-jika="input[name=hari_sekolah]" data-nilai="6" data-biarkan-input' : '' ?>>
                    <div class="card shadow-sm h-100">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span class="fw-semibold"><?= e(nama_hari($hari)) ?></span>
                            <div class="d-flex align-items-center gap-2">
                                <?php if (!$arsip): ?>
                                    <div class="dropdown">
                                        <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown"
                                                aria-expanded="false" title="Salin jam <?= e(nama_hari($hari)) ?> ke hari lain">Salin ke</button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <?php for ($ke = 1; $ke <= 6; $ke++): if ($ke === $hari) { continue; } ?>
                                                <li<?= $ke === 6 ? ' data-hanya-6-hari' : '' ?>>
                                                    <button type="button" class="dropdown-item" data-salin-jam="<?= $hari ?>" data-salin-ke="<?= $ke ?>"><?= e(nama_hari($ke)) ?></button>
                                                </li>
                                            <?php endfor; ?>
                                            <li><hr class="dropdown-divider"></li>
                                            <li><button type="button" class="dropdown-item" data-salin-jam="<?= $hari ?>" data-salin-ke="semua">Semua hari lain</button></li>
                                        </ul>
                                    </div>
                                <?php endif; ?>
                                <select name="jumlah[<?= $hari ?>]" class="form-select form-select-sm w-auto<?= invalid($errors, "jumlah.$hari") ?>"
                                        data-jumlah-jam="#jam-hari-<?= $hari ?>" data-hari="<?= $hari ?>" data-nama-hari="<?= e(nama_hari($hari)) ?>"
                                        aria-label="Jumlah jam <?= e(nama_hari($hari)) ?>">
                                    <?php for ($j = 1; $j <= JamPelajaran::MAKS_JAM; $j++): ?>
                                        <option value="<?= $j ?>"<?= selected($n, $j) ?>><?= $j ?> jam</option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                        </div>
                        <div class="card-body p-2" id="jam-hari-<?= $hari ?>">
                            <?= feedback($errors, "jumlah.$hari") ?>
                            <table class="table table-sm align-middle mb-0">
                                <thead><tr><th>Ke</th><th>Mulai</th><th>Selesai</th></tr></thead>
                                <tbody>
                                <?php for ($ke = 1; $ke <= JamPelajaran::MAKS_JAM; $ke++): $key = "jam.$hari.$ke"; ?>
                                    <tr data-jam-ke="<?= $ke ?>">
                                        <td class="text-muted"><?= $ke ?></td>
                                        <td><input type="time" name="mulai[<?= $hari ?>][<?= $ke ?>]" value="<?= e($nilai('mulai', $hari, $ke)) ?>"
                                                   class="form-control form-control-sm<?= invalid($errors, $key) ?>" aria-label="Jam ke-<?= $ke ?> mulai"></td>
                                        <td><input type="time" name="selesai[<?= $hari ?>][<?= $ke ?>]" value="<?= e($nilai('selesai', $hari, $ke)) ?>"
                                                   class="form-control form-control-sm<?= invalid($errors, $key) ?>" aria-label="Jam ke-<?= $ke ?> selesai"></td>
                                    </tr>
                                    <?php if (isset($errors[$key])): ?>
                                        <tr data-jam-ke="<?= $ke ?>"><td colspan="3" class="text-danger small border-0 pt-0"><?= e($errors[$key]) ?></td></tr>
                                    <?php endif; ?>
                                <?php endfor; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endfor; ?>
        </div>

        <?php if (!$arsip): ?>
            <div class="mt-3 d-flex flex-wrap gap-2 align-items-center">
                <button class="btn btn-primary">Simpan Jam Pelajaran</button>
                <span class="small text-muted">Maksimal <?= JamPelajaran::MAKS_JAM ?> jam per hari. Jam yang sudah dipakai jadwal tidak dapat dihapus.</span>
            </div>
        <?php endif; ?>
    </fieldset>
</form>
