<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\JamPelajaran;
use App\Models\Kehadiran;
use DateInterval;
use DatePeriod;
use DateTimeImmutable;

/**
 * Rekap kehadiran (bagian 12). Semua angka dihitung dengan query agregat (GROUP BY).
 *
 * Aturan (disetujui):
 *  - Status HARIAN dari Kehadiran::sqlHarianEfektif() (input harian, atau S/I/A/D di semua jam terisi).
 *  - % kehadiran = (hari terisi - hari tidak hadir) / hari terisi x 100; hari terisi = tanggal
 *    yang punya sesi harian atau minimal satu sesi per jam untuk kelas tersebut.
 *  - Rekap JAM hanya dari sesi per jam yang terisi; C hanya dihitung di rekap JAM.
 */
final class RekapService
{
    public const STATUS_HARIAN = ['S', 'I', 'A', 'D'];
    public const STATUS_JAM = ['S', 'I', 'A', 'D', 'C'];

    public const KETERANGAN = [
        'S' => 'Sakit',
        'I' => 'Izin',
        'A' => 'Alpa (tanpa keterangan)',
        'D' => 'Dispensasi',
        'C' => 'Cabut (masuk sekolah tetapi meninggalkan/tidak masuk kelas pada jam tersebut)',
    ];

    // -----------------------------------------------------------------
    // Periode & hari efektif
    // -----------------------------------------------------------------

    /**
     * Rentang tanggal yang dipakai: bawaan awal semester s.d. hari ini, dibatasi ke rentang semester.
     *
     * @return array{0:string, 1:string}
     */
    public static function periode(array $semester, string $dari, string $sampai): array
    {
        $awal = $semester['tgl_mulai'];
        $akhir = min($semester['tgl_selesai'], max($semester['tgl_mulai'], today()));
        $dari = KehadiranService::tanggalValid($dari) ? $dari : $awal;
        $sampai = KehadiranService::tanggalValid($sampai) ? $sampai : $akhir;
        $dari = max($awal, min($dari, $semester['tgl_selesai']));
        $sampai = min($semester['tgl_selesai'], max($sampai, $semester['tgl_mulai']));
        if ($dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }
        return [$dari, $sampai];
    }

    /**
     * Jenis setiap tanggal: efektif | minggu | libur | bukan_sekolah | luar_semester | masa_depan.
     *
     * @return array<string, array{jenis:string, keterangan:?string}>
     */
    public static function jenisTanggal(array $semester, string $dari, string $sampai): array
    {
        $hariSekolah = JamPelajaran::hariSekolah((int) $semester['id']);
        $libur = [];
        foreach (Database::fetchAll(
            'SELECT tanggal, keterangan FROM hari_libur WHERE tanggal BETWEEN :a AND :b',
            ['a' => $dari, 'b' => $sampai]
        ) as $row) {
            $libur[$row['tanggal']] = $row['keterangan'];
        }
        $hasil = [];
        $periode = new DatePeriod(new DateTimeImmutable($dari), new DateInterval('P1D'), (new DateTimeImmutable($sampai))->modify('+1 day'));
        foreach ($periode as $d) {
            $t = $d->format('Y-m-d');
            $hari = (int) $d->format('N');
            $jenis = 'efektif';
            $ket = null;
            if ($t < $semester['tgl_mulai'] || $t > $semester['tgl_selesai']) {
                $jenis = 'luar_semester';
            } elseif ($hari === 7) {
                $jenis = 'minggu';
            } elseif (isset($libur[$t])) {
                $jenis = 'libur';
                $ket = $libur[$t];
            } elseif (!in_array($hari, $hariSekolah, true)) {
                $jenis = 'bukan_sekolah';
            } elseif ($t > today()) {
                $jenis = 'masa_depan';
            }
            $hasil[$t] = ['jenis' => $jenis, 'keterangan' => $ket];
        }
        return $hasil;
    }

    public static function jumlahHariEfektif(array $semester, string $dari, string $sampai): int
    {
        return count(array_filter(self::jenisTanggal($semester, $dari, $sampai), static fn ($j) => $j['jenis'] === 'efektif'));
    }

    // -----------------------------------------------------------------
    // Anggota kelas
    // -----------------------------------------------------------------

    /**
     * Semua anggota kelas pada semester itu (termasuk yang sudah tidak aktif), urut no absen.
     */
    public static function anggota(int $kelasId): array
    {
        return Database::fetchAll(
            'SELECT s.id, s.nama, s.jenis_kelamin, s.nis, s.nisn, s.status, a.no_absen
               FROM anggota_kelas a JOIN siswa s ON s.id = a.siswa_id
              WHERE a.kelas_id = :k
              ORDER BY a.no_absen, s.nama',
            ['k' => $kelasId]
        );
    }

