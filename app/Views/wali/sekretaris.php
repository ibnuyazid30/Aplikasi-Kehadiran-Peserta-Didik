<?php
/**
 * Kelola Sekretaris Kelas.
 *
 * @var array  $kelas
 * @var ?array $semester
 * @var list<array> $sekretaris
 * @var list<array> $kandidat
 * @var int    $maks
 * @var bool   $adaDefault
 */

use App\Core\View;
use App\Models\Semester;

$aktif = ($semester['status'] ?? '') === 'aktif';
$id = (int) $kelas['id'];
$penuh = count($sekretaris) >= $maks;
?>
<h1 class="h4 mb-0">Kelas <?= e($kelas['nama']) ?></h1>
<div class="small text-muted mb-2">Wali Kelas: <?= e($kelas['wali_nama'] ?? '-') ?><?php if ($semester !== null): ?> &middot; <?= e(Semester::label($semester)) ?><?php endif; ?></div>

<?= View::partial('wali/_nav', ['kelas' => $kelas, 'aktif' => 'sekretaris']) ?>

<?php if (!$aktif): ?>
    <div class="alert alert-secondary small">Sekretaris hanya bisa dikelola untuk kelas di semester aktif.</div>
<?php elseif (!$adaDefault): ?>
    <div class="alert alert-warning small">Password Default Sekretaris belum diatur Admin. Akun sekretaris belum bisa dibuat atau di-reset.</div>
<?php endif; ?>

<div class="card shadow-sm mb-3">
    <div class="card-header">Sekretaris Kelas (<?= count($sekretaris) ?>/<?= $maks ?>)</div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
            <tr><th>Nama</th><th>Username</th><th>Akun</th><th>Login terakhir</th><th class="text-end">Aksi</th></tr>
            </thead>
            <tbody>
            <?php if ($sekretaris === []): ?>
                <tr><td colspan="5" class="text-muted">Belum ada sekretaris.</td></tr>
            <?php endif; ?>
            <?php foreach ($sekretaris as $s): ?>
                <tr>
                    <td><?= e($s['nama']) ?><?php if ($s['no_absen'] !== null): ?> <span class="small text-muted">(No. <?= (int) $s['no_absen'] ?>)</span><?php endif; ?></td>
                    <td>
                        <code><?= e($s['username']) ?></code>
                        <?php if (trim((string) $s['nis']) === ''): ?><div class="small text-warning-emphasis">NISN (NIS belum diisi)</div><?php endif; ?>
                    </td>
                    <td>
                        <?= (int) $s['aktif'] === 1 ? '<span class="badge text-bg-success">Aktif</span>' : '<span class="badge text-bg-secondary">Nonaktif</span>' ?>
                        <?php if ((int) $s['wajib_ganti_password'] === 1): ?><span class="badge text-bg-warning">Belum ganti password</span><?php endif; ?>
                    </td>
                    <td class="small"><?= e(waktu_indo($s['last_login_at'])) ?></td>
                    <td class="text-end text-nowrap">
                        <?php if ($aktif): ?>
                            <?php if ($adaDefault): ?>
                                <form method="post" action="<?= e(url('/kelas/' . $id . '/sekretaris/' . (int) $s['siswa_id'] . '/reset')) ?>" class="d-inline">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-sm btn-outline-warning" data-confirm="Reset password <?= e($s['nama']) ?> ke Password Default Sekretaris?">Reset Password</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" action="<?= e(url('/kelas/' . $id . '/sekretaris/' . (int) $s['siswa_id'] . '/lepas')) ?>" class="d-inline">
                                <?= csrf_field() ?>
                                <button class="btn btn-sm btn-outline-danger" data-confirm="Lepas <?= e($s['nama']) ?> dari jabatan sekretaris? Akunnya akan dinonaktifkan.">Lepas</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($aktif && $adaDefault): ?>
    <div class="card shadow-sm">
        <div class="card-header">Tambah Sekretaris</div>
        <div class="card-body">
            <?php if ($penuh): ?>
                <p class="small text-muted mb-0">Sekretaris sudah <?= $maks ?> siswa. Untuk mengganti, lepas salah satu sekretaris lalu pilih siswa baru.</p>
            <?php elseif ($kandidat === []): ?>
                <p class="small text-muted mb-0">Tidak ada siswa aktif lain di kelas ini.</p>
            <?php else: ?>
                <form method="post" action="<?= e(url('/kelas/' . $id . '/sekretaris')) ?>" class="row g-2 align-items-end">
                    <?= csrf_field() ?>
                    <div class="col-12 col-md-7">
                        <label for="siswa_id" class="form-label">Siswa</label>
                        <select id="siswa_id" name="siswa_id" class="form-select" required>
                            <option value="">&mdash; Pilih siswa &mdash;</option>
                            <?php foreach ($kandidat as $k): ?>
                                <option value="<?= (int) $k['id'] ?>"><?= (int) $k['no_absen'] ?>. <?= e($k['nama']) ?> &mdash; <?= $k['nis'] !== null ? 'NIS ' . e($k['nis']) : 'NISN ' . e($k['nisn']) . ' (belum ada NIS)' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-5">
                        <button class="btn btn-primary w-100">Jadikan Sekretaris &amp; Generate Akun</button>
                    </div>
                    <div class="col-12 form-text">
                        Username = NIS siswa (NISN bila NIS kosong), password = Password Default Sekretaris, wajib ganti password saat login pertama.
                        Bila siswa sudah punya akun, akun diaktifkan kembali dan password di-reset ke default.
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
