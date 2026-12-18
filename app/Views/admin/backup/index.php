<?php
/**
 * @var string $folder
 * @var bool $terbaca
 * @var list<array{nama:string, jenis:string, waktu:DateTimeImmutable, ukuran:int}> $daftar
 * @var array{waktu:string, berhasil:bool, pesan:string}|null $status
 * @var string|null $peringatan
 */

use App\Services\BackupService;

$errors = form_errors();
$warnaJenis = ['harian' => 'text-bg-primary', 'update' => 'text-bg-secondary', 'berkas' => 'text-bg-info'];
?>
<h1 class="h4 mb-1">Backup</h1>
<p class="text-muted small mb-3">
    Backup dibuat otomatis oleh server setiap hari pukul 01.30 (database + berkas .env &amp; logo, disimpan 14 hari)
    dan setiap kali aplikasi diperbarui (10 terakhir). Folder: <code><?= e($folder) ?></code>
</p>

<?php if (isset($errors['unduh'])): ?>
    <div class="alert alert-danger"><?= e($errors['unduh']) ?></div>
<?php endif; ?>

<?php if ($peringatan !== null): ?>
    <div class="alert alert-warning"><?= e($peringatan) ?></div>
<?php elseif ($status !== null): ?>
    <div class="alert alert-success">Backup otomatis terakhir berhasil: <?= e($status['waktu']) ?>. <?= e($status['pesan']) ?></div>
<?php endif; ?>

<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Daftar backup</span>
        <span class="text-muted small fw-normal"><?= count($daftar) ?> file</span>
    </div>
    <?php if (!$terbaca || $daftar === []): ?>
        <div class="card-body text-muted">
            <?= $terbaca ? 'Belum ada file backup.' : 'Folder backup tidak dapat dibaca aplikasi.' ?>
            Jalankan di server: <code>sudo bash deploy/backup.sh</code>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                <tr>
                    <th>Waktu</th>
                    <th>Jenis</th>
                    <th class="d-none d-md-table-cell">Nama file</th>
                    <th class="text-end">Ukuran</th>
                    <th class="text-end">Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($daftar as $b): ?>
                    <tr>
                        <td class="text-nowrap"><?= e(tanggal_indo($b['waktu']->format('Y-m-d'))) ?> <span class="text-muted"><?= e($b['waktu']->format('H:i')) ?></span></td>
                        <td><span class="badge <?= e($warnaJenis[$b['jenis']]) ?>"><?= e(BackupService::JENIS[$b['jenis']]) ?></span></td>
                        <td class="d-none d-md-table-cell small text-muted"><?= e($b['nama']) ?></td>
                        <td class="text-end text-nowrap"><?= e(BackupService::ukuranTerbaca($b['ukuran'])) ?></td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalUnduh"
                                    data-nama="<?= e($b['nama']) ?>"
                                    onclick="document.getElementById('unduhNama').value = this.dataset.nama; document.getElementById('unduhLabel').textContent = this.dataset.nama;">
                                Unduh
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header">Catatan</div>
    <div class="card-body small">
        <ul class="mb-0 ps-3">
            <li>File backup berisi <strong>seluruh data siswa dan guru</strong>. Simpan salinannya di luar server (mis. flashdisk atau penyimpanan awan sekolah) dan jangan dibagikan.</li>
            <li>Setiap unduhan wajib memasukkan ulang password dan dicatat di audit log.</li>
            <li>Backup manual di server: <code>sudo bash deploy/backup.sh</code></li>
            <li>Pemulihan dilakukan di server, bukan dari halaman ini (lihat README bagian 9):
                <code>gunzip -c FILE.sql.gz | sudo mysql NAMA_DATABASE</code></li>
        </ul>
    </div>
</div>

<div class="modal fade" id="modalUnduh" tabindex="-1" aria-labelledby="modalUnduhJudul" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" action="<?= e(url('/admin/backup/unduh')) ?>" class="modal-content"
              onsubmit="var f = this; setTimeout(function () { f.password.value = ''; bootstrap.Modal.getInstance(document.getElementById('modalUnduh'))?.hide(); }, 500);">
            <?= csrf_field() ?>
            <input type="hidden" name="nama" id="unduhNama" value="">
            <div class="modal-header">
                <h2 class="modal-title h5" id="modalUnduhJudul">Konfirmasi unduh backup</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="small mb-3">File: <code id="unduhLabel"></code></p>
                <label for="unduhPassword" class="form-label">Password Anda</label>
                <input type="password" name="password" id="unduhPassword" class="form-control" required autocomplete="current-password">
                <div class="form-text">Demi keamanan data, masukkan ulang password akun Admin Anda.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Unduh</button>
            </div>
        </form>
    </div>
</div>
