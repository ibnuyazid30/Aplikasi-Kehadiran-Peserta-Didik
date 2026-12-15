<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Kelas;
use App\Models\Semester;
use App\Services\KehadiranService;
use App\Services\PdfService;
use App\Services\RekapService;
use DateTimeImmutable;

/**
 * Rekap kehadiran & cetak PDF (bagian 12).
 *
 * Akses (disetujui): Admin semua kelas; guru sebagai Wali Kelas untuk kelas yang dia ampu
 * di semester mana pun (termasuk arsip); guru sebagai Guru Mapel untuk kelas + mapel di
 * jadwalnya. Kepemilikan dicek dari data semester yang dipilih, bukan dari peran semester aktif.
 */
final class RekapController extends Controller
{
    public const JENIS = [
        'ringkas'  => 'Rekap Ringkas',
        'harian'   => 'Rekap Harian',
        'mingguan' => 'Rekap Mingguan',
        'matriks'  => 'Rekap Bulanan (Matriks)',
        'cabut'   => 'Cabut Terbanyak',
    ];

    /** Orientasi PDF bawaan per jenis rekap (bisa diganti pengguna). */
    private const ORIENTASI_BAWAAN = [
        'ringkas'  => 'landscape',
        'harian'   => 'portrait',
        'mingguan' => 'landscape',
        'matriks'  => 'landscape',
        'cabut'    => 'portrait',
    ];

    // -----------------------------------------------------------------
    // Rekap kelas (ringkas, matriks, cabut)
    // -----------------------------------------------------------------

    public function index(Request $request): Response
    {
        $f = $this->filterKelas($request);
        if ($f['kelas'] === null) {
            return $this->view('rekap/kosong', ['title' => 'Rekap Kehadiran', 'judul' => 'Rekap Kehadiran',
                'pesan' => 'Belum ada kelas yang bisa Anda rekap.']);
        }
        return $this->view('rekap/index', $f + ['title' => 'Rekap Kehadiran', 'data' => $this->dataKelas($f)]);
    }

    public function pdf(Request $request): Response
    {
        $f = $this->filterKelas($request);
        if ($f['kelas'] === null) {
            throw new HttpException(404, 'Kelas tidak ditemukan.');
        }
        $data = $this->dataKelas($f);
        $kelas = $f['kelas'];
        $judul = match ($f['jenis']) {
            'ringkas'  => 'REKAP KEHADIRAN SISWA',
            'harian'   => 'REKAP KEHADIRAN HARIAN',
            'mingguan' => 'REKAP KEHADIRAN MINGGUAN',
            'matriks'  => 'REKAP KEHADIRAN BULANAN',
            default    => 'DAFTAR SISWA DENGAN CABUT TERBANYAK',
        };
        [$periode, $kunciPeriode] = match ($f['jenis']) {
            'matriks'  => [$f['bulanList'][$f['bulan']], $f['bulan']],
            'harian'   => [tanggal_indo($f['tanggal'], true), $f['tanggal']],
            'mingguan' => [tanggal_indo($f['minggu']) . ' s.d. ' . tanggal_indo($data['sampai']), $f['minggu']],
            default    => [tanggal_indo($f['dari']) . ' s.d. ' . tanggal_indo($f['sampai']), $f['dari'] . '_' . $f['sampai']],
        };
        $nama = 'rekap_' . $f['jenis'] . '_' . $kelas['nama'] . '_' . $kunciPeriode . '.pdf';
        return PdfService::unduh('pdf/rekap', $f + [
            'judul'     => $judul,
            'periode'   => $periode,
            'data'      => $data,
            'ttdKiri'   => ['jabatan' => 'Wali Kelas', 'nama' => $kelas['wali_nama'] ?? '', 'nip' => $kelas['wali_nip'] ?? null],
        ], $nama, $f['kertas'], $f['orientasi']);
    }

    // -----------------------------------------------------------------
    // Rekap per mapel
    // -----------------------------------------------------------------

    public function mapel(Request $request): Response
    {
        $f = $this->filterMapel($request);
        if ($f['pilihan'] === null) {
            return $this->view('rekap/kosong', ['title' => 'Rekap per Mapel', 'judul' => 'Rekap per Mapel',
                'pesan' => 'Belum ada jadwal mengajar yang bisa Anda rekap.']);
        }
        return $this->view('rekap/mapel', $f + ['title' => 'Rekap per Mapel', 'data' => $this->dataMapel($f)]);
    }

