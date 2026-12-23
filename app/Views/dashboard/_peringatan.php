<?php
/**
 * Kartu "Siswa Perlu Perhatian" di Beranda Wali Kelas (satu kelas) dan Beranda Admin (semua kelas).
 *
 * @var array{dari:string, sampai:string, batas:array{alpa:int, cabut:int}, siswa:list<array>} $peringatan
 * @var bool $semuaKelas true = tampilkan kolom kelas, 10 siswa teratas + tombol untuk sisanya
 */

$teratas = 10;
$batas = $peringatan['batas'];
$syarat = array_filter([
    $batas['alpa'] > 0 ? 'alpa minimal ' . $batas['alpa'] . ' hari' : '',
    $batas['cabut'] > 0 ? 'cabut minimal ' . $batas['cabut'] . ' jam' : '',
]);
$siswa = $peringatan['siswa'];
$bagian = $semuaKelas && count($siswa) > $teratas ? [array_slice($siswa, 0, $teratas), array_slice($siswa, $teratas)] : [$siswa];
$jumlah = static fn (int $n, int $batas, string $satuan, string $warna): string => $n === 0
    ? '<span class="text-muted">&ndash;</span>'
    : ($batas > 0 && $n >= $batas
        ? '<span class="badge text-bg-' . $warna . '">' . $n . ' ' . $satuan . '</span>'
        : $n . ' ' . $satuan);
?>
<div class="card shadow-sm mb-3" data-peringatan>
    <div class="card-header d-flex justify-content-between align-items-center gap-2">
        <span class="fw-semibold">Siswa Perlu Perhatian</span>
        <?php if ($siswa !== []): ?><span class="badge text-bg-danger"><?= count($siswa) ?> siswa</span><?php endif; ?>
    </div>
    <div class="card-body py-2 small text-muted">
        <?= e(ucfirst(implode(' atau ', $syarat))) ?>, <?= e(tanggal_indo($peringatan['dari'])) ?> s.d. <?= e(tanggal_indo($peringatan['sampai'])) ?>.
    </div>
    <?php if ($siswa === []): ?>
        <div class="card-body pt-0 text-success">Tidak ada siswa yang melewati batas.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                <tr>
                    <th>Siswa</th>
                    <?php if ($semuaKelas): ?><th class="d-none d-md-table-cell">Kelas</th><?php endif; ?>
                    <th>Alpa</th><th>Cabut</th><th class="d-none d-md-table-cell">Terakhir</th>
                </tr>
                </thead>
                <?php foreach ($bagian as $i => $baris): ?>
                    <tbody<?= $i > 0 ? ' id="peringatan-sisa" class="border-top-0" hidden' : '' ?>>
                    <?php foreach ($baris as $s): ?>
                        <tr>
                            <td>
                                <a href="<?= e(url('/kelas/' . $s['kelas_id'] . '/siswa/' . $s['id'] . '/riwayat', ['dari' => $peringatan['dari'], 'sampai' => $peringatan['sampai']])) ?>"><?= e($s['nama']) ?></a>
                                <div class="small text-muted d-md-none">
                                    <?php if ($semuaKelas): ?><?= e($s['kelas']) ?> &middot; <?php endif; ?>terakhir <?= e(tanggal_indo($s['terakhir'])) ?>
                                </div>
                            </td>
                            <?php if ($semuaKelas): ?><td class="d-none d-md-table-cell"><?= e($s['kelas']) ?></td><?php endif; ?>
                            <td class="text-nowrap"><?= $jumlah($s['alpa'], $batas['alpa'], 'hari', 'danger') ?></td>
                            <td class="text-nowrap"><?= $jumlah($s['cabut'], $batas['cabut'], 'jam', 'warning') ?></td>
                            <td class="d-none d-md-table-cell text-nowrap"><?= e(tanggal_indo($s['terakhir'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                <?php endforeach; ?>
            </table>
        </div>
        <?php if (count($bagian) > 1): $teks = 'Tampilkan ' . count($bagian[1]) . ' siswa lainnya'; ?>
            <div class="card-body py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" aria-controls="peringatan-sisa" aria-expanded="false"
                        data-teks="<?= e($teks) ?>"
                        onclick="const t=document.getElementById('peringatan-sisa');t.hidden=!t.hidden;this.setAttribute('aria-expanded',String(!t.hidden));this.textContent=t.hidden?this.dataset.teks:'Sembunyikan'"><?= e($teks) ?></button>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
