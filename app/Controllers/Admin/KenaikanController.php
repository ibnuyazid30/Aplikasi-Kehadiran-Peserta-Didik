<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\KenaikanDraft;
use App\Models\Semester;
use App\Services\KenaikanKelasService;
use App\Services\SemesterService;
use RuntimeException;

/**
 * Wizard langkah 4: kenaikan kelas (hanya saat ganti tahun ajaran).
 */
final class KenaikanController extends AdminController
{
    public function index(Request $request, string $semester): Response
    {
        [$baru, $sumber] = $this->konteks((int) $semester);
        return $this->view('admin/kenaikan/index', [
            'title'      => 'Kenaikan Kelas',
            'baru'       => $baru,
            'sumber'     => $sumber,
            'kelasAsal'  => KenaikanKelasService::daftarKelasAsal($baru, $sumber),
            'kelasBaru'  => Kelas::bySemester((int) $baru['id']),
            'tanpa'      => KenaikanDraft::jumlahTanpaTujuan((int) $baru['id']),
            'guru'       => Guru::aktif(),
        ]);
    }

    public function simpan(Request $request, string $semester): Response
    {
        [$baru] = $this->konteks((int) $semester);
        try {
            KenaikanKelasService::simpanPerKelas($baru, $request->array('tujuan'));
            Session::alert('success', 'Draft kenaikan kelas disimpan.');
        } catch (RuntimeException $e) {
            Session::alert('danger', $e->getMessage());
        }
        return redirect('/admin/semester/' . (int) $baru['id'] . '/kenaikan');
    }

    public function perSiswa(Request $request, string $semester, string $asal): Response
    {
        [$baru, $sumber] = $this->konteks((int) $semester);
        $kelasAsal = $this->kelasAsal($sumber, (int) $asal);
        $kelasAsalInfo = null;
        foreach (KenaikanKelasService::daftarKelasAsal($baru, $sumber) as $k) {
            if ((int) $k['id'] === (int) $kelasAsal['id']) {
                $kelasAsalInfo = $k;
            }
        }
        return $this->view('admin/kenaikan/per_siswa', [
            'title'     => 'Atur per Siswa - ' . $kelasAsal['nama'],
            'baru'      => $baru,
            'sumber'    => $sumber,
            'kelasAsal' => $kelasAsalInfo ?? $kelasAsal,
            'draft'     => KenaikanDraft::bySemester((int) $baru['id'], (int) $kelasAsal['id']),
            'kelasBaru' => Kelas::bySemester((int) $baru['id']),
        ]);
    }

    public function simpanPerSiswa(Request $request, string $semester, string $asal): Response
    {
        [$baru, $sumber] = $this->konteks((int) $semester);
        $kelasAsal = $this->kelasAsal($sumber, (int) $asal);
        try {
            KenaikanKelasService::simpanPerSiswa($baru, $kelasAsal, $request->array('tujuan'));
            Session::alert('success', 'Tujuan per siswa kelas ' . $kelasAsal['nama'] . ' disimpan.');
        } catch (RuntimeException $e) {
            Session::alert('danger', $e->getMessage());
            return redirect('/admin/semester/' . (int) $baru['id'] . '/kenaikan/kelas/' . (int) $kelasAsal['id']);
        }
        return redirect('/admin/semester/' . (int) $baru['id'] . '/kenaikan');
    }

    public function ringkasan(Request $request, string $semester): Response
    {
        [$baru, $sumber] = $this->konteks((int) $semester);
        return $this->view('admin/kenaikan/ringkasan', [
            'title'      => 'Ringkasan Kenaikan Kelas',
            'baru'       => $baru,
            'sumber'     => $sumber,
            'ringkasan'  => KenaikanKelasService::ringkasan($baru),
            'waktuProses' => KenaikanKelasService::waktuProses((int) $baru['id']),
            'terbaru'    => KenaikanKelasService::sudahDiprosesTerbaru((int) $baru['id']),
        ]);
    }

    public function proses(Request $request, string $semester): Response
    {
        [$baru, $sumber] = $this->konteks((int) $semester);
        try {
            $hasil = KenaikanKelasService::proses($baru, $sumber);
            Session::alert('success', sprintf(
                'Kenaikan kelas diproses: %d naik kelas, %d tinggal kelas, %d lulus, %d pindah, %d keluar.',
                $hasil['naik'], $hasil['tinggal'], $hasil['lulus'], $hasil['pindah'], $hasil['keluar']
            ));
            return redirect('/admin/semester/' . (int) $baru['id'] . '/wizard');
        } catch (RuntimeException $e) {
            Session::alert('danger', 'Kenaikan kelas gagal diproses: ' . $e->getMessage());
            return redirect('/admin/semester/' . (int) $baru['id'] . '/kenaikan/ringkasan');
        }
    }

    /**
     * @return array{0:array, 1:array} [semester baru, semester sumber]
     */
    private function konteks(int $semesterId): array
    {
        $baru = $this->semesterAtau404($semesterId);
        $sumber = Semester::sebelum($baru);
        if (!SemesterService::gantiTahunAjaran($baru, $sumber)) {
            throw new HttpException(404, 'Kenaikan kelas hanya dilakukan saat ganti tahun ajaran.');
        }
        if ($baru['status'] !== 'draft') {
            throw new HttpException(403, 'Kenaikan kelas hanya bisa diatur saat semester baru masih Draft.');
        }
        KenaikanKelasService::sinkronkan($baru, $sumber);
        return [$baru, $sumber];
    }

    private function kelasAsal(array $sumber, int $id): array
    {
        $kelas = Kelas::find($id);
        if ($kelas === null || (int) $kelas['semester_id'] !== (int) $sumber['id']) {
            throw new HttpException(404, 'Kelas asal tidak ditemukan.');
        }
        return $kelas;
    }
}