    public function mapelPdf(Request $request): Response
    {
        $f = $this->filterMapel($request);
        if ($f['pilihan'] === null) {
            throw new HttpException(404, 'Jadwal tidak ditemukan.');
        }
        $data = $this->dataMapel($f);
        $guru = $data['guru'][0] ?? ['nama' => '', 'nip' => null];
        if (count($data['guru']) > 1) {
            $guru = ['nama' => implode(', ', array_column($data['guru'], 'nama')), 'nip' => null];
        }
        $nama = 'rekap_mapel_' . $f['kelas']['nama'] . '_' . $f['pilihan']['mapel_nama'] . '_' . $f['dari'] . '_' . $f['sampai'] . '.pdf';
        return PdfService::unduh('pdf/rekap_mapel', $f + [
            'judul'   => 'REKAP KEHADIRAN PER MATA PELAJARAN',
            'periode' => tanggal_indo($f['dari']) . ' s.d. ' . tanggal_indo($f['sampai']),
            'data'    => $data,
            'ttdKiri' => ['jabatan' => 'Guru Mata Pelajaran', 'nama' => $guru['nama'], 'nip' => $guru['nip']],
        ], $nama, $f['kertas'], $f['orientasi']);
    }

    // -----------------------------------------------------------------
    // Filter & akses
    // -----------------------------------------------------------------

    /**
     * Semester, kelas, jenis, periode yang boleh dibuka pengguna ini.
     */
    private function filterKelas(Request $request): array
    {
        $this->pastikanAdminAtauGuru();
        $semesterList = $this->semesterTersedia('wali');
        $semester = $this->pilihSemester($request, $semesterList);
        $kelasList = $semester !== null ? $this->kelasTersedia((int) $semester['id']) : [];
        $kelas = null;
        if ($kelasList !== []) {
            $id = $request->int('kelas');
            $kelas = $kelasList[0];
            foreach ($kelasList as $k) {
                if ((int) $k['id'] === $id) {
                    $kelas = $k;
                }
            }
            if ($id !== 0 && (int) $kelas['id'] !== $id) {
                throw new HttpException(403, 'Anda tidak berhak melihat rekap kelas ini.');
            }
            $kelas = Kelas::find((int) $kelas['id']);
        }
        $jenis = $request->string('jenis', 'ringkas');
        $jenis = isset(self::JENIS[$jenis]) ? $jenis : 'ringkas';
        [$dari, $sampai] = $semester !== null ? RekapService::periode($semester, $request->string('dari'), $request->string('sampai')) : [today(), today()];
        $bulanList = $semester !== null ? RekapService::daftarBulan($semester) : [];
        $bulan = $request->string('bulan');
        if (!isset($bulanList[$bulan])) {
            $kini = substr(min(today(), $semester['tgl_selesai'] ?? today()), 0, 7);
            $bulan = isset($bulanList[$kini]) ? $kini : (string) array_key_first($bulanList);
        }
        // Rekap harian: satu tanggal (bawaan hari ini, dibatasi ke rentang semester).
        $tanggal = $request->string('tanggal');
        if ($semester !== null) {
            $tanggal = KehadiranService::tanggalValid($tanggal) ? $tanggal : today();
            $tanggal = min($semester['tgl_selesai'], max($semester['tgl_mulai'], $tanggal));
        }
        // Rekap mingguan: Senin minggu yang dipilih (bawaan minggu yang berisi hari ini).
        $mingguList = $semester !== null ? RekapService::daftarMinggu($semester) : [];
        $minggu = $request->string('minggu');
        if (!isset($mingguList[$minggu])) {
            $kini = (new DateTimeImmutable(min(today(), $semester['tgl_selesai'] ?? today())))->modify('monday this week')->format('Y-m-d');
            $minggu = isset($mingguList[$kini]) ? $kini : (string) array_key_first($mingguList);
        }
        return [
            'semesterList' => $semesterList,
            'semester'     => $semester,
            'kelasList'    => $kelasList,
            'kelas'        => $kelas,
            'jenis'        => $jenis,
            'dari'         => $dari,
            'sampai'       => $sampai,
            'bulanList'    => $bulanList,
            'bulan'        => $bulan,
            'tanggal'      => $tanggal,
            'mingguList'   => $mingguList,
            'minggu'       => $minggu,
            'semua'        => $request->string('semua') === '1',
            'kertas'       => PdfService::kertas($request->string('kertas')),
            'orientasi'    => PdfService::orientasi($request->string('orientasi'), self::ORIENTASI_BAWAAN[$jenis]),
        ];
    }

