<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Kehadiran;
use App\Models\Kelas;
use App\Models\Pengaturan;
use App\Models\Semester;

/**
 * Statistik kehadiran (bagian 7). Semua angka dihitung dengan query agregat SQL (GROUP BY);
 * kalender hari efektif dibentuk dengan CTE rekursif, bukan loop PHP.
 *
 * Definisi (disetujui):
 *  - Hari efektif = hari sekolah (punya jam_pelajaran), bukan hari libur, dalam rentang semester
 *    dan filter, tidak melewati hari ini. Hari ini: hanya slot yang jam_selesai-nya sudah lewat.
 *  - Sesi per jam seharusnya = setiap slot jadwal pada setiap hari efektif; harian = 1 per kelas per hari efektif.
 *  - Sesi terisi hanya dihitung bila cocok dengan slot/hari seharusnya (persentase <= 100%).
 *  - Tepat waktu = DATE(created_at) = tanggal kehadiran.
 *  - Label keaktifan memakai tingkat pengisian gabungan (jam + harian).
 *  - % kehadiran = (siswa-hari terisi - siswa-hari tidak hadir) / siswa-hari terisi; siswa = semua anggota kelas.
 *
 * Cache: storage/cache/statistik_{semester_id}_{hash}.json selama 10 menit; dihapus oleh hapusCache()
 * setiap ada input/ubah kehadiran.
 */
final class StatistikService
{
    public const TTL = 600;

    public const TREN_PERIODE = ['hari' => 'Per hari', 'minggu' => 'Per minggu', 'bulan' => 'Per bulan'];

    // -----------------------------------------------------------------
    // Cache
    // -----------------------------------------------------------------

    public static function folderCache(): string
    {
        $dir = storage_path('cache');
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        return $dir;
    }

