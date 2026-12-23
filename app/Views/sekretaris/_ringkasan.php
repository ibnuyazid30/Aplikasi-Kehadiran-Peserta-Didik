<?php
/**
 * Kartu ringkasan kelas hari ini untuk Sekretaris: jumlah, nama + status hari ini, dan jam terisi.
 * Tanpa NIS/NISN, keterangan, data hari lain, atau peringkat siswa.
 *
 * @var array $r KehadiranService::ringkasanKelas()
 */

use App\Services\KehadiranService;

$warna = ['S' => 'info', 'I' => 'primary', 'A' => 'danger', 'D' => 'secondary'];
?>
<div class="card shadow-sm mb-3" data-ringkasan>
    <div class="card-body">
        <h2 class="h6 text-muted">Ringkasan Hari Ini</h2>
        <div class="d-flex flex-wrap column-gap-4 row-gap-2">
            <?php if ($r['harian_terisi']): ?>
                <div><div class="fs-4 fw-semibold"><?= (int) $r['hadir'] ?></div><div class="small text-muted">hadir</div></div>
                <div><div class="fs-4 fw-semibold"><?= (int) $r['tidak_hadir'] ?></div><div class="small text-muted">tidak hadir</div></div>
            <?php else: ?>
                <div class="align-self-center"><span class="badge text-bg-warning">Harian belum diisi</span></div>
            <?php endif; ?>
            <div>
                <?php if ($r['jam_selesai'] > 0): ?>
                    <div class="fs-4 fw-semibold"><?= (int) $r['jam_terisi'] ?> dari <?= (int) $r['jam_selesai'] ?></div>
                    <div class="small text-muted">jam yang sudah selesai terisi</div>
                <?php else: ?>
                    <div class="small text-muted">Belum ada jam pelajaran yang selesai.</div>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($r['siswa'] !== [] || $r['cabut'] !== []): ?>
            <ul class="list-unstyled mb-0 mt-3">
                <?php foreach ($r['siswa'] as $s): ?>
                    <li class="d-flex justify-content-between align-items-center gap-2 py-1">
                        <span><span class="text-muted"><?= (int) $s['no_absen'] ?>.</span> <?= e($s['nama']) ?></span>
                        <span class="badge text-bg-<?= $warna[$s['status']] ?? 'secondary' ?>"><?= e(KehadiranService::LABEL_STATUS[$s['status']] ?? $s['status']) ?></span>
                    </li>
                <?php endforeach; ?>
                <?php foreach ($r['cabut'] as $s): ?>
                    <li class="d-flex justify-content-between align-items-center gap-2 py-1">
                        <span><span class="text-muted"><?= (int) $s['no_absen'] ?>.</span> <?= e($s['nama']) ?></span>
                        <span class="badge text-bg-warning">Cabut jam ke-<?= e(implode(', ', $s['jam'])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
