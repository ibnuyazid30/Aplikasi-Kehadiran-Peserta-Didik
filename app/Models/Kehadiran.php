<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Query agregat kehadiran yang dipakai bersama (beranda, rekap, statistik).
 */
final class Kehadiran
{
    /**
     * SQL turunan (derived table) ketidakhadiran HARIAN per siswa per tanggal:
     *  1. diambil dari input harian;
     *  2. bila tidak ada input harian, siswa yang berstatus S/I/A/D di SEMUA jam
     *     yang terisi pada hari itu dihitung tidak hadir dengan status yang paling
     *     banyak muncul (seri: urutan S, I, A, D).
     * Status C tidak pernah mengubah status harian.
     *
     * Kolom: semester_id, kelas_id, tanggal, siswa_id, status.
     * Parameter yang harus diberikan: :hk_sem1, :hk_a1, :hk_b1, :hk_sem2, :hk_a2, :hk_b2, :hk_sem3, :hk_a3, :hk_b3
     */
    public static function sqlHarianEfektif(): string
    {
        return "(
            SELECT s.semester_id, s.kelas_id, s.tanggal, k.siswa_id, k.status
              FROM sesi_kehadiran s
              JOIN kehadiran k ON k.sesi_id = s.id
             WHERE s.jenis = 'harian' AND s.semester_id = :hk_sem1 AND s.tanggal BETWEEN :hk_a1 AND :hk_b1
            UNION ALL
            SELECT x.semester_id, x.kelas_id, x.tanggal, x.siswa_id,
                   CASE
                       WHEN x.ns >= x.ni AND x.ns >= x.na AND x.ns >= x.nd THEN 'S'
                       WHEN x.ni >= x.na AND x.ni >= x.nd THEN 'I'
                       WHEN x.na >= x.nd THEN 'A'
                       ELSE 'D'
                   END
              FROM (
                    SELECT s.semester_id, s.kelas_id, s.tanggal, k.siswa_id,
                           COUNT(*) AS n,
                           SUM(k.status = 'S') AS ns, SUM(k.status = 'I') AS ni,
                           SUM(k.status = 'A') AS na, SUM(k.status = 'D') AS nd
                      FROM sesi_kehadiran s
                      JOIN kehadiran k ON k.sesi_id = s.id
                     WHERE s.jenis = 'per_jam' AND k.status IN ('S','I','A','D')
                       AND s.semester_id = :hk_sem2 AND s.tanggal BETWEEN :hk_a2 AND :hk_b2
                       AND NOT EXISTS (SELECT 1 FROM sesi_kehadiran h
                                        WHERE h.kelas_id = s.kelas_id AND h.tanggal = s.tanggal AND h.jenis = 'harian')
                     GROUP BY s.semester_id, s.kelas_id, s.tanggal, k.siswa_id
                   ) x
              JOIN (
                    SELECT kelas_id, tanggal, COUNT(*) AS n_jam
                      FROM sesi_kehadiran
                     WHERE jenis = 'per_jam' AND semester_id = :hk_sem3 AND tanggal BETWEEN :hk_a3 AND :hk_b3
                     GROUP BY kelas_id, tanggal
                   ) j ON j.kelas_id = x.kelas_id AND j.tanggal = x.tanggal
             WHERE x.n = j.n_jam
        )";
    }

    /**
     * Parameter untuk sqlHarianEfektif().
     */
    public static function paramHarianEfektif(int $semesterId, string $dari, string $sampai): array
    {
        $p = [];
        foreach ([1, 2, 3] as $i) {
            $p["hk_sem$i"] = $semesterId;
            $p["hk_a$i"] = $dari;
            $p["hk_b$i"] = $sampai;
        }
        return $p;
    }

    /**
     * Ringkasan hari ini untuk Beranda Admin.
     *
     * @return array{efektif:bool, alasan:?string, jam_seharusnya:int, jam_terisi:int, harian_seharusnya:int,
     *               harian_terisi:int, siswa_hari:int, tidak_hadir:int, kelas_belum:list<array>}
     */
    public static function ringkasanHariIni(array $semester, string $tanggal, string $jamSekarang): array
    {
        $semesterId = (int) $semester['id'];
        $hari = (int) date('N', strtotime($tanggal));
        $hasil = [
            'efektif' => true, 'alasan' => null,
            'jam_seharusnya' => 0, 'jam_terisi' => 0, 'harian_seharusnya' => 0, 'harian_terisi' => 0,
            'siswa_hari' => 0, 'tidak_hadir' => 0, 'kelas_belum' => [],
        ];

        if ($tanggal < $semester['tgl_mulai'] || $tanggal > $semester['tgl_selesai']) {
            return ['efektif' => false, 'alasan' => 'Hari ini di luar rentang tanggal semester aktif.'] + $hasil;
        }
        if (($libur = HariLibur::find($tanggal)) !== null) {
            return ['efektif' => false, 'alasan' => 'Hari ini hari libur: ' . $libur['keterangan'] . '.'] + $hasil;
        }
        if (!in_array($hari, JamPelajaran::hariSekolah($semesterId), true)) {
            return ['efektif' => false, 'alasan' => 'Hari ini bukan hari sekolah.'] + $hasil;
        }

        // Per kelas: slot jadwal yang jam selesainya sudah lewat vs sesi per jam terisi, dan sesi harian.
        $kelas = Database::fetchAll(
            "SELECT k.id, k.nama, g.nama AS wali_nama,
                    (SELECT COUNT(*) FROM jadwal j
                       JOIN jam_pelajaran jp ON jp.semester_id = j.semester_id AND jp.hari = j.hari AND jp.jam_ke = j.jam_ke
                      WHERE j.kelas_id = k.id AND j.hari = :h1 AND jp.jam_selesai <= :jam1
                        AND " . Jadwal::sqlBerlaku('j', 'b1', 'b2') . ") AS jam_seharusnya,
                    (SELECT COUNT(*) FROM jadwal j
                       JOIN jam_pelajaran jp ON jp.semester_id = j.semester_id AND jp.hari = j.hari AND jp.jam_ke = j.jam_ke
                       JOIN sesi_kehadiran s ON s.kelas_id = j.kelas_id AND s.tanggal = :t1 AND s.jenis = 'per_jam' AND s.jam_ke = j.jam_ke
                      WHERE j.kelas_id = k.id AND j.hari = :h2 AND jp.jam_selesai <= :jam2
                        AND " . Jadwal::sqlBerlaku('j', 'b3', 'b4') . ") AS jam_terisi,
                    EXISTS (SELECT 1 FROM sesi_kehadiran s WHERE s.kelas_id = k.id AND s.tanggal = :t2 AND s.jenis = 'harian') AS harian_terisi,
                    EXISTS (SELECT 1 FROM sesi_kehadiran s WHERE s.kelas_id = k.id AND s.tanggal = :t3) AS ada_sesi,
                    (SELECT COUNT(*) FROM anggota_kelas a JOIN siswa si ON si.id = a.siswa_id
                      WHERE a.kelas_id = k.id AND si.status = 'aktif') AS jumlah_siswa
               FROM kelas k
               LEFT JOIN guru g ON g.id = k.wali_kelas_id
              WHERE k.semester_id = :s
              ORDER BY k.tingkat, k.nama",
            ['h1' => $hari, 'h2' => $hari, 'jam1' => $jamSekarang, 'jam2' => $jamSekarang,
             't1' => $tanggal, 't2' => $tanggal, 't3' => $tanggal, 's' => $semesterId,
             'b1' => $tanggal, 'b2' => $tanggal, 'b3' => $tanggal, 'b4' => $tanggal]
        );

        $tidakHadir = [];
        foreach (Database::fetchAll(
            'SELECT h.kelas_id, COUNT(*) AS n FROM ' . self::sqlHarianEfektif() . ' h
               JOIN siswa si ON si.id = h.siswa_id AND si.status = \'aktif\'
              GROUP BY h.kelas_id',
            self::paramHarianEfektif($semesterId, $tanggal, $tanggal)
        ) as $row) {
            $tidakHadir[(int) $row['kelas_id']] = (int) $row['n'];
        }

        foreach ($kelas as $k) {
            $hasil['jam_seharusnya'] += (int) $k['jam_seharusnya'];
            $hasil['jam_terisi'] += (int) $k['jam_terisi'];
            $hasil['harian_seharusnya']++;
            $hasil['harian_terisi'] += (int) $k['harian_terisi'];
            if ((int) $k['ada_sesi'] === 1) {
                $hasil['siswa_hari'] += (int) $k['jumlah_siswa'];
                $hasil['tidak_hadir'] += $tidakHadir[(int) $k['id']] ?? 0;
            }
            $belumJam = (int) $k['jam_seharusnya'] - (int) $k['jam_terisi'];
            $belumHarian = (int) $k['harian_terisi'] === 1 ? 0 : 1;
            if ($belumJam + $belumHarian > 0) {
                $hasil['kelas_belum'][] = $k + ['belum_jam' => $belumJam, 'belum_harian' => $belumHarian];
            }
        }
        usort($hasil['kelas_belum'], static fn ($a, $b) =>
            [$b['belum_harian'] + $b['belum_jam'], $a['nama']] <=> [$a['belum_harian'] + $a['belum_jam'], $b['nama']]);
        $hasil['kelas_belum'] = array_slice($hasil['kelas_belum'], 0, 5);
        return $hasil;
    }
}