    // -----------------------------------------------------------------
    // a. Rekap ringkas per kelas
    // -----------------------------------------------------------------

    /**
     * @return array{baris:list<array>, hari_terisi:int, hari_efektif:int, jam_terisi:int, total:array}
     */
    public static function ringkas(array $kelas, array $semester, string $dari, string $sampai): array
    {
        $kelasId = (int) $kelas['id'];
        $semId = (int) $semester['id'];

        $harian = [];
        foreach (Database::fetchAll(
            'SELECT h.siswa_id, h.status, COUNT(*) AS n
               FROM ' . Kehadiran::sqlHarianEfektif() . ' h
              WHERE h.kelas_id = :k
              GROUP BY h.siswa_id, h.status',
            ['k' => $kelasId] + Kehadiran::paramHarianEfektif($semId, $dari, $sampai)
        ) as $row) {
            $harian[(int) $row['siswa_id']][$row['status']] = (int) $row['n'];
        }

        $jam = [];
        foreach (Database::fetchAll(
            "SELECT k.siswa_id, k.status, COUNT(*) AS n
               FROM sesi_kehadiran s JOIN kehadiran k ON k.sesi_id = s.id
              WHERE s.kelas_id = :k AND s.semester_id = :s AND s.jenis = 'per_jam' AND s.tanggal BETWEEN :a AND :b
              GROUP BY k.siswa_id, k.status",
            ['k' => $kelasId, 's' => $semId, 'a' => $dari, 'b' => $sampai]
        ) as $row) {
            $jam[(int) $row['siswa_id']][$row['status']] = (int) $row['n'];
        }

        $terisi = Database::fetch(
            "SELECT COUNT(DISTINCT tanggal) AS hari, SUM(jenis = 'per_jam') AS jam
               FROM sesi_kehadiran
              WHERE kelas_id = :k AND semester_id = :s AND tanggal BETWEEN :a AND :b",
            ['k' => $kelasId, 's' => $semId, 'a' => $dari, 'b' => $sampai]
        );
        $hariTerisi = (int) ($terisi['hari'] ?? 0);

        $baris = [];
        $total = array_fill_keys(['S', 'I', 'A', 'D', 'tidak_hadir', 'jS', 'jI', 'jA', 'jD', 'jC'], 0);
        foreach (self::anggota($kelasId) as $s) {
            $id = (int) $s['id'];
            $r = $s;
            $tidak = 0;
            foreach (self::STATUS_HARIAN as $st) {
                $r[$st] = $harian[$id][$st] ?? 0;
                $tidak += $r[$st];
                $total[$st] += $r[$st];
            }
            $r['tidak_hadir'] = $tidak;
            $total['tidak_hadir'] += $tidak;
            $r['persen'] = $hariTerisi > 0 ? max(0, ($hariTerisi - $tidak)) / $hariTerisi * 100 : null;
            foreach (self::STATUS_JAM as $st) {
                $r['j' . $st] = $jam[$id][$st] ?? 0;
                $total['j' . $st] += $r['j' . $st];
            }
            $baris[] = $r;
        }
        $siswaHari = $hariTerisi * count($baris);
        $total['persen'] = $siswaHari > 0 ? ($siswaHari - $total['tidak_hadir']) / $siswaHari * 100 : null;

        return [
            'baris'        => $baris,
            'hari_terisi'  => $hariTerisi,
            'hari_efektif' => self::jumlahHariEfektif($semester, $dari, $sampai),
            'jam_terisi'   => (int) ($terisi['jam'] ?? 0),
            'total'        => $total,
        ];
    }

    // -----------------------------------------------------------------
    // b. Rekap bulanan matriks
    // -----------------------------------------------------------------

    /**
     * Bulan yang tersedia dalam semester: ['YYYY-MM' => 'Juli 2026', ...].
     */
    public static function daftarBulan(array $semester): array
    {
        $hasil = [];
        $d = (new DateTimeImmutable($semester['tgl_mulai']))->modify('first day of this month');
        $akhir = new DateTimeImmutable($semester['tgl_selesai']);
        while ($d <= $akhir) {
            $hasil[$d->format('Y-m')] = nama_bulan((int) $d->format('n')) . ' ' . $d->format('Y');
            $d = $d->modify('+1 month');
        }
        return $hasil;
    }

