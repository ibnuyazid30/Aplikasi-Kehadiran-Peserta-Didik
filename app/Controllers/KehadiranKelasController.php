<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Semester;
use App\Models\SesiKehadiran;
use App\Services\KehadiranService;
use DateTimeImmutable;
use RuntimeException;

/**
 * Data & input kehadiran satu kelas oleh Wali Kelas (kelas yang diampu) atau
 * Admin (menu Koreksi Kehadiran). Kepemilikan dicek oleh middleware akses:wali_kelas.
 */
final class KehadiranKelasController extends KehadiranBaseController
{
    /**
     * Halaman "Data Kehadiran" per tanggal: sesi harian + semua jam terjadwal.
     */
    public function index(Request $request, string $kelas): Response
    {
        $kelas = $this->kelasAtau404((int) $kelas);
        $tanggal = $this->tanggal($request);
        $semester = Semester::find((int) $kelas['semester_id']);
        if ($request->string('tanggal') === '' && $semester !== null && $semester['status'] !== 'aktif') {
            // Kelas semester lain: tampilkan hari terakhir semester tersebut.
            $tanggal = min($semester['tgl_selesai'], today());
        }
        $sesi = SesiKehadiran::perKelasTanggal((int) $kelas['id'], $tanggal);
        $jadwal = KehadiranService::jadwalKelasHari($kelas, $tanggal);

        // Sesi per jam yang tidak punya slot jadwal lagi tetap ditampilkan.
        $jam = [];
        foreach ($jadwal as $jamKe => $j) {
            $jam[$jamKe] = ['jadwal' => $j, 'sesi' => $sesi['per_jam-' . $jamKe] ?? null];
        }
        foreach ($sesi as $key => $s) {
            if ($s['jenis'] === 'per_jam' && !isset($jam[(int) $s['jam_ke']])) {
                $jam[(int) $s['jam_ke']] = ['jadwal' => null, 'sesi' => $s];
            }
        }
        ksort($jam);

        $d = new DateTimeImmutable($tanggal);
        return $this->view('kehadiran/kelas', [
            'title'         => 'Data Kehadiran ' . $kelas['nama'],
            'kelas'         => $kelas,
            'semester'      => $semester,
            'tanggal'       => $tanggal,
            'sebelum'       => $d->modify('-1 day')->format('Y-m-d'),
            'sesudah'       => $d->modify('+1 day')->format('Y-m-d'),
            'alasanTanggal' => KehadiranService::alasanTanggalDitolak($kelas, $tanggal),
            'harian'        => $sesi['harian-0'] ?? null,
            'jam'           => $jam,
            'jumlahSiswa'   => count(KehadiranService::siswaKelas((int) $kelas['id'])),
            'peran'         => $this->peran(),
            'kembali'       => Auth::isAdmin() ? url('/admin/koreksi') : url('/'),
        ]);
    }

    public function harian(Request $request, string $kelas): Response
    {
        $kelas = $this->kelasAtau404((int) $kelas);
        $tanggal = $this->tanggal($request);
        return $this->tampilkanForm($kelas, $tanggal, 'harian', 0, $this->peran(), [
            'judul'       => 'Kehadiran Harian ' . $kelas['nama'],
            'subjudul'    => e(tanggal_indo($tanggal, true)) . ' &middot; Diisi sebagai ' . e(label_peran($this->peran())),
            'aksi'        => url('/kelas/' . (int) $kelas['id'] . '/kehadiran/harian'),
            'kembali'     => $this->urlData($kelas, $tanggal),
            'tanggalForm' => ['path' => '/kelas/' . (int) $kelas['id'] . '/kehadiran/harian'],
        ]);
    }

    public function simpanHarian(Request $request, string $kelas): Response
    {
        $kelas = $this->kelasAtau404((int) $kelas);
        $tanggal = $this->tanggal($request);
        return $this->prosesSimpan(
            $request,
            $kelas,
            'harian',
            0,
            $this->peran(),
            url('/kelas/' . (int) $kelas['id'] . '/kehadiran/harian', ['tanggal' => $tanggal]),
            $this->urlData($kelas, $tanggal)
        );
    }

    public function perJam(Request $request, string $kelas, string $jam): Response
    {
        $kelas = $this->kelasAtau404((int) $kelas);
        $tanggal = $this->tanggal($request);
        $jamKe = (int) $jam;
        $jadwal = KehadiranService::jadwalKelasHari($kelas, $tanggal)[$jamKe] ?? null;
        $sub = e(tanggal_indo($tanggal, true)) . ' &middot; Jam ke-' . $jamKe;
        if ($jadwal !== null) {
            $sub .= ' (' . e(substr($jadwal['jam_mulai'], 0, 5) . '–' . substr($jadwal['jam_selesai'], 0, 5)) . ') &middot; '
                . e($jadwal['mapel']) . ' &middot; ' . e($jadwal['guru']);
        }
        return $this->tampilkanForm($kelas, $tanggal, 'per_jam', $jamKe, $this->peran(), [
            'judul'    => 'Kehadiran Per Jam ' . $kelas['nama'],
            'subjudul' => $sub . ' &middot; Diisi sebagai ' . e(label_peran($this->peran())),
            'aksi'     => url('/kelas/' . (int) $kelas['id'] . '/kehadiran/jam/' . $jamKe),
            'kembali'  => $this->urlData($kelas, $tanggal),
        ]);
    }

    public function simpanPerJam(Request $request, string $kelas, string $jam): Response
    {
        $kelas = $this->kelasAtau404((int) $kelas);
        $tanggal = $this->tanggal($request);
        return $this->prosesSimpan(
            $request,
            $kelas,
            'per_jam',
            (int) $jam,
            $this->peran(),
            url('/kelas/' . (int) $kelas['id'] . '/kehadiran/jam/' . (int) $jam, ['tanggal' => $tanggal]),
            $this->urlData($kelas, $tanggal)
        );
    }

    /**
     * Verifikasi input Sekretaris (data tidak berubah).
     */
    public function verifikasi(Request $request, string $kelas, string $sesi): Response
    {
        $kelas = $this->kelasAtau404((int) $kelas);
        $data = SesiKehadiran::find((int) $sesi) ?? throw new HttpException(404, 'Sesi tidak ditemukan.');
        try {
            KehadiranService::verifikasi($data, $kelas);
            Session::alert('success', 'Input Sekretaris ' . ($data['jenis'] === 'harian' ? 'harian' : 'jam ke-' . (int) $data['jam_ke']) . ' sudah diverifikasi.');
        } catch (RuntimeException $e) {
            Session::alert('danger', $e->getMessage());
        }
        return Response::redirect($this->urlData($kelas, $data['tanggal']));
    }

    private function peran(): string
    {
        return Auth::isAdmin() ? 'admin' : 'wali_kelas';
    }

    private function urlData(array $kelas, string $tanggal): string
    {
        return url('/kelas/' . (int) $kelas['id'] . '/kehadiran', ['tanggal' => $tanggal]);
    }
}
