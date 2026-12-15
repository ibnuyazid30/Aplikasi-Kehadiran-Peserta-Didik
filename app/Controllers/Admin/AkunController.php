<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\AuditLog;
use App\Models\User;

/**
 * Manajemen Akun: status ganti password, login terakhir, reset ke password default, aktif/nonaktif.
 */
final class AkunController extends AdminController
{
    public function index(Request $request): Response
    {
        $filter = [
            'q'      => $request->string('q'),
            'tipe'   => $request->string('tipe'),
            'status' => $request->string('status'),
        ];
        $paginator = Paginator::dari($request, User::jumlah($filter), 25);
        return $this->view('admin/akun/index', [
            'title'     => 'Manajemen Akun',
            'akun'      => User::daftar($filter, $paginator->perPage, $paginator->offset()),
            'paginator' => $paginator,
            'filter'    => $filter,
        ]);
    }

    public function reset(Request $request, string $id): Response
    {
        $user = $this->temukan((int) $id);
        $kembali = $this->query($request);
        if ($user['tipe'] === 'admin') {
            Session::alert('danger', 'Akun admin tidak memiliki password default. Admin mengganti password lewat menu Ganti Password.');
            return redirect('/admin/akun', $kembali);
        }
        $hash = User::hashDefault($user['tipe']);
        if ($hash === null) {
            Session::alert('danger', 'Password default belum diatur di menu Pengaturan.');
            return redirect('/admin/akun', $kembali);
        }
        User::resetKeDefault((int) $user['id'], $hash);
        AuditLog::catat('reset_password', 'users', (int) $user['id'], ['wajib_ganti_password' => (int) $user['wajib_ganti_password']], ['wajib_ganti_password' => 1]);
        Session::alert('success', 'Password ' . $user['username'] . ' di-reset ke password default ' . ($user['tipe'] === 'guru' ? 'guru' : 'sekretaris') . '. Pengguna wajib mengganti password saat login.');
        return redirect('/admin/akun', $kembali);
    }

    public function status(Request $request, string $id): Response
    {
        $user = $this->temukan((int) $id);
        $kembali = $this->query($request);
        if ((int) $user['id'] === Auth::id()) {
            Session::alert('danger', 'Anda tidak bisa menonaktifkan akun Anda sendiri.');
            return redirect('/admin/akun', $kembali);
        }
        $aktif = (int) $user['aktif'] !== 1;
        User::setAktif((int) $user['id'], $aktif);
        AuditLog::catat($aktif ? 'aktifkan_akun' : 'nonaktifkan_akun', 'users', (int) $user['id'], ['aktif' => (int) $user['aktif']], ['aktif' => $aktif ? 1 : 0]);
        Session::alert('success', 'Akun ' . $user['username'] . ($aktif ? ' diaktifkan.' : ' dinonaktifkan.'));
        return redirect('/admin/akun', $kembali);
    }

    private function temukan(int $id): array
    {
        return User::find($id) ?? throw new HttpException(404, 'Akun tidak ditemukan.');
    }

    private function query(Request $request): array
    {
        return array_filter([
            'q'      => $request->string('q'),
            'tipe'   => $request->string('tipe'),
            'status' => $request->string('status'),
            'page'   => $request->int('page') ?: null,
        ]);
    }
}
