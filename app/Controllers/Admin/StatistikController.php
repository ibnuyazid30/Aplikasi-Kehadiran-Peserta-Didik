<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\HttpException;
use App\Core\Logger;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Models\Siswa;
use App\Services\PdfService;
use App\Services\StatistikService;
use Throwable;

/**
 * Menu Statistik (Admin, bagian 7): tab Keaktifan Pengisian & Rekap Absensi,
 * endpoint JSON grafik, ekspor CSV per tabel, dan PDF Laporan Statistik.
 */
final class StatistikController extends Controller
{
    /** Gambar grafik yang diterima untuk PDF (nama => judul). */
    public const GRAFIK = [
        'peringkat'      => 'Peringkat Keaktifan Pengisian per Kelas',
        'tren_pengisian' => 'Tren Pengisian per Minggu',
        'kehadiran'      => 'Perbandingan Kehadiran per Kelas',
        'tren_kehadiran' => 'Tren Kehadiran',
        'komposisi'      => 'Komposisi Status Ketidakhadiran',
    ];

    public const MAKS_GAMBAR_BYTE = 1572864; // 1,5 MB
    public const MAKS_GAMBAR = 8;

    public const TABEL_CSV = [
        'peringkat_kelas' => 'Peringkat keaktifan kelas',
        'guru'            => 'Keaktifan guru mapel',
        'tren_pengisian'  => 'Tren pengisian per minggu',
        'belum_diisi'     => 'Sesi belum diisi',
        'kehadiran_kelas' => 'Kehadiran per kelas',
        'tingkat'         => 'Kehadiran per tingkat',
        'tren_kehadiran'  => 'Tren kehadiran',
        'pola_hari'       => 'Pola hari',
        'pola_jam'        => 'Pola jam',
        'alpa'            => 'Alpa terbanyak',
        'cabut'           => 'Cabut terbanyak',
    ];

    public function index(Request $request): Response
    {
        $f = $this->filter($request);
        if ($f === null) {
            return $this->view('admin/belum_ada_semester', ['title' => 'Statistik']);
        }
        $tab = $request->string('tab') === 'absensi' ? 'absensi' : 'keaktifan';
        $jenis = $request->string('jenis_belum');
        $guru = $request->int('guru');
        $hitung = StatistikService::belumDiisi($f, $jenis, $guru, 0);
        $paginator = Paginator::dari($request, $hitung['total'], 50);
        $belum = StatistikService::belumDiisi($f, $jenis, $guru, $paginator->perPage, $paginator->offset());
        return $this->view('admin/statistik/index', [
            'title'      => 'Statistik',
            'f'          => $f,
            'query'      => StatistikService::query($f),
            'tab'        => $tab,
            'keaktifan'  => StatistikService::keaktifan($f),
            'absensi'    => StatistikService::absensi($f),
            'belum'      => $belum['baris'],
            'paginator'  => $paginator,
            'jenisBelum' => $jenis,
            'guruBelum'  => $guru,
            'guruList'   => StatistikService::guruSemester((int) $f['semester']['id']),
            'scripts'    => ['vendor/chartjs/chart.umd.min.js', 'js/statistik.js'],
        ]);
    }

    /**
     * Data grafik (JSON). Tetap melewati middleware login + peran Admin.
     */
    public function data(Request $request): Response
    {
        $f = $this->filter($request) ?? throw new HttpException(404, 'Belum ada semester.');
        return match ($request->string('jenis')) {
            'keaktifan' => $this->json(self::ringkasKeaktifan(StatistikService::keaktifan($f))),
            'absensi'   => $this->json(self::ringkasAbsensi(StatistikService::absensi($f))),
            'tren_kehadiran' => $this->json(StatistikService::trenKehadiran($f, $request->string('periode', 'minggu'))),
            default     => $this->json(['error' => 'Jenis data tidak dikenal.'], 400),
        };
    }

    public function csv(Request $request): Response
    {
        $f = $this->filter($request) ?? throw new HttpException(404, 'Belum ada semester.');
        $tabel = $request->string('tabel');
        if (!isset(self::TABEL_CSV[$tabel])) {
            throw new HttpException(404, 'Tabel tidak dikenal.');
        }
        [$header, $rows] = $this->tabelCsv($f, $tabel, $request);
        $nama = 'statistik_' . $tabel . '_' . $f['dari'] . '_' . $f['sampai'] . '.csv';
        return Response::download(self::buatCsv($header, $rows), $nama, 'text/csv; charset=UTF-8');
    }

