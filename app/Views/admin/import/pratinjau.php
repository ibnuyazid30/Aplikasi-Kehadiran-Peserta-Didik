<?php
/**
 * @var string $token
 * @var array $info
 * @var ?array $semester
 * @var list<string> $kolom
 * @var list<string> $header
 * @var string $pemisah
 * @var list<array> $hasil
 * @var array{baru:int, update:int, error:int} $jumlah
 */

use App\Models\Semester;
use App\Services\CsvImportService;

$valid = $jumlah['baru'] + $jumlah['update'];
$tambahan = array_values(array_diff(array_filter($header), $kolom));
$tampilKolom = array_merge($kolom, array_values(array_filter($tambahan, static fn ($k) => str_starts_with($k, 'kode_mapel'))));
$badge = ['baru' => 'text-bg-success', 'update' => 'text-bg-info', 'error' => 'text-bg-danger'];
$labelStatus = ['baru' => 'Baru', 'update' => 'Update', 'error' => 'Error'];
?>
<p class="small text-muted mb-1"><a href="<?= e(url('/admin/import', ['jenis' => $info['jenis']])) ?>">&larr; Import CSV</a></p>
<h1 class="h4 mb-1">Pratinjau Import <?= e(CsvImportService::LABEL[$info['jenis']]) ?></h1>
<p class="small text-muted mb-3">
    File <strong><?= e($info['nama_file']) ?></strong> &middot; pemisah <code><?= $pemisah === ';' ? 'titik koma (;)' : 'koma (,)' ?></code>
    <?php if ($semester !== null): ?>&middot; semester tujuan <strong><?= e(Semester::label($semester)) ?></strong><?php endif; ?>
    <?php if ($tambahan !== []): ?>&middot; kolom tambahan: <?= e(implode(', ', $tambahan)) ?><?php endif; ?>
</p>

<div class="row g-2 mb-3">
    <?php foreach (['baru' => 'Baru', 'update' => 'Update', 'error' => 'Error'] as $k => $label): ?>
        <div class="col-4 col-md-2">
            <div class="card shadow-sm text-center">
                <div class="card-body py-2">
                    <div class="fs-4 fw-semibold<?= $k === 'error' && $jumlah[$k] > 0 ? ' text-danger' : '' ?>"><?= (int) $jumlah[$k] ?></div>
                    <div class="small text-muted"><?= $label ?></div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="d-flex flex-wrap gap-2 mb-3">
    <form method="post" action="<?= e(url('/admin/import/pratinjau/' . $token . '/proses')) ?>"
          data-confirm="Simpan <?= $valid ?> baris valid?<?= $jumlah['error'] > 0 ? ' ' . $jumlah['error'] . ' baris error tidak akan disimpan.' : '' ?>">
        <?= csrf_field() ?>
        <button class="btn btn-primary"<?= $valid === 0 ? ' disabled' : '' ?>>Proses (<?= $valid ?> baris valid)</button>
    </form>
    <form method="post" action="<?= e(url('/admin/import/pratinjau/' . $token . '/batal')) ?>">
        <?= csrf_field() ?>
        <button class="btn btn-outline-secondary">Batal</button>
    </form>
</div>
<?php if ($jumlah['error'] > 0): ?>
    <div class="alert alert-warning small">Baris berstatus <strong>Error</strong> tidak akan disimpan. Setelah diproses, baris gagal beserta alasannya bisa diunduh sebagai CSV.</div>
<?php endif; ?>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
            <tr>
                <th>Baris</th>
                <?php foreach ($tampilKolom as $k): ?><th class="text-nowrap"><?= e($k) ?></th><?php endforeach; ?>
                <th>Status</th>
                <th style="min-width:16rem">Keterangan</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($hasil as $h): ?>
                <tr class="<?= $h['status'] === 'error' ? 'table-danger' : '' ?>">
                    <td class="text-muted"><?= (int) $h['no'] ?></td>
                    <?php foreach ($tampilKolom as $k): ?><td class="small"><?= e($h['data'][$k] ?? '') ?></td><?php endforeach; ?>
                    <td><span class="badge <?= $badge[$h['status']] ?>"><?= $labelStatus[$h['status']] ?></span></td>
                    <td class="small">
                        <?php foreach ($h['pesan'] as $p): ?><div class="text-danger"><?= e($p) ?></div><?php endforeach; ?>
                        <?php foreach ($h['peringatan'] as $p): ?><div class="text-warning-emphasis"><?= e($p) ?></div><?php endforeach; ?>
                        <?php if ($h['status'] === 'update' && $h['peringatan'] === []): ?>
                            <span class="text-muted">Data lama akan diperbarui.</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
