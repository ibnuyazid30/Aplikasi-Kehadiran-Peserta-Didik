<?php
/**
 * @var string $jenis
 * @var list<array> $semesters  semester Aktif/Draft
 * @var ?array $semester        semester bawaan (aktif)
 * @var list<array> $riwayat
 */

use App\Models\Semester;
use App\Services\CsvImportService;

$keterangan = [
    'guru'  => [
        'Kolom: <code>nama; nip; email; username; kode_mapel_1; kode_mapel_2</code>',
        'NIP boleh kosong (guru honorer); jika diisi harus 18 digit dan unik.',
        'Username boleh kosong &rarr; dibuat otomatis dari nama. Kode mapel 2 boleh kosong; maksimal 2 mapel.',
        'Data dicocokkan berdasarkan NIP (atau username jika NIP kosong): cocok &rarr; Update, tidak cocok &rarr; Baru.',
        'Guru baru otomatis mendapat akun dengan Password Default Guru dan wajib ganti password.',
    ],
    'siswa' => [
        'Kolom: <code>nama; jenis_kelamin; nis; nisn; kelas</code>',
        'Jenis kelamin L/P. NIS boleh kosong (jika diisi harus unik). NISN wajib 10 digit dan unik.',
        'Kelas = nama kelas di semester tujuan yang dipilih (wajib diisi).',
        'Data dicocokkan berdasarkan NISN: cocok &rarr; Update (termasuk pindah kelas), tidak cocok &rarr; Baru.',
    ],
    'mapel' => [
        'Kolom: <code>kode; nama</code>',
        'Data dicocokkan berdasarkan kode: cocok &rarr; Update nama, tidak cocok &rarr; Baru.',
    ],
    'kelas' => [
        'Kolom: <code>nama; tingkat; wali_kelas</code>',
        'Tingkat 7&ndash;12 atau VII&ndash;XII. Wali kelas diisi NIP guru (atau username jika guru tanpa NIP); boleh kosong.',
        'Data dicocokkan berdasarkan nama kelas di semester tujuan: cocok &rarr; Update tingkat dan wali (wali kosong = wali lama tetap), tidak cocok &rarr; Baru.',
        'Satu guru maksimal menjadi wali satu kelas per semester; pertukaran wali antar kelas dalam satu file diperbolehkan.',
    ],
];
$pakaiSemester = in_array($jenis, CsvImportService::PAKAI_SEMESTER, true);
?>
<h1 class="h4 mb-3">Import CSV</h1>

<ul class="nav nav-tabs mb-3">
    <?php foreach (CsvImportService::LABEL as $k => $label): ?>
        <li class="nav-item">
            <a class="nav-link<?= $k === $jenis ? ' active' : '' ?>" href="<?= e(url('/admin/import', ['jenis' => $k])) ?>"><?= e($label) ?></a>
        </li>
    <?php endforeach; ?>
</ul>

<div class="row g-3">
    <div class="col-12 col-lg-7">
        <div class="card shadow-sm">
            <div class="card-header fw-semibold">Import <?= e(CsvImportService::LABEL[$jenis]) ?></div>
            <div class="card-body">
                <ol class="small ps-3">
                    <li>Unduh template, isi di Excel/Spreadsheet, lalu simpan sebagai CSV (pemisah koma atau titik koma).</li>
                    <li>Upload file &rarr; periksa halaman pratinjau (Baru / Update / Error).</li>
                    <li>Klik <strong>Proses</strong>: hanya baris valid yang disimpan.</li>
                </ol>
                <ul class="small text-muted ps-3">
                    <?php foreach ($keterangan[$jenis] as $k): ?><li><?= $k ?></li><?php endforeach; ?>
                </ul>
                <a href="<?= e(url('/templates/template_' . $jenis . '.csv')) ?>" class="btn btn-outline-secondary btn-sm mb-3" download>Unduh Template CSV</a>

                <?php if ($pakaiSemester && $semesters === []): ?>
                    <div class="alert alert-info mb-0">Belum ada semester Aktif atau Draft untuk <?= $jenis === 'kelas' ? 'menambah kelas' : 'menempatkan siswa' ?>.</div>
                <?php else: ?>
                    <form method="post" action="<?= e(url('/admin/import/' . $jenis)) ?>" enctype="multipart/form-data" novalidate data-form-wajib>
                        <?= csrf_field() ?>
                        <?php if ($pakaiSemester): ?>
                            <div class="mb-3">
                                <label for="semester" class="form-label">Semester tujuan<?= $jenis === 'siswa' ? ' (penempatan kelas)' : '' ?></label>
                                <select id="semester" name="semester" class="form-select" required>
                                    <?php foreach ($semesters as $s): ?>
                                        <option value="<?= (int) $s['id'] ?>"<?= selected($s['id'], $semester['id'] ?? '') ?>>
                                            <?= e(Semester::label($s)) ?> (<?= e(ucfirst($s['status'])) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                        <div class="mb-3">
                            <label for="file" class="form-label">File CSV</label>
                            <input type="file" id="file" name="file" accept=".csv,text/csv" class="form-control" required>
                            <div class="form-text">Maksimal 2 MB dan <?= angka(CsvImportService::MAKS_BARIS) ?> baris. UTF-8 dengan atau tanpa BOM.</div>
                        </div>
                        <button class="btn btn-primary">Upload &amp; Pratinjau</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-5">
        <div class="card shadow-sm">
            <div class="card-header fw-semibold">Riwayat Import Terakhir</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>Waktu</th><th>Jenis</th><th class="text-center">Baru</th><th class="text-center">Update</th><th class="text-center">Gagal</th></tr></thead>
                    <tbody>
                    <?php if ($riwayat === []): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">Belum ada import.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($riwayat as $r): ?>
                        <tr>
                            <td class="small">
                                <a href="<?= e(url('/admin/import/hasil/' . (int) $r['id'])) ?>"><?= e(waktu_indo($r['created_at'])) ?></a>
                                <div class="text-muted text-truncate" style="max-width:12rem" title="<?= e($r['nama_file']) ?>"><?= e($r['nama_file']) ?></div>
                            </td>
                            <td class="small"><?= e(CsvImportService::LABEL[$r['jenis']] ?? $r['jenis']) ?></td>
                            <td class="text-center"><?= (int) $r['berhasil'] ?></td>
                            <td class="text-center"><?= (int) $r['diperbarui'] ?></td>
                            <td class="text-center"><?= (int) $r['gagal'] > 0 ? '<span class="text-danger">' . (int) $r['gagal'] . '</span>' : '0' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