    /**
     * PDF Laporan Statistik. Gambar grafik (PNG base64 dari canvas) dikirim lewat POST + CSRF.
     */
    public function pdf(Request $request): Response
    {
        $f = $this->filter($request) ?? throw new HttpException(404, 'Belum ada semester.');
        $grafik = [];
        $file = [];
        try {
            $masuk = $request->array('grafik');
            if (count($masuk) > self::MAKS_GAMBAR) {
                throw new HttpException(422, 'Terlalu banyak gambar grafik.');
            }
            foreach (self::GRAFIK as $nama => $judul) {
                $data = (string) ($masuk[$nama] ?? '');
                if ($data === '') {
                    continue;
                }
                $path = self::simpanGambar($data);
                $file[] = $path;
                $grafik[$nama] = ['judul' => $judul, 'src' => 'data:image/png;base64,' . base64_encode((string) file_get_contents($path))];
            }
            $keaktifan = StatistikService::keaktifan($f);
            $absensi = StatistikService::absensi($f);
            return PdfService::unduh('pdf/statistik', [
                'judul'     => 'LAPORAN STATISTIK KEHADIRAN',
                'filter'    => StatistikService::labelFilter($f),
                'keaktifan' => $keaktifan,
                'absensi'   => $absensi,
                'grafik'    => $grafik,
            ], 'laporan_statistik_' . $f['dari'] . '_' . $f['sampai'] . '.pdf', PdfService::kertas($request->string('kertas')), PdfService::orientasi($request->string('orientasi')));
        } catch (HttpException $e) {
            throw $e;
        } catch (Throwable $e) {
            Logger::exception($e);
            throw new HttpException(500, 'Laporan gagal dibuat.');
        } finally {
            foreach ($file as $path) {
                @unlink($path);
            }
        }
    }

    /**
     * Riwayat ketidakhadiran satu siswa (dari "Siswa Perlu Perhatian").
     */
    public function siswa(Request $request, string $id): Response
    {
        $f = $this->filter($request) ?? throw new HttpException(404, 'Belum ada semester.');
        $siswa = Siswa::find((int) $id) ?? throw new HttpException(404, 'Siswa tidak ditemukan.');
        return $this->view('admin/statistik/siswa', [
            'title'   => 'Riwayat ' . $siswa['nama'],
            'siswa'   => $siswa,
            'f'       => $f,
            'riwayat' => StatistikService::riwayatSiswa((int) $siswa['id'], $f),
            'kelas'   => \App\Models\AnggotaKelas::kelasSiswa((int) $f['semester']['id'], (int) $siswa['id']),
            'kembali' => ['Kembali ke Statistik', url('/admin/statistik', StatistikService::query($f) + ['tab' => 'absensi'])],
        ]);
    }

    // -----------------------------------------------------------------

    private function filter(Request $request): ?array
    {
        return StatistikService::filter(
            $request->int('semester'),
            $request->string('dari'),
            $request->string('sampai'),
            $request->int('tingkat'),
            $request->int('kelas')
        );
    }

    /**
     * Data grafik yang dikirim ke browser (seperlunya).
     */
    private static function ringkasKeaktifan(array $k): array
    {
        return [
            'kelas' => array_map(static fn ($r) => [
                'nama' => $r['nama'], 'persen' => $r['persen'], 'persen_jam' => $r['persen_jam'],
                'persen_harian' => $r['persen_harian'], 'label' => $r['label'],
            ], $k['kelas']),
            'tren'   => $k['tren'],
            'ambang' => $k['ambang'],
        ];
    }

    private static function ringkasAbsensi(array $a): array
    {
        return [
            'kelas'     => array_map(static fn ($r) => ['nama' => $r['nama'], 'persen' => $r['persen']], $a['kelas']),
            'tingkat'   => array_map(static fn ($r) => ['label' => $r['label'], 'persen' => $r['persen']], $a['tingkat']),
            'komposisi' => $a['komposisi'],
            'pola_hari' => $a['pola_hari'],
            'pola_jam'  => $a['pola_jam'],
        ];
    }

