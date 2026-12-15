<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Semester;
use App\Services\CsvImportService;
use finfo;
use RuntimeException;
use Throwable;

/**
 * Import CSV dua langkah: upload -> pratinjau -> proses.
 *
 * File upload disimpan sementara di storage/imports dengan nama acak (bukan di public/),
 * dihapus setelah Proses/Batal, dan sisa file > 24 jam dibersihkan otomatis.
 * Informasi import yang sedang berjalan disimpan di session (hanya milik pengunggah).
 */
final class ImportController extends AdminController
{
    private const SESSION_KEY = '_import';
    private const JENIS = ['guru', 'siswa', 'mapel', 'kelas'];

    public function index(Request $request): Response
    {
        CsvImportService::bersihkan();
        $jenis = $request->string('jenis', 'guru');
        $semesters = array_values(array_filter(Semester::all(), static fn ($s) => $s['status'] !== 'arsip'));
        return $this->view('admin/import/index', [
            'title'     => 'Import CSV',
            'jenis'     => in_array($jenis, self::JENIS, true) ? $jenis : 'guru',
            'semesters' => $semesters,
            'semester'  => $this->semesterAwal($request, $semesters),
            'riwayat'   => Database::fetchAll(
                "SELECT l.*, COALESCE(g.nama, u.username) AS oleh
                   FROM import_log l
                   JOIN users u ON u.id = l.user_id
                   LEFT JOIN guru g ON g.id = u.guru_id
                  ORDER BY l.id DESC LIMIT 10"
            ),
        ]);
    }

    public function upload(Request $request, string $jenis): Response
    {
        $kembali = url('/admin/import', ['jenis' => $jenis]);
        CsvImportService::bersihkan();

        $semester = null;
        if (in_array($jenis, CsvImportService::PAKAI_SEMESTER, true)) {
            $semester = Semester::find($request->int('semester'));
            if ($semester === null || $semester['status'] === 'arsip') {
                Session::alert('danger', 'Pilih semester tujuan yang berstatus Aktif atau Draft.');
                return Response::redirect($kembali);
            }
        }

        $file = $request->file('file');
        try {
            $nama = $this->validasiUpload($file);
            $token = bin2hex(random_bytes(16));
            $tujuan = CsvImportService::folder() . '/' . $token . '.csv';
            if (!move_uploaded_file((string) $file['tmp_name'], $tujuan)) {
                throw new RuntimeException('File gagal disimpan di server.');
            }
            try {
                CsvImportService::baca($tujuan, $jenis);
            } catch (RuntimeException $e) {
                @unlink($tujuan);
                throw $e;
            }
        } catch (RuntimeException $e) {
            Session::alert('danger', 'Import gagal: ' . $e->getMessage());
            return Response::redirect($kembali);
        }

        $daftar = Session::get(self::SESSION_KEY, []);
        $daftar[$token] = [
            'jenis'       => $jenis,
            'nama_file'   => $nama,
            'semester_id' => $semester !== null ? (int) $semester['id'] : null,
            'user_id'     => Auth::id(),
            'waktu'       => time(),
        ];
        Session::set(self::SESSION_KEY, $daftar);
        return redirect('/admin/import/pratinjau/' . $token);
    }

    public function pratinjau(Request $request, string $token): Response
    {
        [$info, $path] = $this->temukan($token);
        $semester = $this->semesterInfo($info);
        try {
            $csv = CsvImportService::baca($path, $info['jenis']);
            $hasil = CsvImportService::pratinjau($info['jenis'], $csv['baris'], $semester);
        } catch (RuntimeException $e) {
            $this->buang($token);
            Session::alert('danger', 'Import gagal: ' . $e->getMessage());
            return redirect('/admin/import', ['jenis' => $info['jenis']]);
        }
        return $this->view('admin/import/pratinjau', [
            'title'    => 'Pratinjau Import ' . CsvImportService::LABEL[$info['jenis']],
            'token'    => $token,
            'info'     => $info,
            'semester' => $semester,
            'kolom'    => CsvImportService::KOLOM[$info['jenis']],
            'header'   => $csv['header'],
            'pemisah'  => $csv['pemisah'],
            'hasil'    => $hasil,
            'jumlah'   => CsvImportService::hitung($hasil),
        ]);
    }

    public function proses(Request $request, string $token): Response
    {
        [$info, $path] = $this->temukan($token);
        $semester = $this->semesterInfo($info);
        try {
            $csv = CsvImportService::baca($path, $info['jenis']);
            $hasil = CsvImportService::proses($info['jenis'], $csv['baris'], $info['nama_file'], $semester);
        } catch (RuntimeException $e) {
            Session::alert('danger', 'Import gagal diproses, tidak ada data yang disimpan: ' . $e->getMessage());
            return redirect('/admin/import/pratinjau/' . $token);
        } catch (Throwable $e) {
            Logger::exception($e);
            Session::alert('danger', 'Import gagal diproses karena kesalahan sistem, tidak ada data yang disimpan. Detail dicatat di log.');
            return redirect('/admin/import/pratinjau/' . $token);
        }
        $this->buang($token);

        if ($hasil['baris_gagal'] !== []) {
            $nama = 'gagal_' . bin2hex(random_bytes(16)) . '.csv';
            file_put_contents(CsvImportService::folder() . '/' . $nama, CsvImportService::csvGagal($csv['header'], $hasil['baris_gagal']));
            $gagal = Session::get('_import_gagal', []);
            $gagal[$hasil['log_id']] = $nama;
            Session::set('_import_gagal', $gagal);
        }
        Session::alert('success', sprintf(
            'Import selesai: %d ditambahkan, %d diperbarui, %d gagal.',
            $hasil['berhasil'],
            $hasil['diperbarui'],
            $hasil['gagal']
        ));
        return redirect('/admin/import/hasil/' . $hasil['log_id']);
    }

