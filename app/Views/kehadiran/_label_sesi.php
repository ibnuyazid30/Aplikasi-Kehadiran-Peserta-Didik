<?php
/**
 * Badge status pengisian sesi.
 *
 * @var ?array $sesi
 */

use App\Services\KehadiranService;

if ($sesi === null) {
    echo '<span class="badge text-bg-light border">Belum diisi</span>';
    return;
}
$warna = [
    'sekretaris' => 'text-bg-warning',
    'guru_mapel' => 'text-bg-success',
    'wali_kelas' => 'text-bg-primary',
    'admin'      => 'text-bg-dark',
][$sesi['peran_pengisi']] ?? 'text-bg-secondary';
?>
<span class="badge <?= $warna ?>"><?= e(ucfirst(KehadiranService::labelSesi($sesi))) ?></span>
<?php if ($sesi['peran_pengisi'] === 'sekretaris' && $sesi['diverifikasi_oleh'] !== null): ?>
    <span class="badge text-bg-light border" title="Diverifikasi <?= e($sesi['verifikator_nama'] ?? '') ?>">&#10003; Diverifikasi</span>
<?php endif; ?>
