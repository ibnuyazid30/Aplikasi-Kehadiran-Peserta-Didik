<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Kelas;
use App\Services\KehadiranService;
use RuntimeException;

/**
 * Dasar controller input kehadiran (Wali Kelas, Admin, Guru Mapel, Sekretaris).
 */
abstract class KehadiranBaseController extends Controller
{
    /**
     * Tanggal dari ?tanggal= / field tanggal (bawaan hari ini).
     */
    protected function tanggal(Request $request): string
    {
        $t = $request->string('tanggal');
        return KehadiranService::tanggalValid($t) ? $t : today();
    }

    protected function kelasAtau404(int $id): array
    {
        return Kelas::find($id) ?? throw new HttpException(404, 'Kelas tidak ditemukan.');
    }

    /**
     * Menampilkan form harian / per jam.
     *
     * @param array $opsi judul, subjudul, aksi, kembali, tampilNis, tanggalForm, maksTanggal,
     *                    salin (['jam_ke' => n, 'catatan' => [..]] data awal disalin dari jam lain), pesanSalin
     */
    protected function tampilkanForm(array $kelas, string $tanggal, string $jenis, int $jamKe, string $peran, array $opsi): Response
    {
        $alasanTanggal = KehadiranService::alasanTanggalDitolak($kelas, $tanggal);
        $jadwal = $jenis === 'per_jam' ? (KehadiranService::jadwalKelasHari($kelas, $tanggal)[$jamKe] ?? null) : null;
        $data = KehadiranService::dataForm($kelas, $tanggal, $jenis, $jamKe);
        $readOnly = $alasanTanggal ?? KehadiranService::alasanReadOnly($peran, $jenis, $tanggal, $data['sesi'], $jadwal);
        $salinDari = null;
        if ($readOnly === null && isset($opsi['salin'])) {
            $data['catatan'] = $opsi['salin']['catatan'];
            $data['sumber'] = 'salin';
            $salinDari = (int) $opsi['salin']['jam_ke'];
        }

        return $this->view('kehadiran/form', [
            'title'       => $opsi['judul'],
            'judul'       => $opsi['judul'],
            'subjudul'    => $opsi['subjudul'],
            'jenis'       => $jenis,
            'tanggal'     => $tanggal,
            'siswa'       => KehadiranService::siswaKelas((int) $kelas['id']),
            'catatan'     => $data['catatan'],
            'sumber'      => $data['sumber'],
            'sesi'        => $data['sesi'],
            'readOnly'    => $readOnly,
            'aksi'        => $opsi['aksi'],
            'kembali'     => $opsi['kembali'],
            'tampilNis'   => $opsi['tampilNis'] ?? true,
            'tanggalForm' => $opsi['tanggalForm'] ?? null,
            'maksTanggal' => $opsi['maksTanggal'] ?? today(),
            'salinDari'   => $salinDari,
            'pesanSalin'  => $opsi['pesanSalin'] ?? null,
        ]);
    }

    /**
     * Menyimpan form lalu kembali ke halaman form (gagal) atau tujuan (berhasil).
     */
    protected function prosesSimpan(Request $request, array $kelas, string $jenis, int $jamKe, string $peran, string $formUrl, string $tujuanUrl): Response
    {
        // Tanggal dari form wajib valid (tidak diganti otomatis ke hari ini).
        $tanggal = $request->string('tanggal');
        if (!KehadiranService::tanggalValid($tanggal)) {
            Session::alert('danger', 'Kehadiran belum tersimpan: tanggal tidak valid.');
            return Response::redirect($formUrl);
        }
        $semuaHadir = $request->string('semua_hadir') === '1';
        $status = $semuaHadir ? [] : $request->array('status');
        $keterangan = $semuaHadir ? [] : $request->array('keterangan');
        try {
            $hasil = KehadiranService::simpan($kelas, $tanggal, $jenis, $jamKe, $peran, $status, $keterangan);
        } catch (RuntimeException $e) { // termasuk HttpException (403 alasan tanggal / hak isi)
            Session::alert('danger', 'Kehadiran belum tersimpan: ' . $e->getMessage());
            return Response::redirect($formUrl);
        }
        Session::alert('success', sprintf(
            'Kehadiran %s %s tanggal %s disimpan: %s.',
            $jenis === 'harian' ? 'harian' : 'jam ke-' . $jamKe,
            $kelas['nama'],
            tanggal_indo($tanggal),
            $hasil['tidak_hadir'] === 0 ? 'semua hadir' : $hasil['tidak_hadir'] . ' siswa tidak hadir'
        ));
        return Response::redirect($tujuanUrl);
    }
}
