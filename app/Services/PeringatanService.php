<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Kehadiran;
use App\Models\Pengaturan;
use DateTimeImmutable;

/**
 * Siswa Perlu Perhatian di Beranda Wali Kelas dan Admin: siswa aktif yang alpa atau cabutnya
 * mencapai batas dalam 30 hari terakhir.
 *
 * Alpa dihitung per HARI dengan aturan harian efektif, cabut per JAM; keduanya per kelas, sama persis
 * dengan RekapService::ringkas() untuk periode yang sama.
 */
final class PeringatanService
{
    /** Panjang periode, termasuk hari ini. */
    public const HARI = 30;

    /** Batas bawaan bila belum pernah diatur di Pengaturan Sekolah. */
    public const BATAS_ALPA = 3;
    public const BATAS_CABUT = 4;

    /**
     * Batas dari Pengaturan Sekolah; 0 = peringatan jenis itu dimatikan.
     *
     * @return array{alpa:int, cabut:int}
     */
    public static function batas(): array
    {
        return [
            'alpa'  => max(0, Pengaturan::int('batas_alpa_hari', self::BATAS_ALPA)),
            'cabut' => max(0, Pengaturan::int('batas_cabut_jam', self::BATAS_CABUT)),
        ];
    }

    /**
     * 30 hari terakhir, dibatasi ke rentang semester.
     *
     * @return array{0:string, 1:string}|null null bila tidak ada hari semester di dalam periode
     */
    public static function periode(array $semester, string $hariIni): ?array
    {
        $awal = (new DateTimeImmutable($hariIni))->modify('-' . (self::HARI - 1) . ' days')->format('Y-m-d');
        $dari = max($awal, $semester['tgl_mulai']);
        $sampai = min($hariIni, $semester['tgl_selesai']);
        return $dari <= $sampai ? [$dari, $sampai] : null;
    }

    /**
     * Siswa yang mencapai batas, dari yang paling jauh melewatinya.
     *
     * @param ?int $kelasId satu kelas, atau null untuk semua kelas di semester
     * @return array{dari:string, sampai:string, batas:array{alpa:int, cabut:int},
     *               siswa:list<array{id:int, nama:string, kelas_id:int, kelas:string, alpa:int, cabut:int, terakhir:string}>}|null
     *         null bila peringatan dimatikan atau semester tidak punya hari di dalam periode
     */
    public static function daftar(array $semester, ?int $kelasId, string $hariIni): ?array
    {
        $batas = self::batas();
        $periode = self::periode($semester, $hariIni);
        if ($periode === null || ($batas['alpa'] === 0 && $batas['cabut'] === 0)) {
            return null;
        }
        [$dari, $sampai] = $periode;
        $semId = (int) $semester['id'];

        $param = ['s1' => $semId, 's2' => $semId, 'a' => $dari, 'b' => $sampai]
            + Kehadiran::paramHarianEfektif($semId, $dari, $sampai);
        $syarat = [];
        if ($batas['alpa'] > 0) {
            $syarat[] = 'al.n >= :ba';
            $param['ba'] = $batas['alpa'];
        }
        if ($batas['cabut'] > 0) {
            $syarat[] = 'cb.n >= :bc';
            $param['bc'] = $batas['cabut'];
        }
        $satuKelas = '';
        if ($kelasId !== null) {
            $satuKelas = ' AND kl.id = :k';
            $param['k'] = $kelasId;
        }

        $siswa = [];
        foreach (Database::fetchAll(
            "SELECT si.id, si.nama, kl.id AS kelas_id, kl.nama AS kelas,
                    al.n AS alpa, cb.n AS cabut, al.terakhir AS alpa_terakhir, cb.terakhir AS cabut_terakhir
               FROM kelas kl
               JOIN anggota_kelas a ON a.kelas_id = kl.id
               JOIN siswa si ON si.id = a.siswa_id AND si.status = 'aktif'
               LEFT JOIN (SELECT h.kelas_id, h.siswa_id, COUNT(*) AS n, MAX(h.tanggal) AS terakhir
                            FROM " . Kehadiran::sqlHarianEfektif() . " h
                           WHERE h.status = 'A'
                           GROUP BY h.kelas_id, h.siswa_id) al ON al.kelas_id = kl.id AND al.siswa_id = si.id
               LEFT JOIN (SELECT s.kelas_id, k.siswa_id, COUNT(*) AS n, MAX(s.tanggal) AS terakhir
                            FROM sesi_kehadiran s
                            JOIN kehadiran k ON k.sesi_id = s.id AND k.status = 'C'
                           WHERE s.semester_id = :s1 AND s.jenis = 'per_jam' AND s.tanggal BETWEEN :a AND :b
                           GROUP BY s.kelas_id, k.siswa_id) cb ON cb.kelas_id = kl.id AND cb.siswa_id = si.id
              WHERE kl.semester_id = :s2$satuKelas AND (" . implode(' OR ', $syarat) . ')',
            $param
        ) as $r) {
            $siswa[] = [
                'id'       => (int) $r['id'],
                'nama'     => $r['nama'],
                'kelas_id' => (int) $r['kelas_id'],
                'kelas'    => $r['kelas'],
                'alpa'     => (int) $r['alpa'],
                'cabut'    => (int) $r['cabut'],
                'terakhir' => max((string) $r['alpa_terakhir'], (string) $r['cabut_terakhir']),
            ];
        }

        // Alpa (hari) dan cabut (jam) beda satuan: bandingkan sebagai kelipatan batasnya masing-masing.
        $kelipatan = static fn (array $r): float => max(
            $batas['alpa'] > 0 ? $r['alpa'] / $batas['alpa'] : 0,
            $batas['cabut'] > 0 ? $r['cabut'] / $batas['cabut'] : 0
        );
        usort($siswa, static fn ($x, $y) =>
            [$kelipatan($y), $y['alpa'], $y['cabut'], $x['nama']] <=> [$kelipatan($x), $x['alpa'], $x['cabut'], $y['nama']]);

        return ['dari' => $dari, 'sampai' => $sampai, 'batas' => $batas, 'siswa' => $siswa];
    }
}
