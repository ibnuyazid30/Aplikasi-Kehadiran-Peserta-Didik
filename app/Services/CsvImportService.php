<?php

declare(strict_types=1);

namespace App\Services;

use App\Controllers\Admin\GuruController;
use App\Controllers\Admin\MapelController;
use App\Core\Auth;
use App\Core\Database;
use App\Models\AnggotaKelas;
use App\Models\AuditLog;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use finfo;
use RuntimeException;

/**
 * Import CSV guru, siswa, mata pelajaran, dan kelas.
 *
 * Alur: upload -> baca() -> pratinjau() (status per baris Baru/Update/Error)
 *       -> proses() (validasi ulang, hanya baris valid disimpan dalam satu transaksi).
 */
final class CsvImportService
{
    public const MAKS_BYTE = 2 * 1024 * 1024;
    public const MAKS_BARIS = 2000;
    public const MIME = ['text/plain', 'text/csv', 'application/csv'];
    public const UMUR_FILE_DETIK = 86400;

    /** Kolom wajib di header setiap jenis (sesuai template). */
    public const KOLOM = [
        'guru'  => ['nama', 'nip', 'email', 'username', 'kode_mapel_1', 'kode_mapel_2'],
        'siswa' => ['nama', 'jenis_kelamin', 'nis', 'nisn', 'kelas'],
        'mapel' => ['kode', 'nama'],
        'kelas' => ['nama', 'tingkat', 'wali_kelas'],
        // Hanya dari halaman Hari Libur (tidak ada di menu Import).
        'hari_libur' => ['tanggal', 'keterangan'],
    ];

    public const LABEL = ['guru' => 'Guru', 'siswa' => 'Siswa', 'mapel' => 'Mata Pelajaran', 'kelas' => 'Kelas', 'hari_libur' => 'Hari Libur'];

    /** Jenis import yang memakai semester tujuan. */
    public const PAKAI_SEMESTER = ['siswa', 'kelas'];

    private const ROMAWI = ['VII' => 7, 'VIII' => 8, 'IX' => 9, 'X' => 10, 'XI' => 11, 'XII' => 12];

    // -----------------------------------------------------------------
    // Membaca file
    // -----------------------------------------------------------------

