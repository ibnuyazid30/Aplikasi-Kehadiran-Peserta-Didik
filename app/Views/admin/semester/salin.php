<?php
/**
 * @var array $semRow
 * @var ?array $sumber
 * @var bool $gantiTa
 * @var array<string, bool> $opsi
 * @var array $ringkasanSumber
 * @var array $ringkasanBaru
 */

use App\Models\Semester;
use App\Services\SemesterService;

$id = (int) $semRow['id'];
$kunci = ['kelas' => 'kelas', 'anggota' => 'anggota', 'sekretaris' => 'sekretaris', 'jam' => 'jam', 'jadwal' => 'jadwal'];
$catatan = [
    'anggota'    => 'Butuh: Kelas. Hanya siswa berstatus aktif.',
    'sekretaris' => 'Butuh: Anggota kelas.',
    'kelas'      => 'Wali kelas hanya disalin bila gurunya masih aktif.',
    'jadwal'     => 'Butuh: Kelas dan Jam pelajaran. Slot dengan guru nonaktif / tidak lagi mengampu mapel dilewati.',
];
?>
<p class="small text-muted mb-1"><a href="<?= e(url('/admin/semester/' . $id . '/wizard')) ?>">&larr; Wizard <?= e(Semester::label($semRow)) ?></a></p>
<p class="small text-muted mb-1">Langkah 2</p>
<h1 class="h4 mb-3">Salin dari Semester Sebelumnya</h1>

<?php if ($sumber === null): ?>
    <div class="alert alert-info">Tidak ada semester sebelumnya untuk disalin.</div>
    <?php return; ?>
<?php endif; ?>

<div class="row justify-content-start">
    <div class="col-12 col-lg-8">
        <div class="alert <?= $gantiTa ? 'alert-info' : 'alert-light border' ?>">
            Sumber: <strong><?= e(Semester::label($sumber)) ?></strong> &rarr; <strong><?= e(Semester::label($semRow)) ?></strong>.
            <?php if ($gantiTa): ?>
                Ganti tahun ajaran: kelas, anggota kelas, sekretaris, dan jadwal tidak dicentang secara bawaan karena siswa naik kelas.
                Penempatan siswa dilakukan di langkah Kenaikan Kelas.
            <?php else: ?>
                Tahun ajaran sama: semua opsi dicentang secara bawaan.
            <?php endif; ?>
        </div>
        <div class="card shadow-sm">
            <div class="card-body">
                <form method="post" action="<?= e(url('/admin/semester/' . $id . '/salin')) ?>"
                      data-confirm="Salin data yang dicentang dari <?= e(Semester::label($sumber)) ?>?">
                    <?= csrf_field() ?>
                    <table class="table align-middle">
                        <thead><tr><th>Salin</th><th class="text-center">Di sumber</th><th class="text-center">Sudah ada di semester baru</th></tr></thead>
                        <tbody>
                        <?php foreach (SemesterService::OPSI_SALIN as $k => $label): ?>
                            <tr>
                                <td>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="opsi[]" value="<?= e($k) ?>" id="opsi-<?= e($k) ?>"<?= checked($opsi[$k] ?? false) ?>>
                                        <label class="form-check-label" for="opsi-<?= e($k) ?>"><?= e($label) ?></label>
                                    </div>
                                    <?php if (isset($catatan[$k])): ?><div class="small text-muted ms-4"><?= e($catatan[$k]) ?></div><?php endif; ?>
                                </td>
                                <td class="text-center"><?= (int) ($ringkasanSumber[$kunci[$k]] ?? 0) ?></td>
                                <td class="text-center"><?= (int) ($ringkasanBaru[$kunci[$k]] ?? 0) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="small text-muted">Bagian yang sudah berisi data di semester baru akan dilewati (tidak ditimpa).</p>
                    <div class="d-flex gap-2">
                        <button class="btn btn-primary">Salin Data Terpilih</button>
                        <a href="<?= e(url('/admin/semester/' . $id . '/wizard')) ?>" class="btn btn-outline-secondary">Lewati</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
