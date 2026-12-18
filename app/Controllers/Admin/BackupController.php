<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\LoginThrottle;
use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLog;
use App\Services\BackupService;

/**
 * Halaman Backup (Admin): daftar backup di server dan unduhan dengan konfirmasi password.
 * Backup dibuat oleh deploy/backup.sh (cron harian) dan deploy/update.sh; halaman ini hanya membaca.
 */
final class BackupController extends AdminController
{
    public function index(Request $request): Response
    {
        return $this->view('admin/backup/index', [
            'title'     => 'Backup',
            'folder'    => BackupService::folder(),
            'terbaca'   => BackupService::folderTerbaca(),
            'daftar'    => BackupService::daftar(),
            'status'    => BackupService::status(),
            'peringatan' => BackupService::peringatan(),
        ]);
    }

    /**
     * Unduh satu file backup. File berisi seluruh data sekolah, jadi Admin wajib
     * memasukkan ulang password (dibatasi seperti login) dan setiap unduhan dicatat.
     */
    public function unduh(Request $request): Response
    {
        $nama = $request->string('nama');
        $password = $request->raw('password');
        $info = BackupService::info($nama);
        if ($info === null) {
            return $this->backWithErrors('/admin/backup', ['unduh' => 'File backup tidak ditemukan.']);
        }

        $user = Auth::user();
        $throttle = LoginThrottle::fromConfig();
        $key = $throttle->key('backup:' . $user['username'], $request->ip());
        $terkunci = $throttle->lockedSeconds($key);
        if ($terkunci > 0) {
            return $this->backWithErrors('/admin/backup', [
                'unduh' => sprintf('Terlalu banyak password salah. Coba lagi dalam %d menit.', (int) ceil($terkunci / 60)),
            ]);
        }
        if ($password === '' || !password_verify($password, (string) $user['password_hash'])) {
            $sisa = $throttle->hit($key);
            $pesan = $sisa > 0
                ? sprintf('Password salah. Sisa percobaan: %d.', $sisa)
                : sprintf('Terlalu banyak password salah. Unduhan backup dikunci selama %d menit.', (int) config('app.login.lock_minutes', 15));
            return $this->backWithErrors('/admin/backup', ['unduh' => $pesan]);
        }
        $throttle->clear($key);

        AuditLog::catat('unduh_backup', 'backup', null, null, [
            'file'   => $info['nama'],
            'ukuran' => $info['ukuran'],
        ]);

        return Response::berkas(BackupService::path($info['nama']), $info['nama'], 'application/gzip');
    }
}