    /**
     * @return array{0:list<string>, 1:list<list<string|int|float|null>>}
     */
    private function tabelCsv(array $f, string $tabel, Request $request): array
    {
        $p = static fn (?float $v) => $v === null ? '' : number_format($v, 1, ',', '');
        switch ($tabel) {
            case 'peringkat_kelas':
                return [
                    ['Peringkat', 'Kelas', 'Wali Kelas', '% Jam Terisi', '% Harian Terisi', '% Gabungan', '% Tepat Waktu',
                        '% Guru Mapel', '% Sekretaris', '% Wali Kelas/Admin', 'Sesi Belum Diisi', 'Label'],
                    array_map(static fn ($r) => [$r['peringkat'], $r['nama'], $r['wali'], $p($r['persen_jam']), $p($r['persen_harian']),
                        $p($r['persen']), $p($r['persen_tepat']), $p($r['komposisi']['guru']), $p($r['komposisi']['sekretaris']),
                        $p($r['komposisi']['wali']), $r['belum'], $r['label']], StatistikService::keaktifan($f)['kelas']),
                ];
            case 'guru':
                return [
                    ['Guru', 'Jam Seharusnya', '% Diisi Sendiri', '% Diambil Alih Sekretaris', '% Dikoreksi Wali/Admin', '% Belum Diisi'],
                    array_map(static fn ($r) => [$r['nama'], $r['seharusnya'], $p($r['sendiri']), $p($r['sekretaris']), $p($r['wali']), $p($r['belum'])],
                        StatistikService::keaktifan($f)['guru']),
                ];
            case 'tren_pengisian':
                return [
                    ['Minggu (Senin)', '% Jam', '% Harian', '% Gabungan'],
                    array_map(static fn ($r) => [$r['minggu'], $p($r['persen_jam']), $p($r['persen_har']), $p($r['persen'])], StatistikService::keaktifan($f)['tren']),
                ];
            case 'belum_diisi':
                $b = StatistikService::belumDiisi($f, $request->string('jenis_belum'), $request->int('guru'), null);
                return [
                    ['Tanggal', 'Kelas', 'Jam Ke', 'Mapel', 'Guru'],
                    array_map(static fn ($r) => [$r['tanggal'], $r['kelas_nama'], $r['jenis'] === 'harian' ? 'Harian' : $r['jam_ke'], $r['mapel'] ?? '-', $r['guru'] ?? '-'], $b['baris']),
                ];
            case 'kehadiran_kelas':
                return [
                    ['Kelas', 'Jumlah Siswa', 'Hari Terisi', '% Kehadiran', 'Hari S', 'Hari I', 'Hari A', 'Hari D', 'Jam C', '% Pengisian', 'Catatan'],
                    array_map(static fn ($r) => [$r['nama'], $r['jumlah_siswa'], $r['hari_terisi'], $p($r['persen']), $r['S'], $r['I'], $r['A'], $r['D'], $r['C'],
                        $p($r['pengisian']), $r['catatan'] ? 'Pengisian < 70%' : ''], StatistikService::absensi($f)['kelas']),
                ];
            case 'tingkat':
                return [
                    ['Tingkat', '% Kehadiran', 'Hari S', 'Hari I', 'Hari A', 'Hari D', 'Jam C'],
                    array_map(static fn ($r) => [$r['label'], $p($r['persen']), $r['S'], $r['I'], $r['A'], $r['D'], $r['C']], StatistikService::absensi($f)['tingkat']),
                ];
            case 'tren_kehadiran':
                return [
                    ['Periode', '% Kehadiran'],
                    array_map(static fn ($r) => [$r['periode'], $p($r['persen'])], StatistikService::trenKehadiran($f, $request->string('periode', 'minggu'))),
                ];
            case 'pola_hari':
                return [
                    ['Hari', '% Tidak Hadir', 'Rata-rata Siswa Tidak Hadir per Hari', 'Jumlah Hari Data'],
                    array_map(static fn ($r) => [$r['label'], $p($r['persen']), $r['rata_rata'] === null ? '' : number_format($r['rata_rata'], 1, ',', ''), $r['hari_data']],
                        StatistikService::absensi($f)['pola_hari']),
                ];
            case 'pola_jam':
                return [
                    ['Jam Ke', 'Jumlah C', 'Jumlah A'],
                    array_map(static fn ($r) => [$r['jam_ke'], $r['C'], $r['A']], StatistikService::absensi($f)['pola_jam']),
                ];
            case 'alpa':
            case 'cabut':
                return [
                    ['Nama', 'Kelas', $tabel === 'alpa' ? 'Jumlah Hari Alpa' : 'Jumlah Jam Cabut'],
                    array_map(static fn ($r) => [$r['nama'], $r['kelas'], $r['jumlah']], StatistikService::absensi($f)[$tabel]),
                ];
        }
        return [[], []];
    }

    private static function buatCsv(array $header, array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $header, ';', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, array_map(static function ($v) {
                $v = (string) $v;
                return preg_match('/^[=+\-@\t]/', $v) ? "'" . $v : $v;
            }, $row), ';', '"', '');
        }
        rewind($out);
        $isi = (string) stream_get_contents($out);
        fclose($out);
        return $isi;
    }

    /**
     * Validasi data URL PNG (MIME dari isi, ukuran) lalu simpan sementara dengan nama acak.
     */
    private static function simpanGambar(string $dataUrl): string
    {
        if (!str_starts_with($dataUrl, 'data:image/png;base64,')) {
            throw new HttpException(422, 'Gambar grafik harus PNG.');
        }
        $b64 = substr($dataUrl, strlen('data:image/png;base64,'));
        if (strlen($b64) > (int) ceil(self::MAKS_GAMBAR_BYTE * 4 / 3) + 4) {
            throw new HttpException(422, 'Ukuran gambar grafik maksimal 1,5 MB.');
        }
        $biner = base64_decode($b64, true);
        if ($biner === false || strlen($biner) > self::MAKS_GAMBAR_BYTE) {
            throw new HttpException(422, 'Gambar grafik tidak valid.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($biner);
        if ($mime !== 'image/png' || @getimagesizefromstring($biner) === false) {
            throw new HttpException(422, 'Gambar grafik harus PNG yang valid.');
        }
        $dir = storage_path('cache/pdf');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $path = $dir . '/grafik_' . bin2hex(random_bytes(16)) . '.png';
        file_put_contents($path, $biner);
        return $path;
    }
}