    private function dataKelas(array $f): array
    {
        return match ($f['jenis']) {
            'ringkas' => RekapService::ringkas($f['kelas'], $f['semester'], $f['dari'], $f['sampai'])
                + ['cabut' => RekapService::cabutTerbanyak($f['kelas'], $f['semester'], $f['dari'], $f['sampai'])],
            'matriks' => RekapService::matriks($f['kelas'], $f['semester'], $f['bulan']),
            'harian'   => RekapService::harian($f['kelas'], $f['semester'], $f['tanggal'], $f['semua']),
            'mingguan' => RekapService::mingguan($f['kelas'], $f['semester'], $f['minggu']),
            default   => ['cabut' => RekapService::cabutTerbanyak($f['kelas'], $f['semester'], $f['dari'], $f['sampai'])],
        };
    }

    private function filterMapel(Request $request): array
    {
        $this->pastikanAdminAtauGuru();
        $guruId = Auth::isAdmin() ? null : Auth::guruId();
        $semesterList = $this->semesterTersedia('mapel');
        $semester = $this->pilihSemester($request, $semesterList);
        $pilihanList = $semester !== null ? RekapService::pilihanMapel((int) $semester['id'], $guruId) : [];
        $pilihan = null;
        $kunci = $request->string('pilihan');
        foreach ($pilihanList as $p) {
            if ($kunci === $p['kelas_id'] . '-' . $p['mapel_id']) {
                $pilihan = $p;
            }
        }
        if ($pilihan === null && $kunci !== '' && $pilihanList !== []) {
            throw new HttpException(403, 'Anda tidak berhak melihat rekap mapel ini.');
        }
        $pilihan ??= $pilihanList[0] ?? null;
        [$dari, $sampai] = $semester !== null ? RekapService::periode($semester, $request->string('dari'), $request->string('sampai')) : [today(), today()];
        return [
            'semesterList' => $semesterList,
            'semester'     => $semester,
            'pilihanList'  => $pilihanList,
            'pilihan'      => $pilihan,
            'kelas'        => $pilihan !== null ? Kelas::find((int) $pilihan['kelas_id']) : null,
            'guruId'       => $guruId,
            'dari'         => $dari,
            'sampai'       => $sampai,
            'kertas'       => PdfService::kertas($request->string('kertas')),
            'orientasi'    => PdfService::orientasi($request->string('orientasi'), 'portrait'),
        ];
    }

    private function dataMapel(array $f): array
    {
        return RekapService::perMapel($f['kelas'], $f['semester'], (int) $f['pilihan']['mapel_id'], $f['guruId'], $f['dari'], $f['sampai']);
    }

    private function pastikanAdminAtauGuru(): void
    {
        if (!Auth::isAdmin() && Auth::guruId() === null) {
            throw new HttpException(403, 'Rekap hanya untuk Admin, Wali Kelas, dan Guru Mapel.');
        }
    }

    /**
     * Semester aktif/arsip yang punya data untuk pengguna ini (terbaru dulu).
     *
     * @param 'wali'|'mapel' $untuk
     */
    private function semesterTersedia(string $untuk): array
    {
        $semua = array_values(array_filter(Semester::all(), static fn ($s) => $s['status'] !== 'draft'));
        if (Auth::isAdmin()) {
            return $semua;
        }
        $sql = $untuk === 'wali'
            ? 'SELECT DISTINCT semester_id FROM kelas WHERE wali_kelas_id = :g'
            : 'SELECT DISTINCT semester_id FROM jadwal WHERE guru_id = :g';
        $ids = array_map('intval', array_column(Database::fetchAll($sql, ['g' => (int) Auth::guruId()]), 'semester_id'));
        return array_values(array_filter($semua, static fn ($s) => in_array((int) $s['id'], $ids, true)));
    }

    private function pilihSemester(Request $request, array $semesterList): ?array
    {
        if ($semesterList === []) {
            return null;
        }
        $id = $request->int('semester');
        foreach ($semesterList as $s) {
            if ((int) $s['id'] === $id) {
                return $s;
            }
        }
        if ($id !== 0) {
            throw new HttpException(403, 'Semester tidak tersedia.');
        }
        foreach ($semesterList as $s) {
            if ($s['status'] === 'aktif') {
                return $s;
            }
        }
        return $semesterList[0];
    }

    private function kelasTersedia(int $semesterId): array
    {
        $kelas = Kelas::bySemester($semesterId);
        if (Auth::isAdmin()) {
            return $kelas;
        }
        $guruId = (int) Auth::guruId();
        return array_values(array_filter($kelas, static fn ($k) => (int) $k['wali_kelas_id'] === $guruId));
    }
}
