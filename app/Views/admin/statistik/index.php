<?php
/**
 * Statistik (Admin): Keaktifan Pengisian & Rekap Absensi.
 *
 * @var array  $f
 * @var array  $query
 * @var string $tab
 * @var array  $keaktifan
 * @var array  $absensi
 * @var list<array> $belum
 * @var \App\Core\Paginator $paginator
 * @var string $jenisBelum
 * @var int    $guruBelum
 * @var list<array> $guruList
 */

use App\Controllers\Admin\StatistikController;
use App\Core\View;
use App\Models\Semester;
use App\Services\PdfService;
use App\Services\StatistikService;

$k = $keaktifan;
$a = $absensi;
$t = $k['total'];
$csv = static fn (string $tabel, array $extra = []) => url('/admin/statistik/csv', $query + ['tabel' => $tabel] + $extra);
$warnaLabel = ['Rajin' => 'success', 'Cukup' => 'warning', 'Kurang' => 'danger', '-' => 'secondary'];
$hi = $a['hari_ini'];
?>
<div id="statistik" data-url-data="<?= e(url('/admin/statistik/data')) ?>" data-query="<?= e(json_encode($query)) ?>">
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h1 class="h4 mb-0">Statistik</h1>
    <form method="post" action="<?= e(url('/admin/statistik/pdf')) ?>" target="_blank" class="d-flex flex-wrap align-items-center gap-2" data-form-pdf-statistik>
        <?= csrf_field() ?>
        <?php foreach (array_filter($query, static fn ($v) => $v !== null) as $kq => $v): ?><input type="hidden" name="<?= e($kq) ?>" value="<?= e((string) $v) ?>"><?php endforeach; ?>
        <label for="kertas-stat" class="small text-muted">Kertas</label>
        <select id="kertas-stat" name="kertas" class="form-select form-select-sm w-auto">
            <?php foreach (PdfService::KERTAS as $kk => $l): ?><option value="<?= e($kk) ?>"><?= e($l) ?></option><?php endforeach; ?>
        </select>
        <button class="btn btn-sm btn-danger">Cetak Laporan PDF</button>
    </form>
</div>

