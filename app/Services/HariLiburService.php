<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Models\AuditLog;
use App\Models\HariLibur;
use App\Models\Semester;
use DateTimeImmutable;
use RuntimeException;

/**
 * Mengambil kandidat hari libur dari kalender libur nasional Indonesia (Google Kalender, format iCal)
 * atau dari file CSV (tanggal; keterangan), lalu menyimpannya setelah dipilih Admin di pratinjau.
 * Tidak ada penyimpanan otomatis: semua kandidat melewati pratinjau.
 */
final class HariLiburService
{
    /** Kalender publik "Hari libur di Indonesia" (bahasa Indonesia). */
    public const SUMBER_BAWAAN = 'https://calendar.google.com/calendar/ical/id.indonesian%23holiday%40group.v.calendar.google.com/public/basic.ics';

    private const MAKS_BYTE = 5 * 1024 * 1024;
    private const TIMEOUT_DETIK = 20;
    public const MAKS_KETERANGAN = 150;

    public static function sumber(): string
    {
        $url = (string) (Config::get('app.hari_libur_ics') ?: self::SUMBER_BAWAAN);
        if (!preg_match('#^https?://#i', $url)) {
            throw new RuntimeException('HARI_LIBUR_ICS_URL di .env harus berupa alamat http(s).');
        }
        return $url;
    }

    // -----------------------------------------------------------------
    // Sumber: Google Kalender
    // -----------------------------------------------------------------

    /**
     * Kandidat libur satu tahun dari kalender libur nasional.
     *
     * @return list<array{tanggal:string, keterangan:string, jenis:string}>
     */
    public static function ambilNasional(int $tahun): array
    {
        $kandidat = array_values(array_filter(
            self::bacaIcs(self::unduh(self::sumber())),
            static fn ($k) => str_starts_with($k['tanggal'], $tahun . '-')
        ));
        if ($kandidat === []) {
            throw new RuntimeException("Kalender libur nasional belum memuat tanggal untuk tahun $tahun.");
        }
        return $kandidat;
    }

