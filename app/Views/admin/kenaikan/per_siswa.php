<?php
/**
 * @var array $baru
 * @var array $sumber
 * @var array $kelasAsal  (dengan 'pilihan' bila tersedia)
 * @var list<array> $draft
 * @var list<array> $kelasBaru
 */

use App\Models\Semester;
use App\Services\KenaikanKelasService;

$id = (int) $baru['id'];
$pilihanKelas = (string) ($kelasAsal['pilihan'] ?? '');
$namaKelasBaru = [];
foreach ($kelasBaru as $kb) {
    $namaKelasBaru['kelas:' . $kb['id']] = $kb['nama'];
}
$labelPilihanKelas = $pilihanKelas === 'lulus' ? 'Lulus' : ($namaKelasBaru[$pilihanKelas] ?? '');
$tingkatSama = array_filter($kelasBaru, static fn ($kb) => (int) $kb['tingkat'] === (int) $kelasAsal['tingkat']);
?>
<p class="small text-muted mb-1"><a href="<?= e(url('/admin/semester/' . $id . '/kenaikan')) ?>">&larr; Kenaikan Kelas</a></p>
<h1 class="h4 mb-1">Atur per Siswa &middot; <?= e($kelasAsal['nama']) ?></h1>
<p class="text-muted small mb-3">
    Pilihan kelas untuk <?= e($kelasAsal['nama']) ?>:
    <strong><?= $labelPilihanKelas !== '' ? e($labelPilihanKelas) : 'belum dipilih' ?></strong>.
    Siswa dengan pilihan &ldquo;Ikuti pilihan kelas&rdquo; mengikuti pilihan tersebut; pilihan per siswa selalu mengalahkan pilihan kelas.
</p>

<form method="post" action="<?= e(url('/admin/semester/' . $id . '/kenaikan/kelas/' . (int) $kelasAsal['id'])) ?>">
    <?= csrf_field() ?>
    <div class="card shadow-sm mb-3">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                <tr><th style="width:3rem">No</th><th>Nama</th><th>NIS</th><th>L/P</th><th style="min-width:16rem">Tujuan</th></tr>
                </thead>
                <tbody>
                <?php if ($draft === []): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">Tidak ada siswa di kelas ini.</td></tr>
                <?php endif; ?>
                <?php foreach ($draft as $i => $d):
                    $nilai = (int) $d['diatur_per_siswa'] === 1 ? KenaikanKelasService::nilaiPilihan($d) : '';
                    $tanpa = $d['tujuan'] === null;
                    ?>
                    <tr class="<?= $tanpa ? 'table-warning' : '' ?>">
                        <td><?= $i + 1 ?></td>
                        <td>
                            <?= e($d['nama']) ?>
                            <?php if ($d['siswa_status'] !== 'aktif'): ?>
                                <span class="badge text-bg-secondary"><?= e(label_status_siswa($d['siswa_status'])) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= $d['nis'] !== null ? e($d['nis']) : '<span class="text-muted small">-</span>' ?></td>
                        <td><?= e($d['jenis_kelamin']) ?></td>
                        <td>
                            <select name="tujuan[<?= (int) $d['siswa_id'] ?>]" class="form-select form-select-sm" aria-label="Tujuan <?= e($d['nama']) ?>">
                                <option value=""><?= $labelPilihanKelas !== '' ? '-- Ikuti pilihan kelas (' . e($labelPilihanKelas) . ') --' : '-- Pilih Tujuan --' ?></option>
                                <optgroup label="Naik / pindah ke kelas">
                                    <?php foreach ($kelasBaru as $kb): ?>
                                        <option value="kelas:<?= (int) $kb['id'] ?>"<?= selected($nilai, 'kelas:' . $kb['id']) ?>><?= e($kb['nama']) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                                <?php if ($tingkatSama !== []): ?>
                                    <optgroup label="Tinggal kelas (tingkat <?= e(romawi((int) $kelasAsal['tingkat'])) ?>)">
                                        <?php foreach ($tingkatSama as $kb): ?>
                                            <option value="tinggal:<?= (int) $kb['id'] ?>"<?= selected($nilai, 'tinggal:' . $kb['id']) ?>>Tinggal Kelas &rarr; <?= e($kb['nama']) ?></option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                                <optgroup label="Status">
                                    <option value="lulus"<?= selected($nilai, 'lulus') ?>>Lulus</option>
                                    <option value="pindah"<?= selected($nilai, 'pindah') ?>>Pindah</option>
                                    <option value="keluar"<?= selected($nilai, 'keluar') ?>>Keluar</option>
                                </optgroup>
                            </select>
                            <?php if ($tanpa): ?><div class="small text-warning-emphasis mt-1">Belum memiliki tujuan</div><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php if ($tingkatSama === []): ?>
        <p class="small text-muted">Opsi Tinggal Kelas muncul bila semester baru memiliki kelas dengan tingkat <?= e(romawi((int) $kelasAsal['tingkat'])) ?>.</p>
    <?php endif; ?>
    <div class="d-flex gap-2">
        <button class="btn btn-primary">Simpan</button>
        <a href="<?= e(url('/admin/semester/' . $id . '/kenaikan')) ?>" class="btn btn-outline-secondary">Kembali</a>
    </div>
</form>