<form method="get" action="<?= e(url('/admin/statistik')) ?>" class="card card-body shadow-sm mb-3">
    <input type="hidden" name="tab" value="<?= e($tab) ?>" data-tab-aktif>
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-3">
            <label for="s-semester" class="form-label small mb-1">Semester</label>
            <select id="s-semester" name="semester" class="form-select form-select-sm" onchange="this.form.dari.value='';this.form.sampai.value='';this.form.kelas.value='';this.form.tingkat.value='';this.form.submit()">
                <?php foreach ($f['semesterList'] as $s): ?>
                    <option value="<?= (int) $s['id'] ?>"<?= selected($s['id'], $f['semester']['id']) ?>><?= e(Semester::label($s)) ?> (<?= e(ucfirst($s['status'])) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label for="s-dari" class="form-label small mb-1">Dari</label>
            <input type="date" id="s-dari" name="dari" value="<?= e($f['dari']) ?>" min="<?= e($f['semester']['tgl_mulai']) ?>" max="<?= e($f['semester']['tgl_selesai']) ?>" class="form-control form-control-sm">
        </div>
        <div class="col-6 col-md-2">
            <label for="s-sampai" class="form-label small mb-1">Sampai</label>
            <input type="date" id="s-sampai" name="sampai" value="<?= e($f['sampai']) ?>" min="<?= e($f['semester']['tgl_mulai']) ?>" max="<?= e($f['semester']['tgl_selesai']) ?>" class="form-control form-control-sm">
        </div>
        <div class="col-6 col-md-1">
            <label for="s-tingkat" class="form-label small mb-1">Tingkat</label>
            <select id="s-tingkat" name="tingkat" class="form-select form-select-sm">
                <option value="">Semua</option>
                <?php foreach ($f['tingkatList'] as $tk): ?><option value="<?= $tk ?>"<?= selected($f['tingkat'], $tk) ?>><?= e(romawi($tk)) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label for="s-kelas" class="form-label small mb-1">Kelas</label>
            <select id="s-kelas" name="kelas" class="form-select form-select-sm">
                <option value="">Semua</option>
                <?php foreach ($f['kelasList'] as $kl): ?><option value="<?= (int) $kl['id'] ?>"<?= selected($f['kelas']['id'] ?? '', $kl['id']) ?>><?= e($kl['nama']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-md-2"><button class="btn btn-sm btn-primary w-100">Tampilkan</button></div>
    </div>
    <div class="form-text">Bila kelas dipilih, filter tingkat diabaikan. Data dihitung sampai hari ini dan disimpan sementara (cache) maksimal 10 menit.</div>
</form>

<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link<?= $tab === 'keaktifan' ? ' active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-keaktifan" data-tab="keaktifan" type="button" role="tab">Keaktifan Pengisian</button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link<?= $tab === 'absensi' ? ' active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-absensi" data-tab="absensi" type="button" role="tab">Rekap Absensi</button>
    </li>
</ul>

<div class="tab-content">
<!-- ============================ TAB 1 ============================ -->
<div class="tab-pane fade<?= $tab === 'keaktifan' ? ' show active' : '' ?>" id="tab-keaktifan" role="tabpanel">
    <div class="row g-2 mb-3">
        <?= View::partial('admin/statistik/_kartu', ['label' => 'Pengisian per jam', 'nilai' => persen($t['persen_jam']), 'ket' => $t['jam_terisi'] . ' / ' . $t['jam_seharusnya'] . ' sesi']) ?>
        <?= View::partial('admin/statistik/_kartu', ['label' => 'Pengisian harian', 'nilai' => persen($t['persen_harian']), 'ket' => $t['harian_terisi'] . ' / ' . $t['harian_seharusnya'] . ' sesi']) ?>
        <?= View::partial('admin/statistik/_kartu', ['label' => 'Sesi belum diisi', 'nilai' => angka($t['belum']), 'ket' => $t['belum_jam'] . ' per jam, ' . $t['belum_harian'] . ' harian']) ?>
        <?= View::partial('admin/statistik/_kartu', ['label' => 'Tepat waktu', 'nilai' => persen($t['persen_tepat']), 'ket' => 'diisi pada hari yang sama']) ?>
        <?= View::partial('admin/statistik/_kartu', ['label' => 'Akun guru & sekretaris', 'nilai' => $k['akun']['belum_login'] . ' belum login', 'ket' => $k['akun']['belum_ganti'] . ' belum ganti password (dari ' . $k['akun']['total'] . ')']) ?>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>Peringkat Kelas</span>
            <a class="btn btn-sm btn-outline-secondary" href="<?= e($csv('peringkat_kelas')) ?>">CSV</a>
        </div>
        <div class="card-body"><div class="grafik-wadah" style="height: <?= max(160, 34 * count($k['kelas']) + 60) ?>px"><canvas id="grafik-peringkat" aria-label="Grafik peringkat keaktifan kelas"></canvas></div></div>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 small" data-urut>
                <thead class="table-light">
                <tr>
                    <th data-tipe="angka">Peringkat</th><th>Kelas</th><th>Wali Kelas</th>
                    <th data-tipe="angka" class="text-end">% Jam</th><th data-tipe="angka" class="text-end">% Harian</th>
                    <th data-tipe="angka" class="text-end">% Tepat Waktu</th>
                    <th data-tipe="angka" class="text-end">Guru Mapel</th><th data-tipe="angka" class="text-end">Sekretaris</th><th data-tipe="angka" class="text-end">Wali/Admin</th>
                    <th data-tipe="angka" class="text-end">Belum Diisi</th><th data-tipe="angka">Label</th>
                </tr>
                </thead>
                <tbody>
                <?php if ($k['kelas'] === []): ?><tr><td colspan="11" class="text-muted">Tidak ada kelas.</td></tr><?php endif; ?>
                <?php foreach ($k['kelas'] as $r): ?>
                    <tr>
                        <td data-nilai="<?= $r['peringkat'] ?>"><?= $r['peringkat'] ?></td>
                        <td class="fw-semibold"><?= e($r['nama']) ?></td>
                        <td><?= e($r['wali']) ?></td>
                        <td class="text-end" data-nilai="<?= $r['persen_jam'] ?? -1 ?>"><?= e(persen($r['persen_jam'])) ?></td>
                        <td class="text-end" data-nilai="<?= $r['persen_harian'] ?? -1 ?>"><?= e(persen($r['persen_harian'])) ?></td>
                        <td class="text-end" data-nilai="<?= $r['persen_tepat'] ?? -1 ?>"><?= e(persen($r['persen_tepat'])) ?></td>
                        <td class="text-end" data-nilai="<?= $r['komposisi']['guru'] ?? -1 ?>"><?= e(persen($r['komposisi']['guru'])) ?></td>
                        <td class="text-end" data-nilai="<?= $r['komposisi']['sekretaris'] ?? -1 ?>"><?= e(persen($r['komposisi']['sekretaris'])) ?></td>
                        <td class="text-end" data-nilai="<?= $r['komposisi']['wali'] ?? -1 ?>"><?= e(persen($r['komposisi']['wali'])) ?></td>
                        <td class="text-end" data-nilai="<?= $r['belum'] ?>"><?= angka($r['belum']) ?></td>
                        <td data-nilai="<?= $r['persen'] ?? -1 ?>"><span class="badge text-bg-<?= $warnaLabel[$r['label']] ?>"><?= e($r['label']) ?></span> <span class="text-muted"><?= e(persen($r['persen'])) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer small text-muted">
            Label dari tingkat pengisian gabungan (jam + harian): Rajin &ge; <?= (int) $k['ambang']['rajin'] ?>%, Cukup <?= (int) $k['ambang']['cukup'] ?>&ndash;<?= (int) $k['ambang']['rajin'] - 1 ?>%, Kurang &lt; <?= (int) $k['ambang']['cukup'] ?>%.
            Komposisi pengisi dari semua sesi terisi. Klik judul kolom untuk mengurutkan.
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-6">
            <div class="card shadow-sm h-100">
                <div class="card-header d-flex justify-content-between align-items-center"><span>Keaktifan Guru Mapel</span><a class="btn btn-sm btn-outline-secondary" href="<?= e($csv('guru')) ?>">CSV</a></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 small" data-urut>
                        <thead class="table-light"><tr><th>Guru</th><th data-tipe="angka" class="text-end">Jam Seharusnya</th><th data-tipe="angka" class="text-end">Diisi Sendiri</th><th data-tipe="angka" class="text-end">Sekretaris</th><th data-tipe="angka" class="text-end">Wali/Admin</th><th data-tipe="angka" class="text-end">Belum</th></tr></thead>
                        <tbody>
                        <?php if ($k['guru'] === []): ?><tr><td colspan="6" class="text-muted">Tidak ada jadwal.</td></tr><?php endif; ?>
                        <?php foreach ($k['guru'] as $g): ?>
                            <tr>
                                <td><?= e($g['nama']) ?></td>
                                <td class="text-end" data-nilai="<?= $g['seharusnya'] ?>"><?= angka($g['seharusnya']) ?></td>
                                <td class="text-end" data-nilai="<?= $g['sendiri'] ?? -1 ?>"><?= e(persen($g['sendiri'])) ?></td>
                                <td class="text-end" data-nilai="<?= $g['sekretaris'] ?? -1 ?>"><?= e(persen($g['sekretaris'])) ?></td>
                                <td class="text-end" data-nilai="<?= $g['wali'] ?? -1 ?>"><?= e(persen($g['wali'])) ?></td>
                                <td class="text-end" data-nilai="<?= $g['belum'] ?? -1 ?>"><?= e(persen($g['belum'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-12 col-xl-6">
            <div class="card shadow-sm h-100">
                <div class="card-header d-flex justify-content-between align-items-center"><span>Tren Pengisian per Minggu</span><a class="btn btn-sm btn-outline-secondary" href="<?= e($csv('tren_pengisian')) ?>">CSV</a></div>
                <div class="card-body"><div class="grafik-wadah" style="height:280px"><canvas id="grafik-tren-pengisian" aria-label="Grafik tren pengisian"></canvas></div></div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm mb-3" id="belum-diisi">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>Daftar Sesi Belum Diisi (<?= angka($paginator->total) ?>)</span>
            <form method="get" action="<?= e(url('/admin/statistik')) ?>#belum-diisi" class="d-flex flex-wrap gap-2">
                <?php foreach (array_filter($query, static fn ($v) => $v !== null) as $kq => $v): ?><input type="hidden" name="<?= e($kq) ?>" value="<?= e((string) $v) ?>"><?php endforeach; ?>
                <input type="hidden" name="tab" value="keaktifan">
                <select name="jenis_belum" class="form-select form-select-sm w-auto" aria-label="Jenis sesi">
                    <option value="">Semua sesi</option>
                    <option value="per_jam"<?= selected($jenisBelum, 'per_jam') ?>>Per jam</option>
                    <option value="harian"<?= selected($jenisBelum, 'harian') ?>>Harian</option>
                </select>
                <select name="guru" class="form-select form-select-sm w-auto" aria-label="Guru">
                    <option value="">Semua guru</option>
                    <?php foreach ($guruList as $g): ?><option value="<?= (int) $g['id'] ?>"<?= selected($guruBelum, $g['id']) ?>><?= e($g['nama']) ?></option><?php endforeach; ?>
                </select>
                <button class="btn btn-sm btn-outline-primary">Saring</button>
                <a class="btn btn-sm btn-outline-secondary" href="<?= e($csv('belum_diisi', ['jenis_belum' => $jenisBelum, 'guru' => $guruBelum ?: null])) ?>">CSV</a>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 small">
                <thead class="table-light"><tr><th>Tanggal</th><th>Kelas</th><th>Jam Ke</th><th>Mapel</th><th>Guru</th></tr></thead>
                <tbody>
                <?php if ($belum === []): ?><tr><td colspan="5" class="text-muted">Semua sesi sudah diisi.</td></tr><?php endif; ?>
                <?php foreach ($belum as $b): ?>
                    <tr>
                        <td class="text-nowrap"><?= e(tanggal_indo($b['tanggal'], true)) ?></td>
                        <td><?= e($b['kelas_nama']) ?></td>
                        <td><?= $b['jenis'] === 'harian' ? 'Harian' : (int) $b['jam_ke'] ?></td>
                        <td><?= e($b['mapel'] ?? '–') ?></td>
                        <td><?= e($b['guru'] ?? '–') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer">
            <?= View::partial('partials/pagination', ['paginator' => $paginator, 'path' => '/admin/statistik',
                'query' => $query + ['tab' => 'keaktifan', 'jenis_belum' => $jenisBelum, 'guru' => $guruBelum ?: null]]) ?>
        </div>
    </div>
</div>

<!-- ============================ TAB 2 ============================ -->
<div class="tab-pane fade<?= $tab === 'absensi' ? ' show active' : '' ?>" id="tab-absensi" role="tabpanel">
    <div class="row g-2 mb-3">
        <?= View::partial('admin/statistik/_kartu', ['label' => 'Kehadiran sekolah (periode)', 'nilai' => persen($a['total']['persen']), 'ket' => angka($a['total']['tidak']) . ' siswa-hari tidak hadir']) ?>
        <?php foreach (['S' => 'Sakit', 'I' => 'Izin', 'A' => 'Alpa', 'D' => 'Dispensasi'] as $st => $label): ?>
            <?= View::partial('admin/statistik/_kartu', ['label' => $label . ' hari ini', 'nilai' => $hi === null ? '–' : (string) $hi[$st], 'ket' => 'siswa']) ?>
        <?php endforeach; ?>
        <?= View::partial('admin/statistik/_kartu', ['label' => 'Cabut hari ini', 'nilai' => $hi === null ? '–' : (string) $hi['C'], 'ket' => 'jam pelajaran']) ?>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header d-flex justify-content-between align-items-center"><span>Perbandingan per Kelas</span><a class="btn btn-sm btn-outline-secondary" href="<?= e($csv('kehadiran_kelas')) ?>">CSV</a></div>
        <div class="card-body"><div class="grafik-wadah" style="height:280px"><canvas id="grafik-kehadiran" aria-label="Grafik kehadiran per kelas"></canvas></div></div>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 small" data-urut>
                <thead class="table-light"><tr><th>Kelas</th><th data-tipe="angka" class="text-end">% Kehadiran</th><th data-tipe="angka" class="text-end">Hari S</th><th data-tipe="angka" class="text-end">Hari I</th><th data-tipe="angka" class="text-end">Hari A</th><th data-tipe="angka" class="text-end">Hari D</th><th data-tipe="angka" class="text-end">Jam C</th><th>Catatan</th></tr></thead>
                <tbody>
                <?php foreach ($a['kelas'] as $r): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($r['nama']) ?></td>
                        <td class="text-end" data-nilai="<?= $r['persen'] ?? -1 ?>"><?= e(persen($r['persen'])) ?></td>
                        <?php foreach (['S', 'I', 'A', 'D', 'C'] as $st): ?><td class="text-end" data-nilai="<?= $r[$st] ?>"><?= angka($r[$st]) ?></td><?php endforeach; ?>
                        <td class="small"><?= $r['catatan'] ? '<span class="text-warning-emphasis">Pengisian ' . e(persen($r['pengisian'])) . ' (&lt; 70%), data mungkin belum lengkap</span>' : '' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer small text-muted">% kehadiran memakai aturan hitung harian dan hanya hari yang sudah terisi. Status C dihitung dalam jam, terpisah dari persentase.</div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-8">
            <div class="card shadow-sm h-100">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span>Tren Kehadiran</span>
                    <div class="d-flex gap-2">
                        <select class="form-select form-select-sm w-auto" data-periode-tren aria-label="Periode tren">
                            <?php foreach (StatistikService::TREN_PERIODE as $kk => $l): ?><option value="<?= e($kk) ?>"<?= selected('minggu', $kk) ?>><?= e($l) ?></option><?php endforeach; ?>
                        </select>
                        <a class="btn btn-sm btn-outline-secondary" href="<?= e($csv('tren_kehadiran', ['periode' => 'minggu'])) ?>" data-csv-tren>CSV</a>
                    </div>
                </div>
                <div class="card-body"><div class="grafik-wadah" style="height:280px"><canvas id="grafik-tren-kehadiran" aria-label="Grafik tren kehadiran"></canvas></div></div>
            </div>
        </div>
        <div class="col-12 col-xl-4">
            <div class="card shadow-sm h-100">
                <div class="card-header">Komposisi Status</div>
                <div class="card-body"><div class="grafik-wadah" style="height:280px"><canvas id="grafik-komposisi" aria-label="Grafik komposisi status"></canvas></div></div>
                <div class="card-footer small text-muted">S/I/A/D dalam hari, C dalam jam pelajaran.</div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-6">
            <div class="card shadow-sm h-100">
                <div class="card-header d-flex justify-content-between align-items-center"><span>Pola Hari</span><a class="btn btn-sm btn-outline-secondary" href="<?= e($csv('pola_hari')) ?>">CSV</a></div>
                <div class="card-body"><div class="grafik-wadah" style="height:240px"><canvas id="grafik-pola-hari" aria-label="Grafik pola hari"></canvas></div></div>
                <div class="card-footer small text-muted">Rata-rata persentase siswa tidak hadir per hari.</div>
            </div>
        </div>
        <div class="col-12 col-xl-6">
            <div class="card shadow-sm h-100">
                <div class="card-header d-flex justify-content-between align-items-center"><span>Pola Jam (C &amp; A)</span><a class="btn btn-sm btn-outline-secondary" href="<?= e($csv('pola_jam')) ?>">CSV</a></div>
                <div class="card-body"><div class="grafik-wadah" style="height:240px"><canvas id="grafik-pola-jam" aria-label="Grafik pola jam"></canvas></div></div>
                <div class="card-footer small text-muted">Jumlah status Cabut dan Alpa per jam ke-1 s.d. ke-10.</div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <?php foreach (['alpa' => ['Alpa Terbanyak', 'hari'], 'cabut' => ['Cabut Terbanyak', 'jam']] as $kk => [$judul, $satuan]): ?>
            <div class="col-12 col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header d-flex justify-content-between align-items-center"><span>Siswa Perlu Perhatian: <?= e($judul) ?></span><a class="btn btn-sm btn-outline-secondary" href="<?= e($csv($kk)) ?>">CSV</a></div>
                    <ol class="list-group list-group-flush list-group-numbered">
                        <?php if ($a[$kk] === []): ?><li class="list-group-item small text-muted">Tidak ada data.</li><?php endif; ?>
                        <?php foreach ($a[$kk] as $s): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-start small">
                                <div class="ms-2 me-auto"><a href="<?= e(url('/admin/statistik/siswa/' . (int) $s['id'], $query)) ?>"><?= e($s['nama']) ?></a> <span class="text-muted"><?= e($s['kelas']) ?></span></div>
                                <span class="badge text-bg-<?= $kk === 'alpa' ? 'danger' : 'warning' ?>"><?= (int) $s['jumlah'] ?> <?= $satuan ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header d-flex justify-content-between align-items-center"><span>Perbandingan per Tingkat</span><a class="btn btn-sm btn-outline-secondary" href="<?= e($csv('tingkat')) ?>">CSV</a></div>
        <div class="row g-0">
            <div class="col-12 col-lg-5 p-3"><div class="grafik-wadah" style="height:200px"><canvas id="grafik-tingkat" aria-label="Grafik kehadiran per tingkat"></canvas></div></div>
            <div class="col-12 col-lg-7">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 small">
                        <thead class="table-light"><tr><th>Tingkat</th><th class="text-end">% Kehadiran</th><th class="text-end">Hari S</th><th class="text-end">Hari I</th><th class="text-end">Hari A</th><th class="text-end">Hari D</th><th class="text-end">Jam C</th></tr></thead>
                        <tbody>
                        <?php foreach ($a['tingkat'] as $r): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($r['label']) ?></td>
                                <td class="text-end"><?= e(persen($r['persen'])) ?></td>
                                <?php foreach (['S', 'I', 'A', 'D', 'C'] as $st): ?><td class="text-end"><?= angka($r[$st]) ?></td><?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
</div>
</div>
