<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Kelas;
use App\Models\Semester;
use App\Services\PdfService;
use App\Services\RekapService;

/**
 * Menu Cetak PDF Admin (bagian 5n): daftar guru, daftar siswa per kelas, daftar akun.
 * Rekap kehadiran per kelas memakai halaman Rekap; Laporan Statistik ada di Tahap 7.
 */
final class CetakController extends Controller
{
    public const JENIS_AKUN = ['semua' => 'Guru & Sekretaris', 'guru' => 'Guru', 'sekretaris' => 'Sekretaris'];

    public function index(Request $request): Response
    {
        $semesterList = array_values(array_filter(Semester::all(), static fn ($s) => $s['status'] !== 'draft'));
        $semester = $this->semester($request, $semesterList);
        return $this->view('admin/cetak/index', [
            'title'        => 'Cetak PDF',
            'semesterList' => $semesterList,
            'semester'     => $semester,
            'kelasList'    => $semester !== null ? Kelas::bySemester((int) $semester['id']) : [],
            'aktif'        => Semester::aktif(),
        ]);
    }

    public function guru(Request $request): Response
    {
        $guru = Database::fetchAll(
            "SELECT g.nama, g.nip, u.username,
                    GROUP_CONCAT(m.nama ORDER BY m.nama SEPARATOR ', ') AS mapel
               FROM guru g
               LEFT JOIN users u ON u.guru_id = g.id
               LEFT JOIN guru_mapel gm ON gm.guru_id = g.id
               LEFT JOIN mapel m ON m.id = gm.mapel_id
              WHERE g.status = 'aktif'
              GROUP BY g.id, g.nama, g.nip, u.username
              ORDER BY g.nama"
        );
        return PdfService::unduh('pdf/daftar_guru', ['judul' => 'DAFTAR GURU', 'guru' => $guru], 'daftar_guru.pdf', PdfService::kertas($request->string('kertas')), PdfService::orientasi($request->string('orientasi')));
    }

    public function siswa(Request $request): Response
    {
        $kelas = Kelas::find($request->int('kelas')) ?? throw new HttpException(404, 'Kelas tidak ditemukan.');
        $semester = Semester::find((int) $kelas['semester_id']);
        return PdfService::unduh('pdf/daftar_siswa', [
            'judul'    => 'DAFTAR SISWA KELAS ' . $kelas['nama'],
            'kelas'    => $kelas,
            'semester' => $semester,
            'siswa'    => RekapService::anggota((int) $kelas['id']),
            'ttdKiri'  => ['jabatan' => 'Wali Kelas', 'nama' => $kelas['wali_nama'] ?? '', 'nip' => $kelas['wali_nip'] ?? null],
        ], 'daftar_siswa_' . $kelas['nama'] . '.pdf', PdfService::kertas($request->string('kertas')), PdfService::orientasi($request->string('orientasi')));
    }

    /**
     * Daftar akun aktif untuk dibagikan (tanpa password).
     */
    public function akun(Request $request): Response
    {
        $jenis = $request->string('jenis', 'semua');
        $jenis = isset(self::JENIS_AKUN[$jenis]) ? $jenis : 'semua';
        $semester = Semester::aktif();
        $kelasId = $request->int('kelas');
        $kelas = $kelasId > 0 ? Kelas::find($kelasId) : null;
        if ($kelasId > 0 && ($kelas === null || $semester === null || (int) $kelas['semester_id'] !== (int) $semester['id'])) {
            throw new HttpException(404, 'Kelas tidak ditemukan di semester aktif.');
        }

        $akun = [];
        if ($jenis !== 'sekretaris' && $kelas === null) {
            foreach (Database::fetchAll(
                "SELECT g.nama, u.username, u.wajib_ganti_password, 'Guru' AS peran
                   FROM users u JOIN guru g ON g.id = u.guru_id
                  WHERE u.tipe = 'guru' AND u.aktif = 1 AND g.status = 'aktif'
                  ORDER BY g.nama"
            ) as $row) {
                $akun[] = $row;
            }
        }
        if ($jenis !== 'guru' && $semester !== null) {
            $params = ['s' => (int) $semester['id']];
            $filter = '';
            if ($kelas !== null) {
                $filter = ' AND k.id = :k';
                $params['k'] = (int) $kelas['id'];
            }
            foreach (Database::fetchAll(
                "SELECT s.nama, u.username, u.wajib_ganti_password, CONCAT('Sekretaris ', k.nama) AS peran
                   FROM sekretaris_kelas sk
                   JOIN kelas k ON k.id = sk.kelas_id
                   JOIN siswa s ON s.id = sk.siswa_id
                   JOIN users u ON u.id = sk.user_id
                  WHERE k.semester_id = :s AND u.aktif = 1$filter
                  ORDER BY k.tingkat, k.nama, s.nama",
                $params
            ) as $row) {
                $akun[] = $row;
            }
        }
        $judul = 'DAFTAR AKUN ' . strtoupper(self::JENIS_AKUN[$jenis]) . ($kelas !== null ? ' KELAS ' . $kelas['nama'] : '');
        return PdfService::unduh('pdf/daftar_akun', [
            'judul'    => $judul,
            'akun'     => $akun,
            'semester' => $semester,
        ], 'daftar_akun_' . $jenis . ($kelas !== null ? '_' . $kelas['nama'] : '') . '.pdf', PdfService::kertas($request->string('kertas')), PdfService::orientasi($request->string('orientasi')));
    }

    private function semester(Request $request, array $list): ?array
    {
        $id = $request->int('semester');
        foreach ($list as $s) {
            if ((int) $s['id'] === $id) {
                return $s;
            }
        }
        foreach ($list as $s) {
            if ($s['status'] === 'aktif') {
                return $s;
            }
        }
        return $list[0] ?? null;
    }
}