    /**
     * @return array{tanggal:array, baris:list<array>, terisi:array<string,bool>, total:array}
     */
    public static function matriks(array $kelas, array $semester, string $bulan): array
    {
        $awalBulan = new DateTimeImmutable($bulan . '-01');
        $dari = $awalBulan->format('Y-m-d');
        $sampai = $awalBulan->modify('last day of this month')->format('Y-m-d');
        $tanggal = self::jenisTanggal($semester, $dari, $sampai);

        $qDari = max($dari, $semester['tgl_mulai']);
        $qSampai = min($sampai, $semester['tgl_selesai']);
        $status = [];
        $terisi = [];
        if ($qDari <= $qSampai) {
            foreach (Database::fetchAll(
                'SELECT h.siswa_id, h.tanggal, h.status
                   FROM ' . Kehadiran::sqlHarianEfektif() . ' h
                  WHERE h.kelas_id = :k',
                ['k' => (int) $kelas['id']] + Kehadiran::paramHarianEfektif((int) $semester['id'], $qDari, $qSampai)
            ) as $row) {
                $status[(int) $row['siswa_id']][$row['tanggal']] = $row['status'];
            }
            foreach (Database::fetchAll(
                'SELECT DISTINCT tanggal FROM sesi_kehadiran WHERE kelas_id = :k AND semester_id = :s AND tanggal BETWEEN :a AND :b',
                ['k' => (int) $kelas['id'], 's' => (int) $semester['id'], 'a' => $qDari, 'b' => $qSampai]
            ) as $row) {
                $terisi[$row['tanggal']] = true;
            }
        }

        $baris = [];
        $total = array_fill_keys(self::STATUS_HARIAN, 0);
        foreach (self::anggota((int) $kelas['id']) as $s) {
            $r = $s;
            $r['hari'] = $status[(int) $s['id']] ?? [];
            foreach (self::STATUS_HARIAN as $st) {
                $r[$st] = count(array_filter($r['hari'], static fn ($v) => $v === $st));
                $total[$st] += $r[$st];
            }
            $r['total'] = $r['S'] + $r['I'] + $r['A'] + $r['D'];
            $baris[] = $r;
        }
        return ['tanggal' => $tanggal, 'baris' => $baris, 'terisi' => $terisi, 'total' => $total];
    }

    // -----------------------------------------------------------------
    // c. Rekap per mapel
    // -----------------------------------------------------------------

    /**
     * Pilihan kelas + mapel dari jadwal semester (opsional hanya milik satu guru).
     *
     * @return list<array{kelas_id:int, kelas_nama:string, mapel_id:int, mapel_nama:string, guru:string}>
     */
    public static function pilihanMapel(int $semesterId, ?int $guruId): array
    {
        $params = ['s' => $semesterId];
        $where = 'j.semester_id = :s';
        if ($guruId !== null) {
            $where .= ' AND j.guru_id = :g';
            $params['g'] = $guruId;
        }
        return Database::fetchAll(
            "SELECT j.kelas_id, k.nama AS kelas_nama, k.tingkat, j.mapel_id, m.nama AS mapel_nama,
                    GROUP_CONCAT(DISTINCT g.nama ORDER BY g.nama SEPARATOR ', ') AS guru,
                    COUNT(*) AS jam_per_minggu
               FROM jadwal j
               JOIN kelas k ON k.id = j.kelas_id
               JOIN mapel m ON m.id = j.mapel_id
               JOIN guru g ON g.id = j.guru_id
              WHERE $where
              GROUP BY j.kelas_id, k.nama, k.tingkat, j.mapel_id, m.nama
              ORDER BY k.tingkat, k.nama, m.nama",
            $params
        );
    }