    private static function unduh(string $url): string
    {
        $konteks = stream_context_create([
            'http' => [
                'method'        => 'GET',
                'timeout'       => self::TIMEOUT_DETIK,
                'ignore_errors' => true,
                'header'        => "User-Agent: SistemKehadiranSiswa\r\nAccept: text/calendar\r\n",
            ],
        ]);
        $isi = @file_get_contents($url, false, $konteks, 0, self::MAKS_BYTE + 1);
        $status = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                $status = (int) $m[1];
            }
        }
        if ($isi === false || $status === 0) {
            throw new RuntimeException('Kalender libur nasional tidak dapat diakses. Pastikan server terhubung ke internet, atau gunakan Import CSV.');
        }
        if ($status !== 200) {
            throw new RuntimeException("Kalender libur nasional menjawab dengan kode $status. Coba lagi nanti, atau gunakan Import CSV.");
        }
        if (strlen($isi) > self::MAKS_BYTE || !str_contains($isi, 'BEGIN:VCALENDAR')) {
            throw new RuntimeException('Data kalender libur nasional tidak dikenali. Gunakan Import CSV.');
        }
        return $isi;
    }

    /**
     * Membaca VEVENT bertanggal (DTSTART;VALUE=DATE) dari iCal; acara beberapa hari dipecah per tanggal.
     * Jenis: "nasional" bila deskripsinya "Hari libur nasional", selain itu "perayaan".
     *
     * @return list<array{tanggal:string, keterangan:string, jenis:string}>
     */
    public static function bacaIcs(string $isi): array
    {
        // Baris yang dilipat (diawali spasi/tab) disambung ke baris sebelumnya.
        $isi = (string) preg_replace("/\r?\n[ \t]/", '', $isi);
        $hasil = [];
        preg_match_all('/BEGIN:VEVENT\r?\n(.*?)END:VEVENT/s', $isi, $acara);
        foreach ($acara[1] as $blok) {
            $f = [];
            foreach (preg_split('/\r?\n/', $blok) ?: [] as $baris) {
                if (preg_match('/^([A-Z-]+)(;[^:]*)?:(.*)$/', $baris, $m)) {
                    $f[$m[1]] = ['param' => $m[2], 'nilai' => $m[3]];
                }
            }
            if (!isset($f['DTSTART'], $f['SUMMARY']) || !preg_match('/^\d{8}$/', $f['DTSTART']['nilai'])) {
                continue;
            }
            $mulai = DateTimeImmutable::createFromFormat('!Ymd', $f['DTSTART']['nilai']);
            $akhir = isset($f['DTEND']) && preg_match('/^\d{8}$/', $f['DTEND']['nilai'])
                ? DateTimeImmutable::createFromFormat('!Ymd', $f['DTEND']['nilai'])
                : null;
            if ($mulai === false) {
                continue;
            }
            $akhir = $akhir !== false && $akhir !== null && $akhir > $mulai ? $akhir : $mulai->modify('+1 day');
            $keterangan = self::teksIcs($f['SUMMARY']['nilai']);
            $deskripsi = self::teksIcs($f['DESCRIPTION']['nilai'] ?? '');
            $jenis = stripos(strtok($deskripsi, "\n") ?: '', 'libur nasional') !== false ? 'nasional' : 'perayaan';
            for ($d = $mulai, $n = 0; $d < $akhir && $n < 31; $d = $d->modify('+1 day'), $n++) {
                $hasil[] = ['tanggal' => $d->format('Y-m-d'), 'keterangan' => $keterangan, 'jenis' => $jenis];
            }
        }
        return $hasil;
    }

    private static function teksIcs(string $nilai): string
    {
        $nilai = strtr($nilai, ['\\n' => "\n", '\\N' => "\n", '\\,' => ',', '\\;' => ';', '\\\\' => '\\']);
        return trim($nilai);
    }

    // -----------------------------------------------------------------
    // Sumber: CSV (tanggal; keterangan)
    // -----------------------------------------------------------------

    /**
     * @return list<array{tanggal:string, keterangan:string, jenis:string, error?:string, no?:int}>
     */
    public static function bacaCsv(string $path): array
    {
        $hasil = [];
        foreach (CsvImportService::baca($path, 'hari_libur')['baris'] as $b) {
            $teks = $b['data']['tanggal'] ?? '';
            $tanggal = self::tanggalCsv($teks);
            $keterangan = $b['data']['keterangan'] ?? '';
            $error = null;
            if ($tanggal === null) {
                $error = 'Tanggal "' . $teks . '" tidak valid (gunakan YYYY-MM-DD atau DD/MM/YYYY).';
            } elseif ($keterangan === '') {
                $error = 'Keterangan wajib diisi.';
            }
            $hasil[] = [
                'tanggal'    => $tanggal ?? $teks,
                'keterangan' => $keterangan,
                'jenis'      => 'csv',
                'no'         => $b['no'],
            ] + ($error !== null ? ['error' => $error] : []);
        }
        return $hasil;
    }

    private static function tanggalCsv(string $teks): ?string
    {
        foreach (['!Y-m-d', '!d/m/Y', '!j/n/Y', '!d-m-Y'] as $format) {
            $d = DateTimeImmutable::createFromFormat($format, $teks);
            if ($d !== false && $d->format(ltrim($format, '!')) === $teks && (int) $d->format('Y') >= 2000) {
                return $d->format('Y-m-d');
            }
        }
        return null;
    }

    // -----------------------------------------------------------------
    // Pratinjau & simpan
    // -----------------------------------------------------------------

    /**
     * Kandidat digabung per tanggal (keterangan disatukan dengan " / ") lalu diberi status:
     * - error   : baris CSV tidak valid (tidak bisa dipilih)
     * - ada     : tanggal sudah terdaftar sebagai hari libur (dilewati, tidak ditimpa)
     * - arsip   : tanggal di semester arsip (tidak bisa diubah)
     * - baru    : bisa disimpan; "pilih" = tercentang bawaan
     * Peringatan: hari Minggu, perayaan (bukan libur nasional), "belum pasti", sudah ada sesi kehadiran.
     *
     * @param list<array> $kandidat
     * @return list<array{tanggal:string, keterangan:string, jenis:string, status:string, pilih:bool, catatan:list<string>, sesi:int}>
     */
    public static function pratinjau(array $kandidat): array
    {
        $perTanggal = [];
        $hasil = [];
        foreach ($kandidat as $k) {
            if (isset($k['error'])) {
                $hasil[] = [
                    'tanggal' => $k['tanggal'], 'keterangan' => $k['keterangan'], 'jenis' => $k['jenis'],
                    'status' => 'error', 'pilih' => false, 'catatan' => ['Baris ' . $k['no'] . ': ' . $k['error']], 'sesi' => 0,
                ];
                continue;
            }
            $t = $k['tanggal'];
            if (!isset($perTanggal[$t])) {
                $perTanggal[$t] = ['tanggal' => $t, 'keterangan' => [], 'jenis' => $k['jenis']];
            }
            if (!in_array($k['keterangan'], $perTanggal[$t]['keterangan'], true)) {
                $perTanggal[$t]['keterangan'][] = $k['keterangan'];
            }
            // Satu event libur nasional cukup untuk menjadikan tanggal itu libur nasional.
            if ($k['jenis'] === 'nasional') {
                $perTanggal[$t]['jenis'] = 'nasional';
            }
        }
        ksort($perTanggal);

        foreach ($perTanggal as $t => $k) {
            $keterangan = mb_substr(implode(' / ', $k['keterangan']), 0, self::MAKS_KETERANGAN);
            $catatan = [];
            $pilih = true;
            $status = 'baru';
            $sesi = 0;
            if (($lama = HariLibur::find($t)) !== null) {
                $status = 'ada';
                $pilih = false;
                $catatan[] = 'Sudah terdaftar: ' . $lama['keterangan'];
            } elseif (($arsip = Semester::arsipPadaTanggal($t)) !== null) {
                $status = 'arsip';
                $pilih = false;
                $catatan[] = 'Semester arsip ' . Semester::label($arsip) . ' tidak dapat diubah.';
            } else {
                if ($k['jenis'] === 'perayaan') {
                    $pilih = false;
                    $catatan[] = 'Perayaan, bukan libur nasional.';
                }
                if ((int) (new DateTimeImmutable($t))->format('N') === 7) {
                    $pilih = false;
                    $catatan[] = 'Hari Minggu.';
                }
                if (stripos($keterangan, 'belum pasti') !== false) {
                    $catatan[] = 'Tanggal belum pasti; periksa lagi setelah pemerintah menetapkan.';
                }
                $sesi = HariLibur::jumlahSesiPadaTanggal($t);
                if ($sesi > 0) {
                    $pilih = false;
                    $catatan[] = "Sudah ada $sesi sesi kehadiran; bila disimpan, tanggal ini tidak lagi dihitung sebagai hari efektif.";
                }
            }
            $hasil[] = [
                'tanggal' => $t, 'keterangan' => $keterangan, 'jenis' => $k['jenis'],
                'status' => $status, 'pilih' => $pilih, 'catatan' => $catatan, 'sesi' => $sesi,
            ];
        }
        return $hasil;
    }

    /**
     * Menyimpan tanggal yang dicentang (validasi ulang di dalam satu transaksi).
     *
     * @param list<array> $pratinjau    hasil pratinjau() yang disimpan di sesi
     * @param list<string> $dipilih      tanggal yang dicentang
     * @param array<string,string> $ubahKeterangan keterangan yang diedit Admin per tanggal
     * @return array{tersimpan:list<string>, dilewati:list<string>, sesi:int}
     */
    public static function simpan(array $pratinjau, array $dipilih, array $ubahKeterangan, string $sumber): array
    {
        $dipilih = array_flip(array_map('strval', $dipilih));
        return Database::transaction(static function () use ($pratinjau, $dipilih, $ubahKeterangan, $sumber): array {
            $tersimpan = [];
            $dilewati = [];
            $sesi = 0;
            foreach ($pratinjau as $p) {
                if (!isset($dipilih[$p['tanggal']]) || in_array($p['status'], ['error', 'ada', 'arsip'], true)) {
                    continue;
                }
                $t = $p['tanggal'];
                $keterangan = trim((string) ($ubahKeterangan[$t] ?? $p['keterangan']));
                $keterangan = mb_substr($keterangan === '' ? $p['keterangan'] : $keterangan, 0, self::MAKS_KETERANGAN);
                if (HariLibur::isLibur($t) || Semester::arsipPadaTanggal($t) !== null) {
                    $dilewati[] = $t; // berubah sejak pratinjau dibuat
                    continue;
                }
                HariLibur::create($t, $keterangan);
                AuditLog::catat('tambah', 'hari_libur', $t, null, ['keterangan' => $keterangan, 'sumber' => $sumber]);
                $sesi += HariLibur::jumlahSesiPadaTanggal($t);
                $tersimpan[] = $t;
            }
            return ['tersimpan' => $tersimpan, 'dilewati' => $dilewati, 'sesi' => $sesi];
        });
    }
}
