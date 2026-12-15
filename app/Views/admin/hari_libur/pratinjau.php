<?php
/**
 * Pratinjau hari libur dari kalender libur nasional atau CSV: Admin mencentang tanggal yang disimpan.
 *
 * @var string $sumber  nasional | csv
 * @var string $label
 * @var ?int   $tahun
 * @var list<array{tanggal:string, keterangan:string, jenis:string, status:string, pilih:bool, catatan:list<string>, sesi:int}> $baris
 */

$jumlah = ['baru' => 0, 'ada' => 0, 'arsip' => 0, 'error' => 0];
foreach ($baris as $b) {
    $jumlah[$b['status']]++;
}
?>
<h1 class="h4 mb-1">Pratinjau Hari Libur</h1>
<p class="text-muted mb-3"><?= e($label) ?> &middot; <?= $jumlah['baru'] ?> bisa disimpan, <?= $jumlah['ada'] ?> sudah terdaftar,
    <?= $jumlah['arsip'] ?> di semester arsip<?= $jumlah['error'] > 0 ? ', ' . $jumlah['error'] . ' error' : '' ?>.</p>

<div class="alert alert-info small">
    Centang tanggal yang benar-benar diliburkan sekolah, ubah keterangan bila perlu, lalu klik <strong>Simpan yang Dicentang</strong>.
    Libur nasional (bukan hari Minggu, tanpa data kehadiran) tercentang otomatis; perayaan, hari Minggu, dan tanggal yang sudah punya data kehadiran tidak.
    Tanggal yang sudah terdaftar tidak ditimpa.<?= $sumber === 'nasional' ? ' Periksa juga keputusan cuti bersama terbaru dari pemerintah.' : '' ?>
</div>

<form method="post" action="<?= e(url('/admin/hari-libur/pratinjau')) ?>">
    <?= csrf_field() ?>
    <div class="card shadow-sm mb-3">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light">
                <tr>
                    <th style="width:2.5rem" class="text-center">
                        <input type="checkbox" class="form-check-input" id="pilih-semua" aria-label="Pilih semua"
                               onclick="document.querySelectorAll('.pilih-libur').forEach(c => c.checked = this.checked)">
                    </th>
                    <th>Tanggal</th>
                    <th>Keterangan</th>
                    <th>Status</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($baris as $i => $b):
                    $bisa = $b['status'] === 'baru';
                    $kelas = match ($b['status']) {
                        'error' => 'table-danger',
                        'ada', 'arsip' => 'text-muted',
                        default => $b['catatan'] !== [] ? 'table-warning' : '',
                    };
                    $tglValid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $b['tanggal']) === 1;
                    ?>
                    <tr class="<?= $kelas ?>">
                        <td class="text-center">
                            <?php if ($bisa): ?>
                                <input type="checkbox" class="form-check-input pilih-libur" name="pilih[]" value="<?= e($b['tanggal']) ?>"
                                       id="pilih-<?= $i ?>"<?= $b['pilih'] ? ' checked' : '' ?>>
                            <?php endif; ?>
                        </td>
                        <td class="text-nowrap">
                            <label for="pilih-<?= $i ?>" class="mb-0"><?= e($tglValid ? tanggal_indo($b['tanggal'], true) : $b['tanggal']) ?></label>
                        </td>
                        <td style="min-width:16rem">
                            <?php if ($bisa): ?>
                                <input type="text" name="keterangan[<?= e($b['tanggal']) ?>]" value="<?= e($b['keterangan']) ?>"
                                       maxlength="150" class="form-control form-control-sm" aria-label="Keterangan <?= e($b['tanggal']) ?>">
                            <?php else: ?>
                                <?= e($b['keterangan']) ?>
                            <?php endif; ?>
                        </td>
                        <td class="small">
                            <?php if ($b['status'] === 'baru'): ?>
                                <span class="badge <?= $b['jenis'] === 'perayaan' ? 'text-bg-light border' : 'text-bg-primary' ?>">
                                    <?= $b['jenis'] === 'nasional' ? 'Libur nasional' : ($b['jenis'] === 'perayaan' ? 'Perayaan' : 'CSV') ?>
                                </span>
                            <?php elseif ($b['status'] === 'ada'): ?>
                                <span class="badge text-bg-secondary">Sudah terdaftar</span>
                            <?php elseif ($b['status'] === 'arsip'): ?>
                                <span class="badge text-bg-secondary">Arsip</span>
                            <?php else: ?>
                                <span class="badge text-bg-danger">Error</span>
                            <?php endif; ?>
                            <?php foreach ($b['catatan'] as $c): ?>
                                <div><?= e($c) ?></div>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($jumlah['baru'] > 0): ?>
            <button class="btn btn-primary">Simpan yang Dicentang</button>
        <?php endif; ?>
        <button class="btn btn-outline-secondary" formaction="<?= e(url('/admin/hari-libur/pratinjau/batal')) ?>">Batal</button>
    </div>
</form>