    /**
     * Validasi file upload CSV (ada, ukuran <= 2 MB, ekstensi .csv, MIME teks).
     *
     * @return string nama file asli
     */
    public static function validasiUpload(?array $file): string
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
        if ((int) $file['size'] > self::MAKS_BYTE) {
            throw new RuntimeException('Ukuran file maksimal 2 MB.');
        }
        $nama = basename((string) $file['name']);
        if (strtolower(pathinfo($nama, PATHINFO_EXTENSION)) !== 'csv') {
            throw new RuntimeException('File harus berekstensi .csv.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']);
        if (!in_array($mime, self::MIME, true)) {
            throw new RuntimeException('Isi file bukan CSV teks (terdeteksi ' . $mime . ').');
        }
        return $nama;
    }

    /**
     * Membaca CSV: deteksi pemisah koma/titik koma, buang BOM UTF-8,
     * abaikan baris kosong, rapikan spasi.
     *
     * @return array{header:list<string>, baris:list<array{no:int, data:array<string,string>}>, pemisah:string}
     */
    public static function baca(string $path, string $jenis): array
    {
        $isi = @file_get_contents($path);
        if ($isi === false) {
            throw new RuntimeException('File tidak dapat dibaca.');
        }
        if (str_starts_with($isi, "\xEF\xBB\xBF")) {
            $isi = substr($isi, 3);
        }
        if (trim($isi) === '') {
            throw new RuntimeException('File kosong.');
        }
        if (!mb_check_encoding($isi, 'UTF-8')) {
            throw new RuntimeException('File harus berformat UTF-8. Di Excel, simpan sebagai "CSV UTF-8 (Comma delimited)".');
        }
        $isi = str_replace(["\r\n", "\r"], "\n", $isi);
        $pemisah = self::deteksiPemisah($isi);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $isi);
        rewind($stream);

        $header = null;
        $baris = [];
        $no = 0;
        while (($sel = fgetcsv($stream, 0, $pemisah, '"', '')) !== false) {
            $no++;
            $sel = array_map(static fn ($v) => self::rapikan((string) $v), $sel);
            if (implode('', $sel) === '') {
                continue; // baris kosong
            }
            if ($header === null) {
                $header = array_map(static fn ($h) => strtolower(str_replace(' ', '_', $h)), $sel);
                self::periksaHeader($header, $jenis);
                continue;
            }
            if (count($baris) >= self::MAKS_BARIS) {
                fclose($stream);
                throw new RuntimeException('Jumlah baris data melebihi batas ' . self::MAKS_BARIS . ' baris. Pecah file menjadi beberapa bagian.');
            }
            $data = [];
            foreach ($header as $i => $kolom) {
                if ($kolom === '') {
                    continue;
                }
                $data[$kolom] = $sel[$i] ?? '';
            }
            $baris[] = ['no' => $no, 'data' => $data];
        }
        fclose($stream);

        if ($header === null) {
            throw new RuntimeException('File tidak memiliki header.');
        }
        if ($baris === []) {
            throw new RuntimeException('File tidak berisi baris data.');
        }
        return ['header' => $header, 'baris' => $baris, 'pemisah' => $pemisah];
    }

    /**
     * Pemisah dari baris pertama yang berisi (di luar tanda kutip): ; atau ,.
     */
    private static function deteksiPemisah(string $isi): string
    {
        foreach (explode("\n", $isi) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $tanpaKutip = preg_replace('/"[^"]*"/', '', $line) ?? $line;
            return substr_count($tanpaKutip, ';') > substr_count($tanpaKutip, ',') ? ';' : ',';
        }
        return ',';
    }

    private static function rapikan(string $nilai): string
    {
        $nilai = str_replace("\u{00A0}", ' ', $nilai);
        return trim((string) preg_replace('/\s+/u', ' ', $nilai));
    }

    private static function periksaHeader(array $header, string $jenis): void
    {
        $kurang = array_diff(self::KOLOM[$jenis], $header);
        if ($kurang !== []) {
            throw new RuntimeException(sprintf(
                'Header tidak sesuai template %s. Kolom yang tidak ditemukan: %s. Gunakan tombol "Unduh Template CSV".',
                self::LABEL[$jenis],
                implode(', ', $kurang)
            ));
        }
        $dobel = array_diff_assoc(array_filter($header), array_unique(array_filter($header)));
        if ($dobel !== []) {
            throw new RuntimeException('Kolom header ganda: ' . implode(', ', array_unique($dobel)) . '.');
        }
    }

    // -----------------------------------------------------------------
    // Pratinjau (validasi per baris)
    // -----------------------------------------------------------------

    /**
     * @param list<array{no:int, data:array<string,string>}> $baris
     * @return list<array{no:int, data:array, status:string, pesan:list<string>, peringatan:list<string>, nilai:?array, target:?array}>
     */
    public static function pratinjau(string $jenis, array $baris, ?array $semester = null): array
    {
        return match ($jenis) {
            'guru'  => self::pratinjauGuru($baris),
            'siswa' => self::pratinjauSiswa($baris, $semester ?? throw new RuntimeException('Semester tujuan wajib dipilih.')),
            'mapel' => self::pratinjauMapel($baris),
            'kelas' => self::pratinjauKelas($baris, $semester ?? throw new RuntimeException('Semester tujuan wajib dipilih.')),
            default => throw new RuntimeException('Jenis import tidak dikenal.'),
        };
    }

    /**
     * @return array{baru:int, update:int, error:int}
     */
    public static function hitung(array $hasil): array
    {
        $n = ['baru' => 0, 'update' => 0, 'error' => 0];
        foreach ($hasil as $h) {
            $n[$h['status']]++;
        }
        return $n;
    }

    private static function baris(int $no, array $data): array
    {
        return ['no' => $no, 'data' => $data, 'status' => 'baru', 'pesan' => [], 'peringatan' => [], 'nilai' => null, 'target' => null];
    }

    private static function selesai(array $r): array
    {
        if ($r['pesan'] !== []) {
            $r['status'] = 'error';
        }
        return $r;
    }

    private static function pratinjauMapel(array $baris): array
    {
        $hasil = [];
        $kodeDiFile = [];
        foreach ($baris as $b) {
            $r = self::baris($b['no'], $b['data']);
            $nilai = [
                'kode' => strtoupper($b['data']['kode'] ?? ''),
                'nama' => $b['data']['nama'] ?? '',
            ];
            $target = $nilai['kode'] !== '' ? Mapel::findByKode($nilai['kode']) : null;
            $r['pesan'] = array_values(MapelController::validasi($nilai, $target !== null ? (int) $target['id'] : null));
            if ($nilai['kode'] !== '' && isset($kodeDiFile[$nilai['kode']])) {
                $r['pesan'][] = 'Kode duplikat dengan baris ' . $kodeDiFile[$nilai['kode']] . '.';
            }
            $kodeDiFile[$nilai['kode']] ??= $b['no'];
            if ($target !== null) {
                $r['status'] = 'update';
                $r['target'] = $target;
                if ($target['nama'] === $nilai['nama']) {
                    $r['peringatan'][] = 'Tidak ada perubahan.';
                }
            }
            $r['nilai'] = $nilai;
            $hasil[] = self::selesai($r);
        }
        return $hasil;
    }

    private static function pratinjauGuru(array $baris): array
    {
        $hashAda = User::hashDefault('guru') !== null;
        $hasil = [];
        $nipDiFile = [];
        $usernameDiFile = [];
        $targetDiFile = [];

        foreach ($baris as $b) {
            $d = $b['data'];
            $r = self::baris($b['no'], $d);
            $nip = preg_replace('/\s+/', '', $d['nip'] ?? '') ?? '';
            $email = $d['email'] ?? '';
            $nilai = [
                'nama'      => $d['nama'] ?? '',
                'nip'       => $nip === '' ? null : $nip,
                'email'     => $email === '' ? null : $email,
                'username'  => strtolower($d['username'] ?? ''),
                'mapel_ids' => [],
            ];

            // Kode mapel: kode_mapel_1, kode_mapel_2 (+ kolom kode_mapel_* lain / beberapa kode dalam satu sel).
            $kode = [];
            foreach ($d as $kolom => $isi) {
                if (str_starts_with($kolom, 'kode_mapel') && $isi !== '') {
                    foreach (preg_split('/[\s,\/|]+/', strtoupper($isi), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $k) {
                        $kode[] = $k;
                    }
                }
            }
            $kode = array_values(array_unique($kode));
            $tidakAda = [];
            foreach ($kode as $k) {
                $m = Mapel::findByKode($k);
                if ($m === null) {
                    $tidakAda[] = $k;
                } else {
                    $nilai['mapel_ids'][] = (int) $m['id'];
                }
            }

            // Pencocokan: NIP, atau username bila NIP kosong.
            $target = null;
            if ($nilai['nip'] !== null) {
                $g = Guru::findByNip($nilai['nip']);
                $target = $g !== null ? Guru::find((int) $g['id']) : null;
            } elseif ($nilai['username'] !== '') {
                $u = User::findByUsername($nilai['username']);
                if ($u !== null && $u['tipe'] === 'guru' && $u['guru_id'] !== null) {
                    $target = Guru::find((int) $u['guru_id']);
                }
            }
            $guruId = $target !== null ? (int) $target['id'] : null;
            $userId = $target !== null && $target['user_id'] !== null ? (int) $target['user_id'] : null;

            $errors = GuruController::validasi($nilai, $guruId, $userId);
            if ($tidakAda !== []) {
                $errors['mapel_ids'] = 'Kode mapel tidak ditemukan: ' . implode(', ', $tidakAda) . '.';
            } elseif (count($kode) > Guru::MAKS_MAPEL) {
                $errors['mapel_ids'] = 'Mapel lebih dari ' . Guru::MAKS_MAPEL . ' (' . implode(', ', $kode) . ').';
            }
            $r['pesan'] = array_values($errors);

            if ($nilai['nip'] !== null && isset($nipDiFile[$nilai['nip']])) {
                $r['pesan'][] = 'NIP duplikat dengan baris ' . $nipDiFile[$nilai['nip']] . '.';
            }
            if ($nilai['username'] !== '' && isset($usernameDiFile[$nilai['username']])) {
                $r['pesan'][] = 'Username duplikat dengan baris ' . $usernameDiFile[$nilai['username']] . '.';
            }
            if ($guruId !== null && isset($targetDiFile[$guruId])) {
                $r['pesan'][] = 'Guru yang sama sudah diperbarui di baris ' . $targetDiFile[$guruId] . '.';
            }
            if ($nilai['nip'] !== null) {
                $nipDiFile[$nilai['nip']] ??= $b['no'];
            }
            if ($nilai['username'] !== '') {
                $usernameDiFile[$nilai['username']] ??= $b['no'];
            }
            if ($guruId !== null) {
                $targetDiFile[$guruId] ??= $b['no'];
            }

            if ($target !== null) {
                $r['status'] = 'update';
                $r['target'] = $target;
                if ($tidakAda === []) {
                    $dilepas = array_values(array_diff($target['mapel_ids'], $nilai['mapel_ids']));
                    foreach (Guru::peringatanMapelDilepas($guruId, $target['nama'], $dilepas) as $p) {
                        $r['peringatan'][] = $p;
                    }
                }
                if ($target['nip'] !== null && $nilai['nip'] === null) {
                    $r['peringatan'][] = 'NIP lama ' . $target['nip'] . ' akan dikosongkan.';
                }
                if ($target['email'] !== null && $nilai['email'] === null) {
                    $r['peringatan'][] = 'Email lama akan dikosongkan.';
                }
                if ($target['status'] !== 'aktif') {
                    $r['peringatan'][] = 'Guru berstatus nonaktif (status tidak diubah).';
                }
                if ($userId === null && !$hashAda) {
                    $r['pesan'][] = 'Password Default Guru belum diatur, akun tidak dapat dibuat.';
                }
            } else {
                if (!$hashAda) {
                    $r['pesan'][] = 'Password Default Guru belum diatur di menu Pengaturan.';
                }
                if ($nilai['nama'] !== '' && Database::value('SELECT 1 FROM guru WHERE nama = :n LIMIT 1', ['n' => $nilai['nama']]) !== null) {
                    $r['peringatan'][] = 'Sudah ada guru bernama sama; baris ini akan ditambahkan sebagai guru baru.';
                }
            }
            $r['nilai'] = $nilai;
            $hasil[] = self::selesai($r);
        }
        return $hasil;
    }

    private static function pratinjauSiswa(array $baris, array $semester): array
    {
        $semesterId = (int) $semester['id'];
        $kelasSemester = [];
        foreach (Kelas::bySemester($semesterId) as $k) {
            $kelasSemester[mb_strtolower($k['nama'])] = $k;
        }
        $hasil = [];
        $nisnDiFile = [];
        $nisDiFile = [];

        foreach ($baris as $b) {
            $d = $b['data'];
            $r = self::baris($b['no'], $d);
            $nis = preg_replace('/\s+/', '', $d['nis'] ?? '') ?? '';
            $nilai = [
                'nama'          => $d['nama'] ?? '',
                'jenis_kelamin' => strtoupper($d['jenis_kelamin'] ?? ''),
                'nis'           => $nis === '' ? null : $nis,
                'nisn'          => preg_replace('/\s+/', '', $d['nisn'] ?? '') ?? '',
                'kelas_id'      => null,
            ];
            $target = preg_match('/^[0-9]{10}$/', $nilai['nisn']) ? Siswa::findByNisn($nilai['nisn']) : null;
            $nilai['status'] = $target['status'] ?? 'aktif';

            $errors = Siswa::validasi($nilai, $target !== null ? (int) $target['id'] : null);
            $namaKelas = $d['kelas'] ?? '';
            if ($namaKelas === '') {
                $errors['kelas'] = 'Kelas wajib diisi.';
            } elseif (!isset($kelasSemester[mb_strtolower($namaKelas)])) {
                $errors['kelas'] = 'Kelas "' . $namaKelas . '" tidak ditemukan di semester ' . Semester::label($semester) . '.';
            } else {
                $nilai['kelas_id'] = (int) $kelasSemester[mb_strtolower($namaKelas)]['id'];
            }
            $r['pesan'] = array_values($errors);

            if ($nilai['nisn'] !== '' && isset($nisnDiFile[$nilai['nisn']])) {
                $r['pesan'][] = 'NISN duplikat dengan baris ' . $nisnDiFile[$nilai['nisn']] . '.';
            }
            if ($nilai['nis'] !== null && isset($nisDiFile[$nilai['nis']])) {
                $r['pesan'][] = 'NIS duplikat dengan baris ' . $nisDiFile[$nilai['nis']] . '.';
            }
            if ($nilai['nisn'] !== '') {
                $nisnDiFile[$nilai['nisn']] ??= $b['no'];
            }
            if ($nilai['nis'] !== null) {
                $nisDiFile[$nilai['nis']] ??= $b['no'];
            }

            if ($target !== null) {
                $r['status'] = 'update';
                $r['target'] = $target;
                if ($target['nis'] !== null && $nilai['nis'] === null) {
                    $r['peringatan'][] = 'NIS lama ' . $target['nis'] . ' akan dikosongkan.';
                }
                if ($target['status'] !== 'aktif') {
                    $r['peringatan'][] = 'Siswa berstatus ' . label_status_siswa($target['status']) . ' (status tidak diubah).';
                }
                $lama = AnggotaKelas::kelasSiswa($semesterId, (int) $target['id']);
                if ($lama !== null && $nilai['kelas_id'] !== null && (int) $lama['kelas_id'] !== $nilai['kelas_id']) {
                    $r['peringatan'][] = 'Pindah kelas dari ' . $lama['kelas_nama'] . ' ke ' . $namaKelas . '.';
                }
            }
            $r['nilai'] = $nilai;
            $hasil[] = self::selesai($r);
        }
        return $hasil;
    }

    /**
     * Kelas dicocokkan berdasarkan nama di semester tujuan (huruf besar/kecil diabaikan).
     * Aturan 1 guru = wali 1 kelas per semester diperiksa terhadap keadaan akhir
     * (database + semua baris valid di file), sehingga pertukaran wali antar kelas diperbolehkan.
     */
    private static function pratinjauKelas(array $baris, array $semester): array
    {
        $semesterId = (int) $semester['id'];
        $kelasDb = [];
        foreach (Kelas::bySemester($semesterId) as $k) {
            $kelasDb[mb_strtolower($k['nama'])] = $k;
        }
        $hasil = [];
        $namaDiFile = [];

        foreach ($baris as $b) {
            $d = $b['data'];
            $r = self::baris($b['no'], $d);
            $nama = $d['nama'] ?? '';
            $target = $kelasDb[mb_strtolower($nama)] ?? null;
            $nilai = [
                'nama'          => $target['nama'] ?? $nama,
                'tingkat'       => self::tingkat($d['tingkat'] ?? ''),
                'wali_kelas_id' => null,
                'wali_nama'     => null,
            ];

            if ($nama === '') {
                $r['pesan'][] = 'Nama kelas wajib diisi.';
            } elseif (mb_strlen($nama) > 30) {
                $r['pesan'][] = 'Nama kelas maksimal 30 karakter.';
            } elseif (isset($namaDiFile[mb_strtolower($nama)])) {
                $r['pesan'][] = 'Nama kelas duplikat dengan baris ' . $namaDiFile[mb_strtolower($nama)] . '.';
            }
            if ($nama !== '') {
                $namaDiFile[mb_strtolower($nama)] ??= $b['no'];
            }
            if ($nilai['tingkat'] === null) {
                $r['pesan'][] = 'Tingkat harus 7–12 atau VII–XII.';
            }

            $wali = $d['wali_kelas'] ?? '';
            if ($wali !== '') {
                $guru = self::cariGuruWali($wali);
                if ($guru === null) {
                    $r['pesan'][] = 'Guru wali "' . $wali . '" tidak ditemukan (isi NIP, atau username bila NIP kosong).';
                } elseif ($guru['status'] !== 'aktif') {
                    $r['pesan'][] = 'Wali kelas harus guru yang aktif (' . $guru['nama'] . ' nonaktif).';
                } else {
                    $nilai['wali_kelas_id'] = (int) $guru['id'];
                    $nilai['wali_nama'] = $guru['nama'];
                }
            } elseif ($target !== null && $target['wali_kelas_id'] !== null) {
                $nilai['wali_kelas_id'] = (int) $target['wali_kelas_id']; // kosong = wali lama tetap
                $nilai['wali_nama'] = $target['wali_nama'];
            }

            if ($target !== null) {
                $r['status'] = 'update';
                $r['target'] = $target;
                $waliLama = $target['wali_kelas_id'] !== null ? (int) $target['wali_kelas_id'] : null;
                if ($nilai['wali_kelas_id'] !== $waliLama && $nilai['wali_kelas_id'] !== null) {
                    $r['peringatan'][] = 'Wali kelas diganti: ' . ($target['wali_nama'] ?? 'belum ada') . ' → ' . $nilai['wali_nama'] . '.';
                }
                if ($nilai['tingkat'] !== null && $nilai['tingkat'] !== (int) $target['tingkat']) {
                    $r['peringatan'][] = 'Tingkat diganti: ' . romawi((int) $target['tingkat']) . ' → ' . romawi($nilai['tingkat']) . '.';
                }
                if ($nilai['tingkat'] === (int) $target['tingkat'] && $nilai['wali_kelas_id'] === $waliLama) {
                    $r['peringatan'][] = 'Tidak ada perubahan.';
                }
            }
            $r['nilai'] = $nilai;
            $hasil[] = $r;
        }

        // Wali ganda pada keadaan akhir. Diulang karena baris yang menjadi error tidak disimpan
        // sehingga kelasnya tetap memakai wali lama.
        do {
            $berubah = false;
            $pemilik = []; // guru_id => ['kelas' => nama, 'baris' => ?int]
            $diFile = [];
            foreach ($hasil as $i => $h) {
                if ($h['pesan'] === [] && $h['target'] !== null) {
                    $diFile[(int) $h['target']['id']] = $i;
                }
            }
            foreach ($kelasDb as $k) {
                if ($k['wali_kelas_id'] !== null && !isset($diFile[(int) $k['id']])) {
                    $pemilik[(int) $k['wali_kelas_id']] = ['kelas' => $k['nama'], 'baris' => null];
                }
            }
            foreach ($hasil as $i => $h) {
                $g = $h['nilai']['wali_kelas_id'];
                if ($h['pesan'] !== [] || $g === null) {
                    continue;
                }
                if (isset($pemilik[$g])) {
                    $p = $pemilik[$g];
                    $hasil[$i]['pesan'][] = $h['nilai']['wali_nama'] . ' sudah menjadi wali kelas ' . $p['kelas']
                        . ($p['baris'] !== null ? ' (baris ' . $p['baris'] . ')' : ' di semester ini') . '.';
                    $berubah = true;
                    continue;
                }
                $pemilik[$g] = ['kelas' => $h['nilai']['nama'], 'baris' => $h['no']];
            }
        } while ($berubah);

        return array_map(static fn ($h) => self::selesai($h), $hasil);
    }

    /**
     * Tingkat 7–12 dari angka atau angka Romawi (VII–XII).
     */
    private static function tingkat(string $nilai): ?int
    {
        $nilai = strtoupper(trim($nilai));
        if (preg_match('/^[0-9]{1,2}$/', $nilai)) {
            $n = (int) $nilai;
            return $n >= 7 && $n <= 12 ? $n : null;
        }
        return self::ROMAWI[$nilai] ?? null;
    }

    /**
     * Guru wali dari NIP, atau dari username akun guru.
     */
    private static function cariGuruWali(string $kunci): ?array
    {
        $nip = preg_replace('/\s+/', '', $kunci) ?? '';
        if (preg_match('/^[0-9]+$/', $nip)) {
            $g = Guru::findByNip($nip);
            if ($g !== null) {
                return Guru::find((int) $g['id']);
            }
        }
        $u = User::findByUsername(strtolower($kunci));
        if ($u !== null && $u['tipe'] === 'guru' && $u['guru_id'] !== null) {
            return Guru::find((int) $u['guru_id']);
        }
        return null;
    }

    // -----------------------------------------------------------------
    // Proses
    // -----------------------------------------------------------------

    /**
     * Memvalidasi ulang lalu menyimpan baris valid dalam satu transaksi dan mencatat import_log.
     *
     * @return array{log_id:int, berhasil:int, diperbarui:int, gagal:int, total:int, baris_gagal:list<array>}
     */
    public static function proses(string $jenis, array $baris, string $namaFile, ?array $semester = null): array
    {
        if (in_array($jenis, self::PAKAI_SEMESTER, true) && ($semester === null || $semester['status'] === 'arsip')) {
            throw new RuntimeException('Semester tujuan tidak valid atau sudah diarsipkan.');
        }
        $hasil = self::pratinjau($jenis, $baris, $semester);

        return Database::transaction(function () use ($jenis, $hasil, $namaFile, $semester) {
            $n = ['berhasil' => 0, 'diperbarui' => 0];
            $gagal = [];
            $reservasi = [];
            if ($jenis === 'guru') {
                foreach ($hasil as $h) {
                    if ($h['status'] !== 'error' && $h['nilai']['username'] !== '') {
                        $reservasi[$h['nilai']['username']] = true;
                    }
                }
            }
            if ($jenis === 'kelas') {
                // Lepas dulu wali kelas yang akan diganti agar pertukaran wali tidak melanggar UNIQUE(semester_id, wali_kelas_id).
                foreach ($hasil as $h) {
                    if ($h['status'] === 'update' && $h['target']['wali_kelas_id'] !== null
                        && (int) $h['target']['wali_kelas_id'] !== $h['nilai']['wali_kelas_id']) {
                        Database::execute('UPDATE kelas SET wali_kelas_id = NULL WHERE id = :id', ['id' => (int) $h['target']['id']]);
                    }
                }
            }
            foreach ($hasil as $h) {
                if ($h['status'] === 'error') {
                    $gagal[] = $h;
                    continue;
                }
                match ($jenis) {
                    'mapel' => self::simpanMapel($h),
                    'guru'  => self::simpanGuru($h, $reservasi),
                    'siswa' => self::simpanSiswa($h, (int) $semester['id']),
                    'kelas' => self::simpanKelas($h, (int) $semester['id']),
                };
                $n[$h['status'] === 'update' ? 'diperbarui' : 'berhasil']++;
            }
            $logId = Database::insert(
                'INSERT INTO import_log (user_id, jenis, nama_file, total_baris, berhasil, diperbarui, gagal)
                 VALUES (:u, :j, :f, :t, :b, :d, :g)',
                [
                    'u' => (int) Auth::id(), 'j' => $jenis, 'f' => mb_substr($namaFile, 0, 255),
                    't' => count($hasil), 'b' => $n['berhasil'], 'd' => $n['diperbarui'], 'g' => count($gagal),
                ]
            );
            AuditLog::catat('import_csv', 'import_log', $logId, null, [
                'jenis' => $jenis, 'nama_file' => $namaFile, 'semester_id' => $semester['id'] ?? null,
                'berhasil' => $n['berhasil'], 'diperbarui' => $n['diperbarui'], 'gagal' => count($gagal),
            ]);
            return [
                'log_id'      => $logId,
                'berhasil'    => $n['berhasil'],
                'diperbarui'  => $n['diperbarui'],
                'gagal'       => count($gagal),
                'total'       => count($hasil),
                'baris_gagal' => $gagal,
            ];
        });
    }

    private static function simpanMapel(array $h): void
    {
        $v = $h['nilai'];
        if ($h['status'] === 'update') {
            Mapel::update((int) $h['target']['id'], $v['kode'], $v['nama']);
        } else {
            Mapel::create($v['kode'], $v['nama']);
        }
    }

    /**
     * @param array<string, bool> $reservasi username eksplisit di file (agar username otomatis tidak bentrok)
     */
    private static function simpanGuru(array $h, array $reservasi): void
    {
        $v = $h['nilai'];
        $hash = User::hashDefault('guru');
        if ($h['status'] === 'update') {
            $t = $h['target'];
            $id = (int) $t['id'];
            Guru::update($id, $v + ['status' => $t['status']]);
            Guru::setMapel($id, $v['mapel_ids']);
            if ($t['user_id'] !== null) {
                if ($v['username'] !== '' && $v['username'] !== $t['username']) {
                    User::ubahUsername((int) $t['user_id'], $v['username']);
                }
            } elseif ($hash !== null) {
                $username = $v['username'] !== '' ? $v['username'] : self::usernameOtomatis($v['nama'], $reservasi);
                User::buatAkun($username, 'guru', $id, null, $hash);
            }
            return;
        }
        if ($hash === null) {
            throw new RuntimeException('Password Default Guru belum diatur.');
        }
        $id = Guru::create($v + ['status' => 'aktif']);
        Guru::setMapel($id, $v['mapel_ids']);
        $username = $v['username'] !== '' ? $v['username'] : self::usernameOtomatis($v['nama'], $reservasi);
        User::buatAkun($username, 'guru', $id, null, $hash);
    }

    private static function usernameOtomatis(string $nama, array $reservasi): string
    {
        $dasar = User::buatUsernameDariNama($nama);
        $kandidat = $dasar;
        $n = 1;
        while (isset($reservasi[$kandidat]) || User::usernameDipakai($kandidat)) {
            $kandidat = $dasar . (++$n);
        }
        return $kandidat;
    }

    private static function simpanSiswa(array $h, int $semesterId): void
    {
        $v = $h['nilai'];
        $data = [
            'nama'          => $v['nama'],
            'jenis_kelamin' => $v['jenis_kelamin'],
            'nis'           => $v['nis'],
            'nisn'          => $v['nisn'],
            'status'        => $v['status'],
        ];
        if ($h['status'] === 'update') {
            $id = (int) $h['target']['id'];
            Siswa::update($id, $data);
        } else {
            $id = Siswa::create($data);
        }
        AnggotaKelas::tetapkan($semesterId, $id, (int) $v['kelas_id']);
    }

    private static function simpanKelas(array $h, int $semesterId): void
    {
        $v = $h['nilai'];
        if ($h['status'] === 'update') {
            Kelas::update((int) $h['target']['id'], $h['target']['nama'], $v['tingkat'], $v['wali_kelas_id']);
        } else {
            Kelas::create($semesterId, $v['nama'], $v['tingkat'], $v['wali_kelas_id']);
        }
    }

    // -----------------------------------------------------------------
    // File sementara
    // -----------------------------------------------------------------

    public static function folder(): string
    {
        $dir = storage_path('imports');
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        return $dir;
    }

    /**
     * Menghapus file import / file gagal yang lebih tua dari 24 jam.
     */
    public static function bersihkan(): void
    {
        foreach (glob(self::folder() . '/*.csv') ?: [] as $f) {
            if (is_file($f) && filemtime($f) < time() - self::UMUR_FILE_DETIK) {
                @unlink($f);
            }
        }
    }

    /**
     * Membuat CSV baris gagal (data asli + kolom alasan), pemisah titik koma, UTF-8 dengan BOM.
     *
     * @param list<string> $header
     */
    public static function csvGagal(array $header, array $barisGagal): string
    {
        $header = array_values(array_filter($header, static fn ($h) => $h !== ''));
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_merge(['baris'], $header, ['alasan']), ';', '"', '');
        foreach ($barisGagal as $g) {
            $row = [(string) $g['no']];
            foreach ($header as $kolom) {
                $row[] = self::amanUntukSpreadsheet((string) ($g['data'][$kolom] ?? ''));
            }
            $row[] = implode(' ', $g['pesan']);
            fputcsv($out, $row, ';', '"', '');
        }
        rewind($out);
        $isi = (string) stream_get_contents($out);
        fclose($out);
        return $isi;
    }

    /**
     * Mencegah formula injection saat CSV dibuka di Excel.
     */
    private static function amanUntukSpreadsheet(string $nilai): string
    {
        return preg_match('/^[=+\-@\t]/', $nilai) ? "'" . $nilai : $nilai;
    }
}
