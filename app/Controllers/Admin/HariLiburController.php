<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\AuditLog;
use App\Models\HariLibur;
use App\Models\Semester;
use DateTimeImmutable;

/**
 * Hari libur (input kehadiran diblokir pada tanggal ini).
 * Tanggal yang berada di semester arsip tidak bisa ditambah/dihapus agar rekap arsip tidak berubah.
 */
final class HariLiburController extends AdminController
{
    public function index(Request $request): Response
    {
        $tahun = $request->int('tahun', (int) now()->format('Y'));
        $tahunList = array_values(array_unique(array_merge([(int) now()->format('Y')], HariLibur::tahunTersedia())));
        rsort($tahunList);
        return $this->view('admin/hari_libur/index', [
            'title'     => 'Hari Libur',
            'tahun'     => $tahun,
            'tahunList' => $tahunList,
            'libur'     => HariLibur::daftar($tahun),
        ]);
    }

    public function store(Request $request): Response
    {
        $tanggal = $request->string('tanggal');
        $keterangan = $request->string('keterangan');
        $errors = [];
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal);
        if ($d === false || $d->format('Y-m-d') !== $tanggal) {
            $errors['tanggal'] = 'Tanggal tidak valid.';
        } elseif (HariLibur::isLibur($tanggal)) {
            $errors['tanggal'] = 'Tanggal ini sudah terdaftar sebagai hari libur.';
        } elseif (($arsip = Semester::arsipPadaTanggal($tanggal)) !== null) {
            $errors['tanggal'] = 'Tanggal berada di semester arsip ' . Semester::label($arsip) . ' dan tidak dapat diubah.';
        }
        if ($keterangan === '') {
            $errors['keterangan'] = 'Keterangan wajib diisi.';
        } elseif (mb_strlen($keterangan) > 150) {
            $errors['keterangan'] = 'Keterangan maksimal 150 karakter.';
        }
        $tahun = $d !== false ? $d->format('Y') : null;
        if ($errors !== []) {
            return $this->backWithErrors('/admin/hari-libur', $errors, ['tanggal' => $tanggal, 'keterangan' => $keterangan], ['tahun' => $tahun]);
        }
        HariLibur::create($tanggal, $keterangan);
        AuditLog::catat('tambah', 'hari_libur', $tanggal, null, ['keterangan' => $keterangan]);
        $sesi = HariLibur::jumlahSesiPadaTanggal($tanggal);
        Session::alert('success', 'Hari libur ' . tanggal_indo($tanggal) . ' ditambahkan.');
        if ($sesi > 0) {
            Session::alert('warning', "Pada tanggal ini sudah ada $sesi sesi kehadiran. Data tersebut tetap tersimpan, tetapi tanggal ini tidak lagi dihitung sebagai hari efektif.");
        }
        return redirect('/admin/hari-libur', ['tahun' => $tahun]);
    }

    public function destroy(Request $request, string $tanggal): Response
    {
        $libur = HariLibur::find($tanggal) ?? throw new HttpException(404, 'Hari libur tidak ditemukan.');
        $tahun = substr($tanggal, 0, 4);
        if (($arsip = Semester::arsipPadaTanggal($tanggal)) !== null) {
            Session::alert('danger', 'Tanggal berada di semester arsip ' . Semester::label($arsip) . ' dan tidak dapat diubah.');
            return redirect('/admin/hari-libur', ['tahun' => $tahun]);
        }
        HariLibur::delete($tanggal);
        AuditLog::catat('hapus', 'hari_libur', $tanggal, $libur, null);
        Session::alert('success', 'Hari libur ' . tanggal_indo($tanggal) . ' dihapus.');
        return redirect('/admin/hari-libur', ['tahun' => $tahun]);
    }
}
