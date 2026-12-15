<?php
/**
 * Form kehadiran bersama (harian / per jam) untuk semua peran.
 *
 * @var string      $judul
 * @var string      $subjudul
 * @var string      $jenis         'harian' | 'per_jam'
 * @var string      $tanggal
 * @var list<array> $siswa         siswa aktif kelas (id, nama, no_absen, nis, nisn)
 * @var array       $catatan       siswa_id => [status, keterangan]
 * @var string      $sumber        'sesi' | 'harian' | 'kosong' | 'salin'
 * @var ?array      $sesi
 * @var ?string     $readOnly      alasan form hanya-baca (null = bisa diisi)
 * @var string      $aksi          URL POST
 * @var string      $kembali       URL kembali
 * @var bool        $tampilNis     NIS ditampilkan (bukan untuk sekretaris)
 * @var ?array      $tanggalForm   ['path' => .., 'query' => [..]] untuk pemilih tanggal (opsional)
 * @var ?string     $maksTanggal   batas atas pemilih tanggal
 * @var ?int        $salinDari     jam ke- sumber data awal yang disalin (null = tidak menyalin)
 * @var ?string     $pesanSalin    alasan salin ditolak
 */

use App\Core\View;
use App\Services\KehadiranService;

$statusBoleh = $jenis === 'harian' ? KehadiranService::STATUS_HARIAN : KehadiranService::STATUS_PER_JAM;
$pilihan = array_merge(['H'], $statusBoleh);
$warna = ['H' => 'success', 'S' => 'info', 'I' => 'primary', 'A' => 'danger', 'D' => 'secondary', 'C' => 'warning'];
$bisaIsi = $readOnly === null;
$tanggalForm = $tanggalForm ?? null;
$salinDari = $salinDari ?? null;
$pesanSalin = $pesanSalin ?? null;
?>
<p class="small text-muted mb-1"><a href="<?= e($kembali) ?>">&larr; Kembali</a></p>
<h1 class="h4 mb-1"><?= e($judul) ?></h1>
<p class="text-muted small mb-2"><?= $subjudul ?></p>

<?php if ($tanggalForm !== null): ?>
    <form method="get" action="<?= e(url($tanggalForm['path'])) ?>" class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <?php foreach ($tanggalForm['query'] ?? [] as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
        <label for="tanggal" class="small text-muted">Tanggal</label>
        <input type="date" id="tanggal" name="tanggal" value="<?= e($tanggal) ?>" max="<?= e($maksTanggal ?? today()) ?>" class="form-control form-control-sm w-auto" onchange="this.form.submit()">
        <noscript><button class="btn btn-sm btn-outline-secondary">Tampilkan</button></noscript>
    </form>
<?php endif; ?>

<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <?= View::partial('kehadiran/_label_sesi', ['sesi' => $sesi]) ?>
    <?php if ($sesi !== null): ?>
        <span class="small text-muted">oleh <?= e($sesi['pengisi_nama']) ?> (<?= e(label_peran($sesi['peran_pengisi'])) ?>), <?= e(waktu_indo($sesi['updated_at'])) ?></span>
    <?php elseif ($sumber === 'harian'): ?>
        <span class="small text-muted">Data awal diambil dari input harian hari ini. Ubah bila siswa ternyata ada di kelas.</span>
    <?php endif; ?>
</div>

<?php if ($salinDari !== null): ?>
    <div class="alert alert-info py-2" data-info-salin>Data awal disalin dari <strong>Jam ke-<?= (int) $salinDari ?></strong>. Periksa, lalu Simpan.</div>
<?php endif; ?>
<?php if ($pesanSalin !== null): ?>
    <div class="alert alert-warning py-2"><?= e($pesanSalin) ?></div>
<?php endif; ?>

<?php if (!$bisaIsi): ?>
    <div class="alert alert-secondary py-2"><strong>Hanya baca.</strong> <?= e($readOnly) ?></div>
<?php endif; ?>

<?php if ($siswa === []): ?>
    <div class="alert alert-info">Belum ada siswa aktif di kelas ini.</div>
    <?php return; ?>
<?php endif; ?>

<form method="post" action="<?= e($aksi) ?>" data-form-kehadiran novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="tanggal" value="<?= e($tanggal) ?>">
    <fieldset<?= $bisaIsi ? '' : ' disabled' ?>>
    <div class="card shadow-sm mb-3">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="small">
                <strong data-jumlah-tidak-hadir><?= count(array_filter($catatan, static fn ($c) => in_array($c['status'], $statusBoleh, true))) ?></strong> tidak hadir
                dari <?= count($siswa) ?> siswa
            </span>
            <span class="small text-muted d-flex flex-wrap column-gap-2">
                <?php foreach ($pilihan as $p): ?><span class="text-nowrap"><strong><?= $p ?></strong>=<?= e(KehadiranService::LABEL_STATUS[$p]) ?></span><?php endforeach; ?>
            </span>
        </div>
        <ul class="list-group list-group-flush">
            <?php foreach ($siswa as $s):
                $id = (int) $s['id'];
                $st = $catatan[$id]['status'] ?? 'H';
                if (!in_array($st, $pilihan, true)) {
                    $st = 'H';
                }
                $ket = $catatan[$id]['keterangan'] ?? '';
                ?>
                <li class="list-group-item" data-baris-siswa>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <div class="me-auto" style="min-width:12rem">
                            <span class="text-muted me-1"><?= (int) $s['no_absen'] ?>.</span>
                            <span class="fw-semibold"><?= e($s['nama']) ?></span>
                            <?php if ($tampilNis): ?>
                                <span class="small text-muted ms-1"><?= e($s['nis'] ?? $s['nisn']) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="btn-group btn-group-sm" role="group" aria-label="Status <?= e($s['nama']) ?>">
                            <?php foreach ($pilihan as $p): $rid = 'st-' . $id . '-' . $p; ?>
                                <input type="radio" class="btn-check" name="status[<?= $id ?>]" id="<?= $rid ?>" value="<?= $p ?>" autocomplete="off"<?= checked($st === $p) ?>>
                                <label class="btn btn-outline-<?= $warna[$p] ?>" for="<?= $rid ?>" title="<?= e(KehadiranService::LABEL_STATUS[$p]) ?>"><?= $p ?></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="mt-2<?= $st === 'H' ? ' d-none' : '' ?>" data-keterangan>
                        <input type="text" name="keterangan[<?= $id ?>]" value="<?= e($ket) ?>" maxlength="255"
                               class="form-control form-control-sm" placeholder="Keterangan (opsional)" aria-label="Keterangan <?= e($s['nama']) ?>">
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php if ($bisaIsi): ?>
        <div class="d-flex flex-wrap gap-2 sticky-bottom bg-body py-2">
            <button class="btn btn-primary">Simpan</button>
            <button type="submit" name="semua_hadir" value="1" class="btn btn-outline-success" data-semua-hadir
                    data-confirm="Tandai semua siswa HADIR dan simpan? Status tidak hadir yang sudah dipilih akan dihapus.">Semua Hadir</button>
            <a href="<?= e($kembali) ?>" class="btn btn-outline-secondary">Batal</a>
        </div>
    <?php endif; ?>
    </fieldset>
</form>
