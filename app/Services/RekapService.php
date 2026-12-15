<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Jadwal;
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

        // Pertemuan terjadwal: slot jadwal mapel ini yang berlaku pada setiap hari efektif
        // (hari ini: yang jam selesainya sudah lewat).
        $slot = Database::fetchAll(
            "SELECT j.hari, j.berlaku_mulai, j.berlaku_sampai, jp.jam_selesai, g.nama AS guru, g.nip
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
                if (
                    (int) $sl['hari'] === $hari && Jadwal::berlakuPada($sl, $t)
                    && ($t < today() || $sl['jam_selesai'] <= $jamSekarang)
                ) {
                    $jadwalTerjadwal++;
                }
            }
        }
        $guru = [];
        foreach ($slot as $sl) {
            // Hanya guru yang jadwalnya berlaku pada rentang rekap.
            if (($sl['berlaku_mulai'] === null || $sl['berlaku_mulai'] <= $sampai) && ($sl['berlaku_sampai'] === null || $sl['berlaku_sampai'] >= $dari)) {
                $guru[$sl['guru']] = ['nama' => $sl['guru'], 'nip' => $sl['nip']];
            }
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

    // -----------------------------------------------------------------
    // e. Rekap harian & mingguan (per jam pelajaran)
    // -----------------------------------------------------------------

    /**
     * Data per jam untuk satu kelas dalam rentang tanggal (dipakai rekap harian & mingguan).
     *
     * @return array{
     *   jam_hari: array<int, array<int, array{mulai:string, selesai:string}>>,
     *   mapel: array<string, array<int, string>>,
     *   jam_terisi: array<string, array<int, bool>>,
     *   hari_terisi: array<string, bool>,
     *   jam: array<int, array<string, array<int, string>>>,
     *   harian: array<int, array<string, string>>,
     *   keterangan: array<int, array<string, array<string, list<int>>>>
     * }
     */
    private static function dataPerJam(array $kelas, array $semester, string $dari, string $sampai): array
    {
        $kelasId = (int) $kelas['id'];
        $semId = (int) $semester['id'];

        $jamHari = [];
        foreach (JamPelajaran::perHari($semId) as $hari => $daftar) {
            foreach ($daftar as $ke => $row) {
                $jamHari[$hari][$ke] = ['mulai' => substr((string) $row['jam_mulai'], 0, 5), 'selesai' => substr((string) $row['jam_selesai'], 0, 5)];
            }
        }

        // Kode mapel per hari & jam dari jadwal kelas (beserta rentang berlakunya);
        // sesi yang sudah terisi memakai mapel jadwalnya sendiri.
        $mapelJadwal = [];
        foreach (Database::fetchAll(
            'SELECT j.hari, j.jam_ke, j.berlaku_mulai, j.berlaku_sampai, m.kode FROM jadwal j JOIN mapel m ON m.id = j.mapel_id
              WHERE j.kelas_id = :k AND j.semester_id = :s',
            ['k' => $kelasId, 's' => $semId]
        ) as $row) {
            $mapelJadwal[(int) $row['hari']][] = $row;
        }

        $mapel = [];
        $jamTerisi = [];
        $hariTerisi = [];
        $qDari = max($dari, $semester['tgl_mulai']);
        $qSampai = min($sampai, $semester['tgl_selesai']);
        $jam = [];
        $harian = [];
        $keterangan = [];
        if ($qDari <= $qSampai) {
            foreach (Database::fetchAll(
                'SELECT s.tanggal, s.jenis, s.jam_ke, m.kode
                   FROM sesi_kehadiran s
                   LEFT JOIN jadwal j ON j.id = s.jadwal_id
                   LEFT JOIN mapel m ON m.id = j.mapel_id
                  WHERE s.kelas_id = :k AND s.semester_id = :s AND s.tanggal BETWEEN :a AND :b',
                ['k' => $kelasId, 's' => $semId, 'a' => $qDari, 'b' => $qSampai]
            ) as $row) {
                $hariTerisi[$row['tanggal']] = true;
                if ($row['jenis'] === 'per_jam') {
                    $jamTerisi[$row['tanggal']][(int) $row['jam_ke']] = true;
                    if ($row['kode'] !== null) {
                        $mapel[$row['tanggal']][(int) $row['jam_ke']] = $row['kode'];
                    }
                }
            }
            foreach (Database::fetchAll(
                'SELECT s.tanggal, s.jenis, s.jam_ke, k.siswa_id, k.status, k.keterangan
                   FROM sesi_kehadiran s JOIN kehadiran k ON k.sesi_id = s.id
                  WHERE s.kelas_id = :k AND s.semester_id = :s AND s.tanggal BETWEEN :a AND :b
                  ORDER BY s.tanggal, s.jam_ke',
                ['k' => $kelasId, 's' => $semId, 'a' => $qDari, 'b' => $qSampai]
            ) as $row) {
                $id = (int) $row['siswa_id'];
                if ($row['jenis'] === 'per_jam') {
                    $jam[$id][$row['tanggal']][(int) $row['jam_ke']] = $row['status'];
                }
                $ket = trim((string) $row['keterangan']);
                if ($ket !== '') {
                    // jam_ke 0 = input harian
                    $keterangan[$id][$row['tanggal']][$ket][] = (int) $row['jam_ke'];
                }
            }
            foreach (Database::fetchAll(
                'SELECT h.siswa_id, h.tanggal, h.status FROM ' . Kehadiran::sqlHarianEfektif() . ' h WHERE h.kelas_id = :k',
                ['k' => $kelasId] + Kehadiran::paramHarianEfektif($semId, $qDari, $qSampai)
            ) as $row) {
                $harian[(int) $row['siswa_id']][$row['tanggal']] = $row['status'];
            }
        }

        // Mapel untuk setiap tanggal dalam rentang: dari sesi bila ada, selain itu dari jadwal yang berlaku pada tanggal itu.
        $periode = new DatePeriod(new DateTimeImmutable($dari), new DateInterval('P1D'), (new DateTimeImmutable($sampai))->modify('+1 day'));
        foreach ($periode as $d) {
            $t = $d->format('Y-m-d');
            $mapel[$t] ??= [];
            foreach ($mapelJadwal[(int) $d->format('N')] ?? [] as $row) {
                if (Jadwal::berlakuPada($row, $t)) {
                    $mapel[$t] += [(int) $row['jam_ke'] => $row['kode']];
                }
            }
        }

        return [
            'jam_hari'    => $jamHari,
            'mapel'       => $mapel,
            'jam_terisi'  => $jamTerisi,
            'hari_terisi' => $hariTerisi,
            'jam'         => $jam,
            'harian'      => $harian,
            'keterangan'  => $keterangan,
        ];
    }

    /**
     * Keterangan yang sama digabung: "Surat dokter (harian, jam 1–8)".
     *
     * @param array<string, list<int>> $perTeks teks => daftar jam_ke (0 = harian)
     * @return list<string>
     */
    private static function gabungKeterangan(array $perTeks): array
    {
        $hasil = [];
        foreach ($perTeks as $teks => $jamKe) {
            $bagian = [];
            if (in_array(0, $jamKe, true)) {
                $bagian[] = 'harian';
            }
            $jam = array_values(array_unique(array_filter($jamKe, static fn ($k) => $k > 0)));
            sort($jam);
            $rentang = [];
            foreach ($jam as $i => $k) {
                if ($i > 0 && $k === $jam[$i - 1] + 1) {
                    $rentang[count($rentang) - 1][1] = $k;
                } else {
                    $rentang[] = [$k, $k];
                }
            }
            if ($rentang !== []) {
                $bagian[] = 'jam ' . implode(', ', array_map(static fn ($r) => $r[0] === $r[1] ? (string) $r[0] : $r[0] . '–' . $r[1], $rentang));
            }
            $hasil[] = $teks . ' (' . implode(', ', $bagian) . ')';
        }
        return $hasil;
    }

    /**
     * Rekap harian: jam pelajaran yang tidak dihadiri setiap siswa pada satu tanggal.
     *
     * @return array{tanggal:string, jenis:array{jenis:string, keterangan:?string}, jam:array<int, array>,
     *               jam_terisi:int, baris:list<array>, jumlah_siswa:int, total_jam:array<int,int>}
     */
    public static function harian(array $kelas, array $semester, string $tanggal, bool $semua): array
    {
        $jenis = self::jenisTanggal($semester, $tanggal, $tanggal)[$tanggal];
        $d = self::dataPerJam($kelas, $semester, $tanggal, $tanggal);
        $hari = (int) date('N', strtotime($tanggal));

        $jam = [];
        foreach ($d['jam_hari'][$hari] ?? [] as $ke => $w) {
            $jam[$ke] = $w + ['mapel' => $d['mapel'][$tanggal][$ke] ?? null, 'terisi' => isset($d['jam_terisi'][$tanggal][$ke])];
        }

        $baris = [];
        $totalJam = array_fill_keys(array_keys($jam), 0);
        $anggota = self::anggota((int) $kelas['id']);
        foreach ($anggota as $s) {
            $id = (int) $s['id'];
            $r = $s;
            $r['jam'] = $d['jam'][$id][$tanggal] ?? [];
            $r['harian'] = $d['harian'][$id][$tanggal] ?? null;
            $r['jumlah_jam'] = count($r['jam']);
            $r['keterangan'] = self::gabungKeterangan($d['keterangan'][$id][$tanggal] ?? []);
            foreach ($r['jam'] as $ke => $st) {
                if (isset($totalJam[$ke])) {
                    $totalJam[$ke]++;
                }
            }
            if ($semua || $r['jumlah_jam'] > 0 || $r['harian'] !== null) {
                $baris[] = $r;
            }
        }

        return [
            'tanggal'      => $tanggal,
            'jenis'        => $jenis,
            'jam'          => $jam,
            'jam_terisi'   => count(array_filter($jam, static fn ($j) => $j['terisi'])),
            'hari_terisi'  => isset($d['hari_terisi'][$tanggal]),
            'baris'        => $baris,
            'jumlah_siswa' => count($anggota),
            'total_jam'    => $totalJam,
        ];
    }

    /**
     * Minggu dalam semester: ['YYYY-MM-DD' (Senin) => 'Minggu ke-n: 13–17 Juli 2026', ...].
     */
    public static function daftarMinggu(array $semester): array
    {
        $hariSekolah = JamPelajaran::hariSekolah((int) $semester['id']);
        $hariAkhir = $hariSekolah !== [] ? max($hariSekolah) : 5;
        $hasil = [];
        $senin = (new DateTimeImmutable($semester['tgl_mulai']))->modify('monday this week');
        $akhir = new DateTimeImmutable($semester['tgl_selesai']);
        $n = 1;
        while ($senin <= $akhir) {
            $ujung = $senin->modify('+' . ($hariAkhir - 1) . ' days');
            $rentang = $senin->format('n') === $ujung->format('n')
                ? (int) $senin->format('j') . '–' . tanggal_indo($ujung->format('Y-m-d'))
                : tanggal_indo($senin->format('Y-m-d')) . ' – ' . tanggal_indo($ujung->format('Y-m-d'));
            $hasil[$senin->format('Y-m-d')] = 'Minggu ke-' . $n . ': ' . $rentang;
            $senin = $senin->modify('+7 days');
            $n++;
        }
        return $hasil;
    }

    /**
     * Rekap mingguan: Senin s.d. Jumat/Sabtu, per jam pelajaran + status harian.
     *
     * @return array{hari:list<array>, baris:list<array>, total:array}
     */
    public static function mingguan(array $kelas, array $semester, string $senin): array
    {
        $hariSekolah = JamPelajaran::hariSekolah((int) $semester['id']);
        $hariAkhir = $hariSekolah !== [] ? max($hariSekolah) : 5;
        $awal = new DateTimeImmutable($senin);
        $sampai = $awal->modify('+' . ($hariAkhir - 1) . ' days')->format('Y-m-d');
        $tanggal = self::jenisTanggal($semester, $senin, $sampai);
        $d = self::dataPerJam($kelas, $semester, $senin, $sampai);

        $hari = [];
        foreach ($tanggal as $t => $j) {
            $no = (int) date('N', strtotime($t));
            $jam = [];
            foreach ($d['jam_hari'][$no] ?? [] as $ke => $w) {
                $jam[$ke] = $w + ['mapel' => $d['mapel'][$t][$ke] ?? null, 'terisi' => isset($d['jam_terisi'][$t][$ke])];
            }
            $hari[] = [
                'tanggal'    => $t,
                'hari'       => $no,
                'jenis'      => $j['jenis'],
                'keterangan' => $j['keterangan'],
                'jam'        => $jam,
                'terisi'     => isset($d['hari_terisi'][$t]),
            ];
        }

        $baris = [];
        $total = array_fill_keys(['jS', 'jI', 'jA', 'jD', 'jC', 'hari'], 0);
        foreach (self::anggota((int) $kelas['id']) as $s) {
            $id = (int) $s['id'];
            $r = $s;
            $r['jam'] = $d['jam'][$id] ?? [];
            $r['harian'] = $d['harian'][$id] ?? [];
            foreach (self::STATUS_JAM as $st) {
                $r['j' . $st] = 0;
            }
            foreach ($r['jam'] as $perJam) {
                foreach ($perJam as $st) {
                    $r['j' . $st]++;
                }
            }
            $r['hari_tidak_hadir'] = count($r['harian']);
            foreach (self::STATUS_JAM as $st) {
                $total['j' . $st] += $r['j' . $st];
            }
            $total['hari'] += $r['hari_tidak_hadir'];
            $baris[] = $r;
        }
        return ['hari' => $hari, 'baris' => $baris, 'total' => $total, 'sampai' => $sampai];
    }
}