    public function batal(Request $request, string $token): Response
    {
        [$info] = $this->temukan($token);
        $this->buang($token);
        Session::alert('info', 'Import dibatalkan. File yang diupload sudah dihapus.');
        return redirect('/admin/import', ['jenis' => $info['jenis']]);
    }

    public function hasil(Request $request, string $id): Response
    {
        $log = Database::fetch('SELECT * FROM import_log WHERE id = :id', ['id' => (int) $id])
            ?? throw new HttpException(404, 'Riwayat import tidak ditemukan.');
        $file = $this->fileGagal((int) $id);
        return $this->view('admin/import/hasil', [
            'title'     => 'Hasil Import',
            'log'       => $log,
            'adaGagal'  => $file !== null,
        ]);
    }

    /**
     * Unduh CSV baris gagal; file dihapus setelah diunduh.
     */
    public function unduhGagal(Request $request, string $id): Response
    {
        $file = $this->fileGagal((int) $id) ?? throw new HttpException(404, 'File baris gagal tidak tersedia (sudah diunduh atau kedaluwarsa).');
        $isi = (string) file_get_contents($file);
        @unlink($file);
        $gagal = Session::get('_import_gagal', []);
        unset($gagal[(int) $id]);
        Session::set('_import_gagal', $gagal);
        $log = Database::fetch('SELECT jenis FROM import_log WHERE id = :id', ['id' => (int) $id]);
        return Response::download($isi, 'import_' . ($log['jenis'] ?? 'data') . '_gagal_' . (int) $id . '.csv', 'text/csv; charset=UTF-8');
    }

    // -----------------------------------------------------------------

    /**
     * Semester bawaan pada form import siswa/kelas: ?semester= (bila Aktif/Draft), lalu semester aktif.
     */
    private function semesterAwal(Request $request, array $semesters): ?array
    {
        foreach ($semesters as $s) {
            if ((int) $s['id'] === $request->int('semester')) {
                return $s;
            }
        }
        return Semester::aktif() ?? ($semesters[0] ?? null);
    }

    /**
     * @return string nama file asli (untuk import_log)
     */
    private function validasiUpload(?array $file): string
    {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException('Pilih file CSV terlebih dahulu.');
        }
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new RuntimeException('Ukuran file maksimal 2 MB.');
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            throw new RuntimeException('Upload file gagal, silakan coba lagi.');
        }
        if ((int) $file['size'] === 0) {
            throw new RuntimeException('File kosong.');
        }
        if ((int) $file['size'] > CsvImportService::MAKS_BYTE) {
            throw new RuntimeException('Ukuran file maksimal 2 MB.');
        }
        $nama = basename((string) $file['name']);
        if (strtolower(pathinfo($nama, PATHINFO_EXTENSION)) !== 'csv') {
            throw new RuntimeException('File harus berekstensi .csv.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']);
        if (!in_array($mime, CsvImportService::MIME, true)) {
            throw new RuntimeException('Isi file bukan CSV teks (terdeteksi ' . $mime . ').');
        }
        return $nama;
    }

    /**
     * @return array{0:array, 1:string}
     */
    private function temukan(string $token): array
    {
        $daftar = Session::get(self::SESSION_KEY, []);
        $info = $daftar[$token] ?? null;
        $path = CsvImportService::folder() . '/' . $token . '.csv';
        if (!is_array($info) || (int) $info['user_id'] !== Auth::id() || !is_file($path)) {
            throw new HttpException(404, 'Data import tidak ditemukan atau sudah kedaluwarsa. Silakan upload ulang.');
        }
        return [$info, $path];
    }

    private function semesterInfo(array $info): ?array
    {
        if (!in_array($info['jenis'], CsvImportService::PAKAI_SEMESTER, true)) {
            return null;
        }
        $semester = Semester::find((int) $info['semester_id']);
        if ($semester === null || $semester['status'] === 'arsip') {
            throw new HttpException(403, 'Semester tujuan sudah diarsipkan atau tidak ditemukan. Silakan upload ulang.');
        }
        return $semester;
    }

    private function buang(string $token): void
    {
        @unlink(CsvImportService::folder() . '/' . $token . '.csv');
        $daftar = Session::get(self::SESSION_KEY, []);
        unset($daftar[$token]);
        Session::set(self::SESSION_KEY, $daftar);
    }

    private function fileGagal(int $logId): ?string
    {
        $nama = Session::get('_import_gagal', [])[$logId] ?? null;
        if (!is_string($nama) || !preg_match('/^gagal_[a-f0-9]{32}\.csv$/', $nama)) {
            return null;
        }
        $path = CsvImportService::folder() . '/' . $nama;
        return is_file($path) ? $path : null;
    }
}