    /**
     * @param ?int $guruId hanya slot milik guru ini (untuk Guru Mapel); null = semua guru (Admin)
     * @return array{baris:list<array>, pertemuan_terisi:int, pertemuan_jadwal:int, total:array, guru:list<array>}
     */
    public static function perMapel(array $kelas, array $semester, int $mapelId, ?int $guruId, string $dari, string $sampai): array
    {
        $kelasId = (int) $kelas['id'];
        $semId = (int) $semester['id'];
        $filterGuru = $guruId !== null ? ' AND j.guru_id = :g' : '';
        $base = ['k' => $kelasId, 's' => $semId, 'm' => $mapelId, 'a' => $dari, 'b' => $sampai];
        if ($guruId !== null) {
            $base['g'] = $guruId;
        }

        $jam = [];
        foreach (Database::fetchAll(
            "SELECT kh.siswa_id, kh.status, COUNT(*) AS n
               FROM sesi_kehadiran s
               JOIN jadwal j ON j.id = s.jadwal_id
               JOIN kehadiran kh ON kh.sesi_id = s.id
              WHERE s.kelas_id = :k AND s.semester_id = :s AND s.jenis = 'per_jam' AND j.mapel_id = :m
                AND s.tanggal BETWEEN :a AND :b$filterGuru
              GROUP BY kh.siswa_id, kh.status",
            $base
        ) as $row) {
            $jam[(int) $row['siswa_id']][$row['status']] = (int) $row['n'];
        }
        $terisi = (int) Database::value(
            "SELECT COUNT(*) FROM sesi_kehadiran s JOIN jadwal j ON j.id = s.jadwal_id
              WHERE s.kelas_id = :k AND s.semester_id = :s AND s.jenis = 'per_jam' AND j.mapel_id = :m
                AND s.tanggal BETWEEN :a AND :b$filterGuru",
            $base
        );

        // Pertemuan terjadwal: slot jadwal mapel ini pada setiap hari efektif (hari ini: yang jam selesainya sudah lewat).
        $slot = Database::fetchAll(
            "SELECT j.hari, jp.jam_selesai, g.nama AS guru, g.nip
               FROM jadwal j
               JOIN guru g ON g.id = j.guru_id
               JOIN jam_pelajaran jp ON jp.semester_id = j.semester_id AND jp.hari = j.hari AND jp.jam_ke = j.jam_ke
              WHERE j.semester_id = :s AND j.kelas_id = :k AND j.mapel_id = :m$filterGuru",
            array_diff_key($base, ['a' => 1, 'b' => 1])
        );
        $jadwalTerjadwal = 0;
        $jamSekarang = now()->format('H:i:s');
        foreach (self::jenisTanggal($semester, $dari, $sampai) as $t => $j) {
            if ($j['jenis'] !== 'efektif') {
                continue;
            }
            $hari = (int) (new DateTimeImmutable($t))->format('N');
            foreach ($slot as $sl) {
                if ((int) $sl['hari'] === $hari && ($t < today() || $sl['jam_selesai'] <= $jamSekarang)) {
                    $jadwalTerjadwal++;
                }
            }
        }
        $guru = [];
        foreach ($slot as $sl) {
            $guru[$sl['guru']] = ['nama' => $sl['guru'], 'nip' => $sl['nip']];
        }

        $baris = [];
        $total = array_fill_keys(array_merge(self::STATUS_JAM, ['total']), 0);
        foreach (self::anggota($kelasId) as $s) {
            $r = $s;
            $tidak = 0;
            foreach (self::STATUS_JAM as $st) {
                $r[$st] = $jam[(int) $s['id']][$st] ?? 0;
                $tidak += $r[$st];
                $total[$st] += $r[$st];
            }
            $r['total'] = $tidak;
            $total['total'] += $tidak;
            $r['persen'] = $terisi > 0 ? max(0, $terisi - $tidak) / $terisi * 100 : null;
            $baris[] = $r;
        }
        return [
            'baris'            => $baris,
            'pertemuan_terisi' => $terisi,
            'pertemuan_jadwal' => $jadwalTerjadwal,
            'total'            => $total,
            'guru'             => array_values($guru),
        ];
    }

    // -----------------------------------------------------------------
    // d. Cabut terbanyak
    // -----------------------------------------------------------------

    /**
     * Siswa dengan C > 0, urut terbanyak; maksimal $batas siswa, siswa dengan jumlah sama di batas tetap ikut.
     */
    public static function cabutTerbanyak(array $kelas, array $semester, string $dari, string $sampai, int $batas = 10): array
    {
        $rows = Database::fetchAll(
            "SELECT si.id, si.nama, si.nis, si.nisn, si.status, a.no_absen, COUNT(*) AS jumlah,
                    COUNT(DISTINCT s.tanggal) AS hari, COUNT(DISTINCT j.mapel_id) AS jumlah_mapel,
                    GROUP_CONCAT(DISTINCT m.nama ORDER BY m.nama SEPARATOR ', ') AS mapel
               FROM sesi_kehadiran s
               JOIN kehadiran k ON k.sesi_id = s.id AND k.status = 'C'
               JOIN siswa si ON si.id = k.siswa_id
               LEFT JOIN anggota_kelas a ON a.kelas_id = s.kelas_id AND a.siswa_id = si.id
               LEFT JOIN jadwal j ON j.id = s.jadwal_id
               LEFT JOIN mapel m ON m.id = j.mapel_id
              WHERE s.kelas_id = :k AND s.semester_id = :s AND s.jenis = 'per_jam' AND s.tanggal BETWEEN :a AND :b
              GROUP BY si.id, si.nama, si.nis, si.nisn, si.status, a.no_absen
              ORDER BY jumlah DESC, a.no_absen",
            ['k' => (int) $kelas['id'], 's' => (int) $semester['id'], 'a' => $dari, 'b' => $sampai]
        );
        $hasil = [];
        foreach ($rows as $i => $r) {
            if ($i >= $batas && (int) $r['jumlah'] < (int) $rows[$batas - 1]['jumlah']) {
                break;
            }
            $hasil[] = $r;
        }
        return $hasil;
    }
}
