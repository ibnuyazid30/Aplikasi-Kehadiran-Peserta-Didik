<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\SesiKehadiran;
use App\Services\KehadiranService;

/**
 * Modul Sekretaris Kelas (bagian 10): hanya kelas sendiri dan hanya hari ini.
 * NIS/NISN teman tidak ditampilkan.
 */
final class SekretarisController extends KehadiranBaseController
{
    public function index(Request $request): Response
    {
        $kelas = $this->kelas();
        $tanggal = today();
        $sesi = SesiKehadiran::perKelasTanggal((int) $kelas['id'], $tanggal);
        $jam = [];
        foreach (KehadiranService::jadwalKelasHari($kelas, $tanggal) as $jamKe => $j) {
            $s = $sesi['per_jam-' . $jamKe] ?? null;
            $jam[$jamKe] = [
                'jadwal'   => $j,
                'sesi'     => $s,
                'readOnly' => KehadiranService::alasanReadOnly('sekretaris', 'per_jam', $tanggal, $s, $j),
            ];
        }
        $harian = $sesi['harian-0'] ?? null;
        $alasanTanggal = KehadiranService::alasanTanggalDitolak($kelas, $tanggal);
        return $this->view('sekretaris/index', [
            'title'          => 'Kehadiran Hari Ini',
            'kelas'          => $kelas,
            'tanggal'        => $tanggal,
            'alasanTanggal'  => $alasanTanggal,
            'ringkasan'      => $alasanTanggal === null
                ? KehadiranService::ringkasanKelas($kelas, $tanggal, now()->format('H:i:s'))
                : null,
            'harian'         => $harian,
            'harianReadOnly' => KehadiranService::alasanReadOnly('sekretaris', 'harian', $tanggal, $harian, null),
            'jam'            => $jam,
        ]);
    }

    public function harian(Request $request): Response
    {
        $kelas = $this->kelas();
        return $this->tampilkanForm($kelas, today(), 'harian', 0, 'sekretaris', [
            'judul'     => 'Kehadiran Harian ' . $kelas['nama'],
            'subjudul'  => e(tanggal_indo(today(), true)) . ' &middot; Sekretaris Kelas',
            'aksi'      => url('/sekretaris/harian'),
            'kembali'   => url('/sekretaris'),
            'tampilNis' => false,
        ]);
    }

    public function simpanHarian(Request $request): Response
    {
        $this->pastikanHariIni($request);
        return $this->prosesSimpan($request, $this->kelas(), 'harian', 0, 'sekretaris', url('/sekretaris/harian'), url('/sekretaris'));
    }

    public function perJam(Request $request, string $jam): Response
    {
        $kelas = $this->kelas();
        $jamKe = (int) $jam;
        $jadwal = KehadiranService::jadwalKelasHari($kelas, today())[$jamKe] ?? null;
        $sub = e(tanggal_indo(today(), true)) . ' &middot; Jam ke-' . $jamKe;
        if ($jadwal !== null) {
            $sub .= ' (' . e(substr($jadwal['jam_mulai'], 0, 5) . '–' . substr($jadwal['jam_selesai'], 0, 5)) . ') &middot; ' . e($jadwal['mapel']);
        }
        return $this->tampilkanForm($kelas, today(), 'per_jam', $jamKe, 'sekretaris', [
            'judul'     => 'Kehadiran Per Jam ' . $kelas['nama'],
            'subjudul'  => $sub,
            'aksi'      => url('/sekretaris/jam/' . $jamKe),
            'kembali'   => url('/sekretaris'),
            'tampilNis' => false,
        ]);
    }

    public function simpanPerJam(Request $request, string $jam): Response
    {
        $this->pastikanHariIni($request);
        return $this->prosesSimpan($request, $this->kelas(), 'per_jam', (int) $jam, 'sekretaris', url('/sekretaris/jam/' . (int) $jam), url('/sekretaris'));
    }

    private function kelas(): array
    {
        return Auth::kelasSekretaris() ?? throw new HttpException(403, 'Anda bukan sekretaris kelas di semester aktif.');
    }

    /**
     * Sekretaris hanya hari ini; tanggal dari form harus hari ini (mis. form dibuka sebelum tengah malam).
     */
    private function pastikanHariIni(Request $request): void
    {
        if ($request->string('tanggal') !== today()) {
            throw new HttpException(403, 'Sekretaris hanya bisa mengisi kehadiran hari ini. Muat ulang halaman.');
        }
    }
}
