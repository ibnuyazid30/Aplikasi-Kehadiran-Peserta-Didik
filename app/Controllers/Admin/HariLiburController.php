<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\AuditLog;
use App\Models\HariLibur;
use App\Models\Semester;
use App\Services\CsvImportService;
use App\Services\HariLiburService;
use DateTimeImmutable;
use RuntimeException;

/**
 * Hari libur (input kehadiran diblokir pada tanggal ini).
 * Tanggal yang berada di semester arsip tidak bisa ditambah/dihapus agar rekap arsip tidak berubah.
 * Libur bisa diambil dari kalender libur nasional atau dari CSV; keduanya lewat pratinjau
 * (Admin mencentang tanggal yang disimpan), tidak ada penyimpanan otomatis.
 */
final class HariLiburController extends AdminController
{
    private const SESI = 'hari_libur_pratinjau';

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
            'pratinjau' => Session::get(self::SESI) !== null,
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

    /**
     * Ambil libur nasional satu tahun dari kalender (Google Kalender Indonesia) -> pratinjau.
     */
    public function ambil(Request $request): Response
    {
        $tahun = $request->int('tahun');
        $ini = (int) now()->format('Y');
        if ($tahun < $ini - 1 || $tahun > $ini + 2) {
            Session::alert('danger', 'Pilih tahun antara ' . ($ini - 1) . ' dan ' . ($ini + 2) . '.');
            return redirect('/admin/hari-libur');
        }
        try {
            $kandidat = HariLiburService::ambilNasional($tahun);
        } catch (RuntimeException $e) {
            Session::alert('danger', $e->getMessage());
            return redirect('/admin/hari-libur', ['tahun' => $tahun]);
        }
        AuditLog::catat('ambil', 'hari_libur', null, null, ['sumber' => 'kalender libur nasional', 'tahun' => $tahun, 'jumlah' => count($kandidat)]);
        return $this->simpanPratinjauSesi('nasional', 'Libur nasional ' . $tahun, $tahun, HariLiburService::pratinjau($kandidat));
    }

    /**
     * Import CSV (tanggal; keterangan) -> pratinjau. File disimpan sementara lalu langsung dihapus.
     */
    public function import(Request $request): Response
    {
        $file = $request->file('file');
        try {
            $nama = CsvImportService::validasiUpload($file);
            $tujuan = CsvImportService::folder() . '/' . bin2hex(random_bytes(16)) . '.csv';
            if (!move_uploaded_file((string) $file['tmp_name'], $tujuan)) {
                throw new RuntimeException('File gagal disimpan di server.');
            }
            try {
                $kandidat = HariLiburService::bacaCsv($tujuan);
            } finally {
                @unlink($tujuan);
            }
        } catch (RuntimeException $e) {
            Session::alert('danger', 'Import CSV hari libur gagal: ' . $e->getMessage());
            return redirect('/admin/hari-libur');
        }
        $tahun = null;
        foreach ($kandidat as $k) {
            if (!isset($k['error'])) {
                $tahun = (int) substr($k['tanggal'], 0, 4);
                break;
            }
        }
        return $this->simpanPratinjauSesi('csv', 'File ' . $nama, $tahun, HariLiburService::pratinjau($kandidat));
    }

    public function pratinjau(Request $request): Response
    {
        $data = $this->dataPratinjau();
        if ($data === null) {
            Session::alert('info', 'Tidak ada pratinjau hari libur. Ambil libur nasional atau import CSV terlebih dahulu.');
            return redirect('/admin/hari-libur');
        }
        return $this->view('admin/hari_libur/pratinjau', ['title' => 'Pratinjau Hari Libur'] + $data);
    }

    public function simpanPratinjau(Request $request): Response
    {
        $data = $this->dataPratinjau();
        if ($data === null) {
            Session::alert('danger', 'Pratinjau sudah kedaluwarsa. Silakan ulangi.');
            return redirect('/admin/hari-libur');
        }
        $dipilih = array_values(array_filter($request->array('pilih'), 'is_string'));
        if ($dipilih === []) {
            Session::alert('warning', 'Belum ada tanggal yang dicentang.');
            return redirect('/admin/hari-libur/pratinjau');
        }
        $ubah = array_filter($request->array('keterangan'), 'is_string');
        $hasil = HariLiburService::simpan($data['baris'], $dipilih, $ubah, $data['label']);
        Session::forget(self::SESI);
        Session::alert('success', count($hasil['tersimpan']) . ' hari libur disimpan (' . $data['label'] . ').');
        if ($hasil['dilewati'] !== []) {
            Session::alert('warning', count($hasil['dilewati']) . ' tanggal dilewati karena sudah terdaftar atau masuk semester arsip sejak pratinjau dibuat.');
        }
        if ($hasil['sesi'] > 0) {
            Session::alert('warning', 'Pada tanggal yang disimpan sudah ada ' . $hasil['sesi'] . ' sesi kehadiran. Data tersebut tetap tersimpan, tetapi tanggalnya tidak lagi dihitung sebagai hari efektif.');
        }
        $tahun = $hasil['tersimpan'] !== [] ? substr($hasil['tersimpan'][0], 0, 4) : $data['tahun'];
        return redirect('/admin/hari-libur', ['tahun' => $tahun]);
    }

    public function batal(Request $request): Response
    {
        Session::forget(self::SESI);
        Session::alert('info', 'Pratinjau hari libur dibatalkan; tidak ada yang disimpan.');
        return redirect('/admin/hari-libur');
    }

    private function simpanPratinjauSesi(string $sumber, string $label, ?int $tahun, array $baris): Response
    {
        Session::set(self::SESI, [
            'user_id' => Auth::id(),
            'sumber'  => $sumber,
            'label'   => $label,
            'tahun'   => $tahun,
            'baris'   => $baris,
        ]);
        return redirect('/admin/hari-libur/pratinjau');
    }

    private function dataPratinjau(): ?array
    {
        $data = Session::get(self::SESI);
        if (!is_array($data) || (int) ($data['user_id'] ?? 0) !== Auth::id()) {
            return null;
        }
        return $data;
    }
}
