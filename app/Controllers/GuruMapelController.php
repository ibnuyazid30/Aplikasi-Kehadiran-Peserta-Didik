<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\Pengaturan;
use App\Models\Semester;
use App\Models\SesiKehadiran;
use App\Services\KehadiranService;
use DateTimeImmutable;

/**
 * Modul Guru Mapel (bagian 9): Jadwal Hari Ini, input per jam, riwayat input.
 * Kepemilikan slot {jadwal} dicek oleh middleware akses:guru_mapel.
 */
final class GuruMapelController extends KehadiranBaseController
{
    /**
     * "Jadwal Hari Ini" dengan pemilih tanggal dalam batas edit.
     */
    public function index(Request $request): Response
    {
        $semester = Semester::aktif() ?? throw new HttpException(403, 'Belum ada semester aktif.');
        $batas = Pengaturan::int('batas_edit_hari', 3);
        $minTanggal = (new DateTimeImmutable(today()))->modify('-' . $batas . ' day')->format('Y-m-d');
        $tanggal = $this->tanggal($request);
        $pesanTanggal = null;
        if ($tanggal > today()) {
            $pesanTanggal = 'Tidak bisa memilih tanggal di masa depan.';
            $tanggal = today();
        } elseif ($tanggal < $minTanggal) {
            $pesanTanggal = 'Tanggal melewati batas pengisian/edit (' . $batas . ' hari). Ditampilkan hari ini.';
            $tanggal = today();
        }

        $slot = [];
        foreach (KehadiranService::jadwalGuruHari((int) Auth::guruId(), (int) $semester['id'], $tanggal) as $j) {
            $sesi = SesiKehadiran::cari((int) $j['kelas_id'], $tanggal, 'per_jam', (int) $j['jam_ke']);
            $slot[] = ['jadwal' => $j, 'sesi' => $sesi, 'status' => self::statusSlot($sesi)];
        }

        return $this->view('guru/jadwal', [
            'title'         => 'Jadwal Mengajar',
            'semester'      => $semester,
            'tanggal'       => $tanggal,
            'minTanggal'    => $minTanggal,
            'batas'         => $batas,
            'pesanTanggal'  => $pesanTanggal,
            'alasanTanggal' => KehadiranService::alasanTanggalDitolak(['semester_id' => $semester['id']], $tanggal),
            'slot'          => $slot,
        ]);
    }

    public function isi(Request $request, string $jadwal): Response
    {
        [$jadwal, $kelas, $tanggal] = $this->konteks($request, (int) $jadwal);
        $sub = e(tanggal_indo($tanggal, true)) . ' &middot; Jam ke-' . (int) $jadwal['jam_ke']
            . ' (' . e(substr($jadwal['jam_mulai'], 0, 5) . '–' . substr($jadwal['jam_selesai'], 0, 5)) . ') &middot; ' . e($jadwal['mapel']);
        return $this->tampilkanForm($kelas, $tanggal, 'per_jam', (int) $jadwal['jam_ke'], 'guru_mapel', [
            'judul'    => 'Kehadiran ' . $kelas['nama'],
            'subjudul' => $sub,
            'aksi'     => url('/mengajar/jadwal/' . (int) $jadwal['id']),
            'kembali'  => url('/mengajar', ['tanggal' => $tanggal]),
        ]);
    }

    public function simpanIsi(Request $request, string $jadwal): Response
    {
        [$jadwal, $kelas, $tanggal] = $this->konteks($request, (int) $jadwal);
        return $this->prosesSimpan(
            $request,
            $kelas,
            'per_jam',
            (int) $jadwal['jam_ke'],
            'guru_mapel',
            url('/mengajar/jadwal/' . (int) $jadwal['id'], ['tanggal' => $tanggal]),
            url('/mengajar', ['tanggal' => $tanggal])
        );
    }

    /**
     * Riwayat sesi yang diisi guru ini di semester aktif.
     */
    public function riwayat(Request $request): Response
    {
        $semester = Semester::aktif() ?? throw new HttpException(403, 'Belum ada semester aktif.');
        $userId = (int) Auth::id();
        $paginator = Paginator::dari($request, SesiKehadiran::jumlahRiwayatPengisi($userId, (int) $semester['id']), 25);
        $batas = Pengaturan::int('batas_edit_hari', 3);
        return $this->view('guru/riwayat', [
            'title'     => 'Riwayat Input',
            'semester'  => $semester,
            'riwayat'   => SesiKehadiran::riwayatPengisi($userId, (int) $semester['id'], $paginator->perPage, $paginator->offset()),
            'paginator' => $paginator,
            'batas'     => $batas,
        ]);
    }

    /**
     * Status slot untuk dashboard guru.
     */
    public static function statusSlot(?array $sesi): string
    {
        if ($sesi === null) {
            return 'Belum diisi';
        }
        return match ($sesi['peran_pengisi']) {
            'sekretaris' => 'Diisi Sekretaris',
            'guru_mapel' => 'Sudah diisi Guru',
            'wali_kelas' => 'Dikoreksi Wali Kelas',
            'admin'      => 'Dikoreksi Admin',
            default      => 'Diisi',
        };
    }

    // -----------------------------------------------------------------

    /**
     * Jadwal, kelas, dan tanggal yang valid untuk slot ini.
     *
     * @return array{0: array, 1: array, 2: string}
     */
    private function konteks(Request $request, int $jadwalId): array
    {
        $jadwal = Jadwal::find($jadwalId) ?? throw new HttpException(404, 'Jadwal tidak ditemukan.');
        if ((int) $jadwal['semester_id'] !== (int) Semester::aktifId()) {
            throw new HttpException(403, 'Jadwal ini bukan jadwal semester aktif.');
        }
        $tanggal = $this->tanggal($request);
        if (KehadiranService::hari($tanggal) !== (int) $jadwal['hari']) {
            throw new HttpException(404, 'Tidak ada jadwal ini pada ' . tanggal_indo($tanggal, true) . '.');
        }
        $kelas = Kelas::find((int) $jadwal['kelas_id']) ?? throw new HttpException(404, 'Kelas tidak ditemukan.');
        $lengkap = KehadiranService::jadwalKelasHari($kelas, $tanggal)[(int) $jadwal['jam_ke']] ?? null;
        if ($lengkap === null || (int) $lengkap['id'] !== (int) $jadwal['id']) {
            throw new HttpException(404, 'Jadwal tidak ditemukan.');
        }
        return [$lengkap, $kelas, $tanggal];
    }
}