    /**
     * Menghapus semua cache statistik satu semester.
     */
    public static function hapusCache(int $semesterId): void
    {
        foreach (glob(self::folderCache() . '/statistik_' . $semesterId . '_*') ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * Mengambil hasil dari cache (10 menit) atau menghitungnya.
     */
    public static function cache(array $f, string $jenis, array $extra, callable $hitung): array
    {
        $kunci = hash('sha256', json_encode([$jenis, self::kunciFilter($f), $extra], JSON_THROW_ON_ERROR));
        $file = self::folderCache() . '/statistik_' . (int) $f['semester']['id'] . '_' . substr($kunci, 0, 40) . '.json';
        if (is_file($file) && filemtime($file) > time() - self::TTL) {
            $isi = json_decode((string) file_get_contents($file), true);
            if (is_array($isi)) {
                return $isi;
            }
        }
        $hasil = $hitung();
        foreach (glob(self::folderCache() . '/statistik_*.json') ?: [] as $lama) {
            if (is_file($lama) && filemtime($lama) <= time() - self::TTL) {
                @unlink($lama);
            }
        }
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($tmp, json_encode($hasil, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        @rename($tmp, $file);
        return $hasil;
    }

    // -----------------------------------------------------------------
    // Filter
    // -----------------------------------------------------------------

    /**
     * Normalisasi filter global: semester (aktif/arsip), rentang tanggal, tingkat, kelas.
     *
     * @return ?array null bila belum ada semester aktif/arsip
     */
    public static function filter(int $semesterId, string $dari, string $sampai, int $tingkat, int $kelasId): ?array
    {
        $daftar = array_values(array_filter(Semester::all(), static fn ($s) => $s['status'] !== 'draft'));
        if ($daftar === []) {
            return null;
        }
        $semester = null;
        foreach ($daftar as $s) {
            if ((int) $s['id'] === $semesterId) {
                $semester = $s;
            }
        }
        if ($semester === null) {
            foreach ($daftar as $s) {
                if ($s['status'] === 'aktif') {
                    $semester = $s;
                }
            }
            $semester ??= $daftar[0];
        }
        [$dari, $sampai] = RekapService::periode($semester, $dari, $sampai);
        $kelasList = Kelas::bySemester((int) $semester['id']);
        $tingkatList = array_values(array_unique(array_map(static fn ($k) => (int) $k['tingkat'], $kelasList)));
        sort($tingkatList);
        $kelas = null;
        foreach ($kelasList as $k) {
            if ((int) $k['id'] === $kelasId) {
                $kelas = $k;
            }
        }
        if ($kelas !== null) {
            $tingkat = 0; // kelas dipilih: filter tingkat diabaikan
        } elseif (!in_array($tingkat, $tingkatList, true)) {
            $tingkat = 0;
        }
        return [
            'semesterList' => $daftar,
            'semester'     => $semester,
            'dari'         => $dari,
            'sampai'       => $sampai,
            // batas hitung: tidak melewati hari ini
            'akhir'        => min($sampai, today()),
            'tingkat'      => $tingkat,
            'tingkatList'  => $tingkatList,
            'kelas'        => $kelas,
            'kelasList'    => $kelasList,
        ];
    }

    public static function query(array $f): array
    {
        return array_filter([
            'semester' => (int) $f['semester']['id'],
            'dari'     => $f['dari'],
            'sampai'   => $f['sampai'],
            'tingkat'  => $f['tingkat'] ?: null,
            'kelas'    => $f['kelas'] !== null ? (int) $f['kelas']['id'] : null,
        ], static fn ($v) => $v !== null);
    }

    public static function labelFilter(array $f): array
    {
        return [
            'Semester' => Semester::label($f['semester']) . ' (' . ucfirst($f['semester']['status']) . ')',
            'Periode'  => tanggal_indo($f['dari']) . ' s.d. ' . tanggal_indo($f['sampai']),
            'Tingkat'  => $f['tingkat'] ? romawi($f['tingkat']) : 'Semua',
            'Kelas'    => $f['kelas'] !== null ? $f['kelas']['nama'] : 'Semua',
        ];
    }

    private static function kunciFilter(array $f): array
    {
        return [(int) $f['semester']['id'], $f['dari'], $f['sampai'], $f['akhir'], $f['tingkat'],
            $f['kelas'] !== null ? (int) $f['kelas']['id'] : 0];
    }

    /**
     * CTE kalender: ef (hari efektif), kls (kelas terfilter), slot (jam seharusnya), har (harian seharusnya).
     *
     * @return array{0:string, 1:array}
     */
    private static function cte(array $f): array
    {
        $p = [
            'c_a' => $f['dari'], 'c_b' => $f['akhir'], 'c_b2' => $f['akhir'],
            'c_s1' => (int) $f['semester']['id'], 'c_s2' => (int) $f['semester']['id'], 'c_s3' => (int) $f['semester']['id'],
            'c_today' => today(), 'c_now' => now()->format('H:i:s'),
        ];
        $kelasFilter = '';
        if ($f['kelas'] !== null) {
            $kelasFilter = ' AND id = :c_k';
            $p['c_k'] = (int) $f['kelas']['id'];
        } elseif ($f['tingkat']) {
            $kelasFilter = ' AND tingkat = :c_t';
            $p['c_t'] = (int) $f['tingkat'];
        }
        $sql = "WITH RECURSIVE tgl (t) AS (
                    SELECT CAST(:c_a AS DATE)
                    UNION ALL
                    SELECT t + INTERVAL 1 DAY FROM tgl WHERE t < :c_b
                ),
                ef AS (
                    SELECT t FROM tgl
                     WHERE t <= :c_b2
                       AND NOT EXISTS (SELECT 1 FROM hari_libur hl WHERE hl.tanggal = tgl.t)
                       AND EXISTS (SELECT 1 FROM jam_pelajaran jx WHERE jx.semester_id = :c_s1 AND jx.hari = WEEKDAY(tgl.t) + 1)
                ),
                kls AS (
                    SELECT id, nama, tingkat, wali_kelas_id FROM kelas WHERE semester_id = :c_s2$kelasFilter
                ),
                slot AS (
                    SELECT j.kelas_id, ef.t AS tanggal, j.jam_ke, j.id AS jadwal_id, j.guru_id, j.mapel_id
                      FROM ef
                      JOIN jadwal j ON j.semester_id = :c_s3 AND j.hari = WEEKDAY(ef.t) + 1
                       AND (j.berlaku_mulai IS NULL OR j.berlaku_mulai <= ef.t)
                       AND (j.berlaku_sampai IS NULL OR j.berlaku_sampai >= ef.t)
                      JOIN kls ON kls.id = j.kelas_id
                      JOIN jam_pelajaran jp ON jp.semester_id = j.semester_id AND jp.hari = j.hari AND jp.jam_ke = j.jam_ke
                     WHERE ef.t < :c_today OR jp.jam_selesai <= :c_now
                ),
                har AS (
                    SELECT kls.id AS kelas_id, ef.t AS tanggal FROM ef CROSS JOIN kls
                ) ";
        return [$sql, $p];
    }

    // -----------------------------------------------------------------
    // Tab 1: Keaktifan pengisian
    // -----------------------------------------------------------------

    public static function keaktifan(array $f): array
    {
        return self::cache($f, 'keaktifan', [], static fn () => self::hitungKeaktifan($f));
    }

    private static function hitungKeaktifan(array $f): array
    {
        [$cte, $p] = self::cte($f);
        $agregat = "COUNT(*) AS seharusnya, COUNT(s.id) AS terisi,
                    SUM(s.id IS NOT NULL AND DATE(s.created_at) = s.tanggal) AS tepat,
                    SUM(s.peran_pengisi = 'guru_mapel') AS p_guru,
                    SUM(s.peran_pengisi = 'sekretaris') AS p_sekretaris,
                    SUM(s.peran_pengisi IN ('wali_kelas', 'admin')) AS p_wali";
        $joinJam = "LEFT JOIN sesi_kehadiran s ON s.kelas_id = slot.kelas_id AND s.tanggal = slot.tanggal
                                   AND s.jenis = 'per_jam' AND s.jam_ke = slot.jam_ke";
        $joinHar = "LEFT JOIN sesi_kehadiran s ON s.kelas_id = har.kelas_id AND s.tanggal = har.tanggal
                                   AND s.jenis = 'harian' AND s.jam_ke = 0";

        $jam = self::perKunci(Database::fetchAll("$cte SELECT slot.kelas_id AS k, $agregat FROM slot $joinJam GROUP BY slot.kelas_id", $p));
        $har = self::perKunci(Database::fetchAll("$cte SELECT har.kelas_id AS k, $agregat FROM har $joinHar GROUP BY har.kelas_id", $p));

        $ambangRajin = Pengaturan::int('ambang_rajin', 90);
        $ambangCukup = Pengaturan::int('ambang_cukup', 70);
        $kelas = [];
        $total = array_fill_keys(['jam_seharusnya', 'jam_terisi', 'harian_seharusnya', 'harian_terisi', 'tepat', 'p_guru', 'p_sekretaris', 'p_wali'], 0);
        foreach (self::kelasTerfilter($f) as $k) {
            $id = (int) $k['id'];
            $j = $jam[$id] ?? null;
            $h = $har[$id] ?? null;
            $r = [
                'id'                => $id,
                'nama'              => $k['nama'],
                'tingkat'           => (int) $k['tingkat'],
                'wali'              => $k['wali_nama'] ?? '-',
                'jam_seharusnya'    => (int) ($j['seharusnya'] ?? 0),
                'jam_terisi'        => (int) ($j['terisi'] ?? 0),
                'harian_seharusnya' => (int) ($h['seharusnya'] ?? 0),
                'harian_terisi'     => (int) ($h['terisi'] ?? 0),
                'tepat'             => (int) ($j['tepat'] ?? 0) + (int) ($h['tepat'] ?? 0),
                'p_guru'            => (int) ($j['p_guru'] ?? 0) + (int) ($h['p_guru'] ?? 0),
                'p_sekretaris'      => (int) ($j['p_sekretaris'] ?? 0) + (int) ($h['p_sekretaris'] ?? 0),
                'p_wali'            => (int) ($j['p_wali'] ?? 0) + (int) ($h['p_wali'] ?? 0),
            ];
            foreach ($total as $key => $_) {
                $total[$key] += $r[$key];
            }
            $kelas[] = self::lengkapiPengisian($r, $ambangRajin, $ambangCukup);
        }
        usort($kelas, static fn ($a, $b) => [$b['persen'] ?? -1, $b['persen_jam'] ?? -1, $a['nama']] <=> [$a['persen'] ?? -1, $a['persen_jam'] ?? -1, $b['nama']]);
        foreach ($kelas as $i => &$r) {
            $r['peringkat'] = $i + 1;
        }
        unset($r);
        $total = self::lengkapiPengisian($total, $ambangRajin, $ambangCukup);

        // Keaktifan guru mapel.
        $guru = [];
        foreach (Database::fetchAll(
            "$cte SELECT slot.guru_id, g.nama, $agregat
               FROM slot $joinJam JOIN guru g ON g.id = slot.guru_id
              GROUP BY slot.guru_id, g.nama ORDER BY g.nama",
            $p
        ) as $g) {
            $n = (int) $g['seharusnya'];
            $guru[] = [
                'nama'           => $g['nama'],
                'seharusnya'     => $n,
                'sendiri'        => self::pct((int) $g['p_guru'], $n),
                'sekretaris'     => self::pct((int) $g['p_sekretaris'], $n),
                'wali'           => self::pct((int) $g['p_wali'], $n),
                'belum'          => self::pct($n - (int) $g['terisi'], $n),
                'jumlah_belum'   => $n - (int) $g['terisi'],
            ];
        }

        // Tren pengisian per minggu (Senin).
        $minggu = 'DATE_SUB(%s.tanggal, INTERVAL WEEKDAY(%s.tanggal) DAY)';
        $trenJam = self::perKunci(Database::fetchAll(
            "$cte SELECT " . sprintf($minggu, 'slot', 'slot') . " AS k, COUNT(*) AS seharusnya, COUNT(s.id) AS terisi FROM slot $joinJam GROUP BY k",
            $p
        ), false);
        $trenHar = self::perKunci(Database::fetchAll(
            "$cte SELECT " . sprintf($minggu, 'har', 'har') . " AS k, COUNT(*) AS seharusnya, COUNT(s.id) AS terisi FROM har $joinHar GROUP BY k",
            $p
        ), false);
        $tren = [];
        $kunci = array_unique(array_merge(array_keys($trenJam), array_keys($trenHar)));
        sort($kunci);
        foreach ($kunci as $k) {
            $js = (int) ($trenJam[$k]['seharusnya'] ?? 0);
            $jt = (int) ($trenJam[$k]['terisi'] ?? 0);
            $hs = (int) ($trenHar[$k]['seharusnya'] ?? 0);
            $ht = (int) ($trenHar[$k]['terisi'] ?? 0);
            $tren[] = [
                'minggu'     => $k,
                'label'      => self::labelMinggu($k),
                'persen_jam' => self::pct($jt, $js),
                'persen_har' => self::pct($ht, $hs),
                'persen'     => self::pct($jt + $ht, $js + $hs),
            ];
        }

        // Akun guru & sekretaris aktif (tidak terpengaruh filter).
        $akun = Database::fetch(
            "SELECT SUM(last_login_at IS NULL) AS belum_login, SUM(wajib_ganti_password = 1) AS belum_ganti, COUNT(*) AS total
               FROM users WHERE aktif = 1 AND tipe IN ('guru', 'siswa')"
        );

        return [
            'kelas'  => $kelas,
            'total'  => $total,
            'guru'   => $guru,
            'tren'   => $tren,
            'akun'   => ['belum_login' => (int) ($akun['belum_login'] ?? 0), 'belum_ganti' => (int) ($akun['belum_ganti'] ?? 0), 'total' => (int) ($akun['total'] ?? 0)],
            'ambang' => ['rajin' => $ambangRajin, 'cukup' => $ambangCukup],
        ];
    }

    private static function lengkapiPengisian(array $r, int $rajin, int $cukup): array
    {
        $seharusnya = $r['jam_seharusnya'] + $r['harian_seharusnya'];
        $terisi = $r['jam_terisi'] + $r['harian_terisi'];
        $r['persen_jam'] = self::pct($r['jam_terisi'], $r['jam_seharusnya']);
        $r['persen_harian'] = self::pct($r['harian_terisi'], $r['harian_seharusnya']);
        $r['persen'] = self::pct($terisi, $seharusnya);
        $r['persen_tepat'] = self::pct($r['tepat'], $terisi);
        $r['komposisi'] = [
            'guru'       => self::pct($r['p_guru'], $terisi),
            'sekretaris' => self::pct($r['p_sekretaris'], $terisi),
            'wali'       => self::pct($r['p_wali'], $terisi),
        ];
        $r['belum'] = $seharusnya - $terisi;
        $r['belum_jam'] = $r['jam_seharusnya'] - $r['jam_terisi'];
        $r['belum_harian'] = $r['harian_seharusnya'] - $r['harian_terisi'];
        $r['label'] = $r['persen'] === null ? '-' : ($r['persen'] >= $rajin ? 'Rajin' : ($r['persen'] >= $cukup ? 'Cukup' : 'Kurang'));
        return $r;
    }

    /**
     * Daftar sesi belum diisi (drill-down): per jam dan harian.
     *
     * @param string $jenis '' | 'per_jam' | 'harian'
     * @return array{baris:list<array>, total:int}
     */
    public static function belumDiisi(array $f, string $jenis, int $guruId, ?int $limit, int $offset = 0): array
    {
        [$cte, $p] = self::cte($f);
        $sql = "$cte SELECT b.*, k.nama AS kelas_nama
                  FROM (
                        SELECT slot.tanggal, slot.kelas_id, slot.jam_ke, 'per_jam' AS jenis, m.nama AS mapel, g.nama AS guru, slot.guru_id
                          FROM slot
                          JOIN mapel m ON m.id = slot.mapel_id
                          JOIN guru g ON g.id = slot.guru_id
                          LEFT JOIN sesi_kehadiran s ON s.kelas_id = slot.kelas_id AND s.tanggal = slot.tanggal AND s.jenis = 'per_jam' AND s.jam_ke = slot.jam_ke
                         WHERE s.id IS NULL
                        UNION ALL
                        SELECT har.tanggal, har.kelas_id, 0, 'harian', NULL, gw.nama, kls.wali_kelas_id
                          FROM har
                          JOIN kls ON kls.id = har.kelas_id
                          LEFT JOIN guru gw ON gw.id = kls.wali_kelas_id
                          LEFT JOIN sesi_kehadiran s ON s.kelas_id = har.kelas_id AND s.tanggal = har.tanggal AND s.jenis = 'harian' AND s.jam_ke = 0
                         WHERE s.id IS NULL
                       ) b
                  JOIN kelas k ON k.id = b.kelas_id
                 WHERE 1 = 1";
        if (in_array($jenis, ['per_jam', 'harian'], true)) {
            $sql .= ' AND b.jenis = :b_jenis';
            $p['b_jenis'] = $jenis;
        }
        if ($guruId > 0) {
            $sql .= ' AND b.guru_id = :b_guru';
            $p['b_guru'] = $guruId;
        }
        $total = (int) Database::value('SELECT COUNT(*) FROM (' . $sql . ') x', $p);
        $sql .= ' ORDER BY b.tanggal DESC, k.tingkat, k.nama, b.jam_ke';
        if ($limit !== null) {
            $sql .= ' LIMIT :b_lim OFFSET :b_off';
            $p['b_lim'] = $limit;
            $p['b_off'] = $offset;
        }
        return ['baris' => Database::fetchAll($sql, $p), 'total' => $total];
    }

    /**
     * Guru yang punya jadwal di semester (untuk filter drill-down).
     */
    public static function guruSemester(int $semesterId): array
    {
        return Database::fetchAll(
            'SELECT DISTINCT g.id, g.nama FROM jadwal j JOIN guru g ON g.id = j.guru_id WHERE j.semester_id = :s
             UNION SELECT DISTINCT g.id, g.nama FROM kelas k JOIN guru g ON g.id = k.wali_kelas_id WHERE k.semester_id = :s2
             ORDER BY nama',
            ['s' => $semesterId, 's2' => $semesterId]
        );
    }

    // -----------------------------------------------------------------
    // Tab 2: Rekap absensi
    // -----------------------------------------------------------------

    public static function absensi(array $f): array
    {
        return self::cache($f, 'absensi', [], static fn () => self::hitungAbsensi($f));
    }

    private static function hitungAbsensi(array $f): array
    {
        [$cte, $p] = self::cte($f);
        $semId = (int) $f['semester']['id'];
        $ph = $p + Kehadiran::paramHarianEfektif($semId, $f['dari'], $f['akhir']);
        $harian = Kehadiran::sqlHarianEfektif();

        $anggota = self::perKunci(Database::fetchAll(
            "$cte SELECT a.kelas_id AS k, COUNT(*) AS n FROM anggota_kelas a JOIN kls ON kls.id = a.kelas_id GROUP BY a.kelas_id",
            $p
        ));
        $hariTerisi = self::perKunci(Database::fetchAll(
            "$cte SELECT s.kelas_id AS k, COUNT(DISTINCT s.tanggal) AS n
               FROM sesi_kehadiran s JOIN kls ON kls.id = s.kelas_id JOIN ef ON ef.t = s.tanggal
              GROUP BY s.kelas_id",
            $p
        ));
        $statusHari = [];
        foreach (Database::fetchAll(
            "$cte SELECT h.kelas_id, h.status, COUNT(*) AS n FROM $harian h JOIN kls ON kls.id = h.kelas_id JOIN ef ON ef.t = h.tanggal GROUP BY h.kelas_id, h.status",
            $ph
        ) as $row) {
            $statusHari[(int) $row['kelas_id']][$row['status']] = (int) $row['n'];
        }
        $statusJam = [];
        foreach (Database::fetchAll(
            "$cte SELECT s.kelas_id, k.status, COUNT(*) AS n
               FROM sesi_kehadiran s JOIN kehadiran k ON k.sesi_id = s.id JOIN kls ON kls.id = s.kelas_id JOIN ef ON ef.t = s.tanggal
              WHERE s.jenis = 'per_jam' GROUP BY s.kelas_id, k.status",
            $p
        ) as $row) {
            $statusJam[(int) $row['kelas_id']][$row['status']] = (int) $row['n'];
        }

        // Tingkat pengisian (catatan < 70%).
        $pengisian = [];
        foreach (self::keaktifan($f)['kelas'] as $k) {
            $pengisian[$k['id']] = $k['persen'];
        }

        $kelas = [];
        $tingkat = [];
        $nol = ['siswa_hari' => 0, 'tidak' => 0, 'S' => 0, 'I' => 0, 'A' => 0, 'D' => 0, 'C' => 0];
        $total = $nol;
        foreach (self::kelasTerfilter($f) as $k) {
            $id = (int) $k['id'];
            $r = $nol;
            $r['siswa_hari'] = (int) ($anggota[$id]['n'] ?? 0) * (int) ($hariTerisi[$id]['n'] ?? 0);
            foreach (['S', 'I', 'A', 'D'] as $st) {
                $r[$st] = $statusHari[$id][$st] ?? 0;
                $r['tidak'] += $r[$st];
            }
            $r['C'] = $statusJam[$id]['C'] ?? 0;
            $t = (int) $k['tingkat'];
            $tingkat[$t] ??= $nol + ['tingkat' => $t, 'label' => romawi($t)];
            foreach ($nol as $key => $_) {
                $total[$key] += $r[$key];
                $tingkat[$t][$key] += $r[$key];
            }
            $kelas[] = $r + [
                'id'           => $id,
                'nama'         => $k['nama'],
                'tingkat'      => $t,
                'jumlah_siswa' => (int) ($anggota[$id]['n'] ?? 0),
                'hari_terisi'  => (int) ($hariTerisi[$id]['n'] ?? 0),
                'persen'       => self::pctHadir($r['siswa_hari'], $r['tidak']),
                'pengisian'    => $pengisian[$id] ?? null,
                'catatan'      => isset($pengisian[$id]) && $pengisian[$id] !== null && $pengisian[$id] < 70,
            ];
        }
        usort($kelas, static fn ($a, $b) => [$b['persen'] ?? -1, $a['nama']] <=> [$a['persen'] ?? -1, $b['nama']]);
        ksort($tingkat);
        foreach ($tingkat as &$t) {
            $t['persen'] = self::pctHadir($t['siswa_hari'], $t['tidak']);
        }
        unset($t);
        $total['persen'] = self::pctHadir($total['siswa_hari'], $total['tidak']);

        // Hari ini (semester aktif, hari ini dalam rentang semester).
        $hariIni = null;
        $sem = $f['semester'];
        if ($sem['status'] === 'aktif' && today() >= $sem['tgl_mulai'] && today() <= $sem['tgl_selesai']) {
            $hariIni = ['S' => 0, 'I' => 0, 'A' => 0, 'D' => 0, 'C' => 0];
            [$cteH, $pH] = self::cte(['dari' => today(), 'akhir' => today()] + $f);
            foreach (Database::fetchAll(
                "$cteH SELECT h.status, COUNT(*) AS n FROM $harian h JOIN kls ON kls.id = h.kelas_id GROUP BY h.status",
                $pH + Kehadiran::paramHarianEfektif($semId, today(), today())
            ) as $row) {
                $hariIni[$row['status']] = (int) $row['n'];
            }
            $hariIni['C'] = (int) Database::value(
                "$cteH SELECT COUNT(*) FROM sesi_kehadiran s JOIN kehadiran k ON k.sesi_id = s.id AND k.status = 'C'
                   JOIN kls ON kls.id = s.kelas_id WHERE s.jenis = 'per_jam' AND s.tanggal = :hi_t",
                $pH + ['hi_t' => today()]
            );
        }

        // Pola hari (Senin-Sabtu).
        $polaSiswaHari = self::perKunci(Database::fetchAll(
            "$cte SELECT WEEKDAY(d.tanggal) + 1 AS k, SUM(ang.n) AS siswa_hari, COUNT(DISTINCT d.tanggal) AS hari
               FROM (SELECT DISTINCT s.kelas_id, s.tanggal FROM sesi_kehadiran s JOIN kls ON kls.id = s.kelas_id JOIN ef ON ef.t = s.tanggal) d
               JOIN (SELECT kelas_id, COUNT(*) AS n FROM anggota_kelas GROUP BY kelas_id) ang ON ang.kelas_id = d.kelas_id
              GROUP BY k",
            $p
        ));
        $polaTidak = self::perKunci(Database::fetchAll(
            "$cte SELECT WEEKDAY(h.tanggal) + 1 AS k, COUNT(*) AS n FROM $harian h JOIN kls ON kls.id = h.kelas_id JOIN ef ON ef.t = h.tanggal GROUP BY k",
            $ph
        ));
        $polaHari = [];
        foreach (range(1, 6) as $h) {
            $sh = (int) ($polaSiswaHari[$h]['siswa_hari'] ?? 0);
            $n = (int) ($polaTidak[$h]['n'] ?? 0);
            $jumlahHari = (int) ($polaSiswaHari[$h]['hari'] ?? 0);
            $polaHari[] = [
                'hari'      => $h,
                'label'     => nama_hari($h),
                'persen'    => self::pct($n, $sh),
                'rata_rata' => $jumlahHari > 0 ? round($n / $jumlahHari, 1) : null,
                'hari_data' => $jumlahHari,
            ];
        }

        // Pola jam (C & A per jam ke-n).
        $polaJamRows = self::perKunci(Database::fetchAll(
            "$cte SELECT s.jam_ke AS k, SUM(k.status = 'C') AS c, SUM(k.status = 'A') AS a
               FROM sesi_kehadiran s JOIN kehadiran k ON k.sesi_id = s.id JOIN kls ON kls.id = s.kelas_id JOIN ef ON ef.t = s.tanggal
              WHERE s.jenis = 'per_jam' GROUP BY s.jam_ke",
            $p
        ));
        $polaJam = [];
        foreach (range(1, 10) as $j) {
            $polaJam[] = ['jam_ke' => $j, 'C' => (int) ($polaJamRows[$j]['c'] ?? 0), 'A' => (int) ($polaJamRows[$j]['a'] ?? 0)];
        }

        // Siswa perlu perhatian.
        $alpa = Database::fetchAll(
            "$cte SELECT si.id, si.nama, kls.nama AS kelas, COUNT(*) AS jumlah
               FROM $harian h JOIN kls ON kls.id = h.kelas_id JOIN ef ON ef.t = h.tanggal JOIN siswa si ON si.id = h.siswa_id
              WHERE h.status = 'A' GROUP BY si.id, si.nama, kls.nama ORDER BY jumlah DESC, si.nama LIMIT 10",
            $ph
        );
        $cabut = Database::fetchAll(
            "$cte SELECT si.id, si.nama, kls.nama AS kelas, COUNT(*) AS jumlah
               FROM sesi_kehadiran s JOIN kehadiran k ON k.sesi_id = s.id AND k.status = 'C'
               JOIN kls ON kls.id = s.kelas_id JOIN ef ON ef.t = s.tanggal JOIN siswa si ON si.id = k.siswa_id
              WHERE s.jenis = 'per_jam' GROUP BY si.id, si.nama, kls.nama ORDER BY jumlah DESC, si.nama LIMIT 10",
            $p
        );

        return [
            'kelas'     => $kelas,
            'tingkat'   => array_values($tingkat),
            'total'     => $total,
            'hari_ini'  => $hariIni,
            'komposisi' => ['S' => $total['S'], 'I' => $total['I'], 'A' => $total['A'], 'D' => $total['D'], 'C' => $total['C']],
            'pola_hari' => $polaHari,
            'pola_jam'  => $polaJam,
            'alpa'      => $alpa,
            'cabut'     => $cabut,
        ];
    }

    /**
     * Tren persentase kehadiran per hari / minggu / bulan.
     */
    public static function trenKehadiran(array $f, string $periode): array
    {
        $periode = isset(self::TREN_PERIODE[$periode]) ? $periode : 'minggu';
        return self::cache($f, 'tren_kehadiran', [$periode], static function () use ($f, $periode) {
            [$cte, $p] = self::cte($f);
            $grp = static fn (string $kol) => match ($periode) {
                'hari'   => "$kol",
                'minggu' => "DATE_SUB($kol, INTERVAL WEEKDAY($kol) DAY)",
                default  => "DATE_FORMAT($kol, '%Y-%m-01')",
            };
            $siswaHari = self::perKunci(Database::fetchAll(
                "$cte SELECT " . $grp('d.tanggal') . " AS k, SUM(ang.n) AS n
                   FROM (SELECT DISTINCT s.kelas_id, s.tanggal FROM sesi_kehadiran s JOIN kls ON kls.id = s.kelas_id JOIN ef ON ef.t = s.tanggal) d
                   JOIN (SELECT kelas_id, COUNT(*) AS n FROM anggota_kelas GROUP BY kelas_id) ang ON ang.kelas_id = d.kelas_id
                  GROUP BY k",
                $p
            ), false);
            $tidak = self::perKunci(Database::fetchAll(
                "$cte SELECT " . $grp('h.tanggal') . ' AS k, COUNT(*) AS n FROM ' . Kehadiran::sqlHarianEfektif() . ' h
                   JOIN kls ON kls.id = h.kelas_id JOIN ef ON ef.t = h.tanggal GROUP BY k',
                $p + Kehadiran::paramHarianEfektif((int) $f['semester']['id'], $f['dari'], $f['akhir'])
            ), false);
            ksort($siswaHari);
            $hasil = [];
            foreach ($siswaHari as $k => $row) {
                $label = match ($periode) {
                    'hari'   => tanggal_indo($k),
                    'minggu' => self::labelMinggu($k),
                    default  => nama_bulan((int) substr($k, 5, 2)) . ' ' . substr($k, 0, 4),
                };
                $hasil[] = ['periode' => $k, 'label' => $label, 'persen' => self::pctHadir((int) $row['n'], (int) ($tidak[$k]['n'] ?? 0))];
            }
            return $hasil;
        });
    }

    /**
     * Riwayat ketidakhadiran satu siswa dalam periode filter (harian & per jam).
     */
    public static function riwayatSiswa(int $siswaId, array $f): array
    {
        $semId = (int) $f['semester']['id'];
        $harian = Database::fetchAll(
            "SELECT h.tanggal, h.status, kh.keterangan,
                    CASE WHEN sh.id IS NULL THEN 'Dari input per jam' ELSE 'Input harian' END AS sumber
               FROM " . Kehadiran::sqlHarianEfektif() . " h
               LEFT JOIN sesi_kehadiran sh ON sh.kelas_id = h.kelas_id AND sh.tanggal = h.tanggal AND sh.jenis = 'harian'
               LEFT JOIN kehadiran kh ON kh.sesi_id = sh.id AND kh.siswa_id = h.siswa_id
              WHERE h.siswa_id = :si
              ORDER BY h.tanggal DESC",
            ['si' => $siswaId] + Kehadiran::paramHarianEfektif($semId, $f['dari'], $f['akhir'])
        );
        $jam = Database::fetchAll(
            "SELECT s.tanggal, s.jam_ke, k.status, k.keterangan, s.peran_pengisi, m.nama AS mapel
               FROM sesi_kehadiran s
               JOIN kehadiran k ON k.sesi_id = s.id
               LEFT JOIN jadwal j ON j.id = s.jadwal_id
               LEFT JOIN mapel m ON m.id = j.mapel_id
              WHERE k.siswa_id = :si AND s.semester_id = :s AND s.jenis = 'per_jam' AND s.tanggal BETWEEN :a AND :b
              ORDER BY s.tanggal DESC, s.jam_ke",
            ['si' => $siswaId, 's' => $semId, 'a' => $f['dari'], 'b' => $f['akhir']]
        );
        return ['harian' => $harian, 'jam' => $jam];
    }

    // -----------------------------------------------------------------

    private static function kelasTerfilter(array $f): array
    {
        return array_values(array_filter($f['kelasList'], static function ($k) use ($f) {
            if ($f['kelas'] !== null) {
                return (int) $k['id'] === (int) $f['kelas']['id'];
            }
            return !$f['tingkat'] || (int) $k['tingkat'] === (int) $f['tingkat'];
        }));
    }

    private static function perKunci(array $rows, bool $int = true): array
    {
        $hasil = [];
        foreach ($rows as $r) {
            $hasil[$int ? (int) $r['k'] : (string) $r['k']] = $r;
        }
        return $hasil;
    }

    private static function pct(int $bagian, int $total): ?float
    {
        return $total > 0 ? round($bagian / $total * 100, 1) : null;
    }

    private static function pctHadir(int $siswaHari, int $tidak): ?float
    {
        return $siswaHari > 0 ? round(($siswaHari - $tidak) / $siswaHari * 100, 1) : null;
    }

    private static function labelMinggu(string $senin): string
    {
        $d = new \DateTimeImmutable($senin);
        return (int) $d->format('j') . ' ' . mb_substr(nama_bulan((int) $d->format('n')), 0, 3) . ' ' . $d->format('Y');
    }
}
