<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\AnggotaKelas;
use App\Models\AuditLog;
use App\Models\Kelas;
use App\Models\KenaikanDraft;
use App\Models\Semester;
use RuntimeException;

/**
 * Wizard kenaikan kelas (hanya saat ganti tahun ajaran).
 *
 * Pilihan disimpan di kenaikan_draft (per siswa) sehingga bisa dilanjutkan kapan saja.
 * Tidak ada pengisian otomatis berdasarkan nama kelas: semua tujuan KOSONG sampai admin memilih.
 * Pilihan per siswa (diatur_per_siswa = 1) selalu mengalahkan pilihan per kelas.
 */
final class KenaikanKelasService
{
    /**
     * Menyelaraskan draft dengan anggota kelas semester sumber:
     *  - siswa aktif yang belum ada di draft ditambahkan (tujuan kosong);
     *  - siswa yang tidak lagi menjadi anggota semester sumber dihapus dari draft;
     *  - kelas asal mengikuti penempatan terbaru;
     *  - tujuan ke kelas yang sudah dihapus dikosongkan.
     */
    public static function sinkronkan(array $baru, array $sumber): void
    {
        $p = ['baru' => (int) $baru['id'], 'sumber' => (int) $sumber['id']];
        Database::transaction(function () use ($p) {
            Database::execute(
                'DELETE d FROM kenaikan_draft d
                  LEFT JOIN anggota_kelas a ON a.siswa_id = d.siswa_id AND a.semester_id = :sumber
                 WHERE d.semester_baru_id = :baru AND a.id IS NULL',
                $p
            );
            Database::execute(
                'UPDATE kenaikan_draft d
                   JOIN anggota_kelas a ON a.siswa_id = d.siswa_id AND a.semester_id = :sumber
                    SET d.kelas_asal_id = a.kelas_id
                  WHERE d.semester_baru_id = :baru AND d.kelas_asal_id <> a.kelas_id',
                $p
            );
            Database::execute(
                "INSERT IGNORE INTO kenaikan_draft (semester_baru_id, siswa_id, kelas_asal_id, tujuan, kelas_tujuan_id, diatur_per_siswa)
                 SELECT :baru, a.siswa_id, a.kelas_id, NULL, NULL, 0
                   FROM anggota_kelas a JOIN siswa s ON s.id = a.siswa_id
                  WHERE a.semester_id = :sumber AND s.status = 'aktif'",
                $p
            );
            Database::execute(
                "UPDATE kenaikan_draft SET tujuan = NULL, updated_at = NOW()
                  WHERE semester_baru_id = :baru AND tujuan IN ('kelas', 'tinggal_kelas') AND kelas_tujuan_id IS NULL",
                ['baru' => $p['baru']]
            );
        });
    }

    /**
     * Daftar kelas lama + jumlah siswa + pilihan per kelas saat ini.
     */
    public static function daftarKelasAsal(array $baru, array $sumber): array
    {
        $draft = KenaikanDraft::bySemester((int) $baru['id']);
        $perKelas = [];
        foreach ($draft as $d) {
            $perKelas[(int) $d['kelas_asal_id']][] = $d;
        }
        $hasil = [];
        foreach (Kelas::bySemester((int) $sumber['id']) as $k) {
            $rows = $perKelas[(int) $k['id']] ?? [];
            $ikutKelas = array_filter($rows, static fn ($r) => (int) $r['diatur_per_siswa'] === 0);
            $pilihan = '';
            if ($ikutKelas !== []) {
                $nilai = array_unique(array_map([self::class, 'nilaiPilihan'], $ikutKelas));
                $pilihan = count($nilai) === 1 ? (string) reset($nilai) : '';
            }
            $hasil[] = $k + [
                'jumlah_draft' => count($rows),
                'per_siswa'    => count($rows) - count($ikutKelas),
                'tanpa_tujuan' => count(array_filter($rows, static fn ($r) => $r['tujuan'] === null && $r['siswa_status'] === 'aktif')),
                'pilihan'      => $pilihan,
            ];
        }
        return $hasil;
    }

    /**
     * Nilai dropdown dari satu baris draft: '' | 'lulus' | 'pindah' | 'keluar' | 'kelas:ID' | 'tinggal:ID'.
     */
    public static function nilaiPilihan(array $row): string
    {
        return match ($row['tujuan']) {
            null            => '',
            'kelas'         => 'kelas:' . $row['kelas_tujuan_id'],
            'tinggal_kelas' => 'tinggal:' . $row['kelas_tujuan_id'],
            default         => (string) $row['tujuan'],
        };
    }

    /**
     * Menyimpan pilihan per kelas. Nilai: '' (kosong), 'lulus', atau 'kelas:ID'.
     *
     * @param array<int, string> $pilihan kelas_asal_id => nilai
     */
    public static function simpanPerKelas(array $baru, array $pilihan): void
    {
        self::pastikanDraft($baru);
        $kelasBaru = self::kelasBaruValid((int) $baru['id']);
        Database::transaction(function () use ($baru, $pilihan, $kelasBaru) {
            foreach ($pilihan as $kelasAsalId => $nilai) {
                [$tujuan, $kelasId] = self::uraikan((string) $nilai, $kelasBaru, null, ['lulus']);
                KenaikanDraft::setTujuanKelas((int) $baru['id'], (int) $kelasAsalId, $tujuan, $kelasId);
            }
        });
    }

    /**
     * Menyimpan pilihan per siswa untuk satu kelas asal.
     * Nilai: '' (ikuti pilihan kelas), 'kelas:ID', 'tinggal:ID', 'lulus', 'pindah', 'keluar'.
     *
     * @param array<int, string> $pilihan siswa_id => nilai
     */
    public static function simpanPerSiswa(array $baru, array $kelasAsal, array $pilihan): void
    {
        self::pastikanDraft($baru);
        $baruId = (int) $baru['id'];
        $kelasBaru = self::kelasBaruValid($baruId);
        $draft = [];
        foreach (KenaikanDraft::bySemester($baruId, (int) $kelasAsal['id']) as $d) {
            $draft[(int) $d['siswa_id']] = $d;
        }
        // Pilihan kelas saat ini (dari siswa yang mengikuti kelas) untuk siswa yang dikembalikan ke "ikuti kelas".
        $ikut = array_filter($draft, static fn ($r) => (int) $r['diatur_per_siswa'] === 0);
        $nilaiKelas = array_unique(array_map([self::class, 'nilaiPilihan'], $ikut));
        $pilihanKelas = count($nilaiKelas) === 1 ? (string) reset($nilaiKelas) : '';

        Database::transaction(function () use ($baruId, $pilihan, $draft, $kelasBaru, $kelasAsal, $pilihanKelas) {
            foreach ($pilihan as $siswaId => $nilai) {
                if (!isset($draft[(int) $siswaId])) {
                    continue;
                }
                $nilai = (string) $nilai;
                if ($nilai === '') {
                    [$tujuan, $kelasId] = self::uraikan($pilihanKelas, $kelasBaru, null, ['lulus']);
                    KenaikanDraft::setTujuan($baruId, (int) $siswaId, $tujuan, $kelasId, false);
                    continue;
                }
                [$tujuan, $kelasId] = self::uraikan($nilai, $kelasBaru, (int) $kelasAsal['tingkat'], ['lulus', 'pindah', 'keluar']);
                KenaikanDraft::setTujuan($baruId, (int) $siswaId, $tujuan, $kelasId, true);
            }
        });
    }

    /**
     * @param array<int, array> $kelasBaru id => kelas
     * @return array{0:?string, 1:?int}
     */
    private static function uraikan(string $nilai, array $kelasBaru, ?int $tingkatAsal, array $statusBoleh): array
    {
        if ($nilai === '') {
            return [null, null];
        }
        if (in_array($nilai, $statusBoleh, true)) {
            return [$nilai, null];
        }
        if (preg_match('/^(kelas|tinggal):([0-9]+)$/', $nilai, $m) && isset($kelasBaru[(int) $m[2]])) {
            if ($m[1] === 'tinggal') {
                if ($tingkatAsal === null || (int) $kelasBaru[(int) $m[2]]['tingkat'] !== $tingkatAsal) {
                    throw new RuntimeException('Tinggal kelas hanya boleh ke kelas dengan tingkat yang sama.');
                }
                return ['tinggal_kelas', (int) $m[2]];
            }
            return ['kelas', (int) $m[2]];
        }
        throw new RuntimeException('Pilihan tujuan tidak valid.');
    }

    private static function kelasBaruValid(int $baruId): array
    {
        $hasil = [];
        foreach (Kelas::bySemester($baruId) as $k) {
            $hasil[(int) $k['id']] = $k;
        }
        return $hasil;
    }

    private static function pastikanDraft(array $baru): void
    {
        if ($baru['status'] !== 'draft') {
            throw new RuntimeException('Kenaikan kelas hanya bisa diatur saat semester baru masih Draft.');
        }
    }

    /**
     * Ringkasan sebelum diproses.
     *
     * @return array{per_kelas:list<array>, lulus:int, tinggal:int, pindah:int, keluar:int, naik:int, tanpa_tujuan:int, total:int}
     */
    public static function ringkasan(array $baru): array
    {
        $hasil = ['per_kelas' => [], 'lulus' => 0, 'tinggal' => 0, 'pindah' => 0, 'keluar' => 0, 'naik' => 0, 'tanpa_tujuan' => 0, 'total' => 0];
        $perKelas = [];
        foreach (KenaikanDraft::bySemester((int) $baru['id']) as $d) {
            if ($d['tujuan'] === null) {
                if ($d['siswa_status'] === 'aktif') {
                    $hasil['tanpa_tujuan']++;
                    $hasil['total']++;
                }
                continue;
            }
            $hasil['total']++;
            switch ($d['tujuan']) {
                case 'kelas':
                case 'tinggal_kelas':
                    $id = (int) $d['kelas_tujuan_id'];
                    $perKelas[$id] ??= ['kelas' => $d['kelas_tujuan'], 'jumlah' => 0, 'naik' => 0, 'tinggal' => 0, 'asal' => []];
                    $perKelas[$id]['jumlah']++;
                    if ($d['tujuan'] === 'kelas') {
                        $perKelas[$id]['naik']++;
                        $hasil['naik']++;
                    } else {
                        $perKelas[$id]['tinggal']++;
                        $hasil['tinggal']++;
                    }
                    $perKelas[$id]['asal'][$d['kelas_asal']] = ($perKelas[$id]['asal'][$d['kelas_asal']] ?? 0) + 1;
                    break;
                default:
                    $hasil[$d['tujuan']]++;
            }
        }
        uasort($perKelas, static fn ($a, $b) => strnatcmp((string) $a['kelas'], (string) $b['kelas']));
        $hasil['per_kelas'] = array_values($perKelas);
        return $hasil;
    }

    /**
     * Memproses kenaikan kelas dalam satu transaksi:
     *  - membuat/memindahkan anggota_kelas di semester baru,
     *  - mengubah status siswa Lulus/Pindah/Keluar,
     *  - menghitung ulang nomor absen,
     *  - mencatat audit log.
     */
    public static function proses(array $baru, array $sumber): array
    {
        self::pastikanDraft($baru);
        self::sinkronkan($baru, $sumber);
        $baruId = (int) $baru['id'];
        if (KenaikanDraft::jumlahTanpaTujuan($baruId) > 0) {
            throw new RuntimeException('Masih ada siswa yang belum memiliki tujuan.');
        }
        $ringkas = self::ringkasan($baru);
        $kelasBaru = self::kelasBaruValid($baruId);

        Database::transaction(function () use ($baru, $sumber, $baruId, $kelasBaru, $ringkas) {
            $detail = [];
            foreach (KenaikanDraft::bySemester($baruId) as $d) {
                if ($d['tujuan'] === null) {
                    continue;
                }
                $siswaId = (int) $d['siswa_id'];
                if (in_array($d['tujuan'], ['kelas', 'tinggal_kelas'], true)) {
                    $kelasId = (int) $d['kelas_tujuan_id'];
                    if (!isset($kelasBaru[$kelasId])) {
                        throw new RuntimeException('Kelas tujuan untuk ' . $d['nama'] . ' tidak ditemukan.');
                    }
                    $ada = Database::value(
                        'SELECT id FROM anggota_kelas WHERE semester_id = :s AND siswa_id = :si',
                        ['s' => $baruId, 'si' => $siswaId]
                    );
                    if ($ada === null) {
                        Database::insert(
                            'INSERT INTO anggota_kelas (semester_id, kelas_id, siswa_id, no_absen) VALUES (:s, :k, :si, 0)',
                            ['s' => $baruId, 'k' => $kelasId, 'si' => $siswaId]
                        );
                    } else {
                        Database::execute('UPDATE anggota_kelas SET kelas_id = :k WHERE id = :id', ['k' => $kelasId, 'id' => (int) $ada]);
                    }
                    Database::execute("UPDATE siswa SET status = 'aktif' WHERE id = :id AND status <> 'aktif'", ['id' => $siswaId]);
                    $detail[] = [$siswaId, $d['tujuan'], $kelasId, $kelasBaru[$kelasId]['nama']];
                } else {
                    Database::execute('DELETE FROM anggota_kelas WHERE semester_id = :s AND siswa_id = :si', ['s' => $baruId, 'si' => $siswaId]);
                    Database::execute('UPDATE siswa SET status = :st WHERE id = :id', ['st' => $d['tujuan'], 'id' => $siswaId]);
                    $detail[] = [$siswaId, $d['tujuan'], null, null];
                }
            }
            // Sekretaris yang tidak lagi menjadi anggota kelasnya di semester baru dihapus.
            Database::execute(
                'DELETE sk FROM sekretaris_kelas sk
                   JOIN kelas k ON k.id = sk.kelas_id AND k.semester_id = :s
                   LEFT JOIN anggota_kelas a ON a.kelas_id = sk.kelas_id AND a.siswa_id = sk.siswa_id
                  WHERE a.id IS NULL',
                ['s' => $baruId]
            );
            AnggotaKelas::nomoriUlangSemester($baruId);
            AuditLog::catat('proses_kenaikan', 'semester', $baruId, ['semester_sumber' => Semester::label($sumber)], [
                'ringkasan' => array_diff_key($ringkas, ['per_kelas' => true]),
                'per_kelas' => array_map(static fn ($k) => [$k['kelas'] => $k['jumlah']], $ringkas['per_kelas']),
                'detail'    => $detail,
            ]);
        });
        return $ringkas;
    }

    /**
     * Waktu kenaikan terakhir diproses (dari audit log).
     */
    public static function waktuProses(int $baruId): ?string
    {
        $v = Database::value(
            "SELECT MAX(created_at) FROM audit_log WHERE aksi = 'proses_kenaikan' AND tabel = 'semester' AND record_id = :id",
            ['id' => (string) $baruId]
        );
        return $v === null ? null : (string) $v;
    }

    /**
     * Sudah diproses dan isi draft saat ini sama persis dengan yang terakhir diproses.
     * (Dibandingkan per siswa dari detail audit log, bukan dari waktu, agar perubahan
     * dalam detik yang sama dengan proses tetap terdeteksi.)
     */
    public static function sudahDiprosesTerbaru(int $baruId): bool
    {
        $json = Database::value(
            "SELECT data_baru FROM audit_log
              WHERE aksi = 'proses_kenaikan' AND tabel = 'semester' AND record_id = :id
              ORDER BY id DESC LIMIT 1",
            ['id' => (string) $baruId]
        );
        if ($json === null) {
            return false;
        }
        $data = json_decode((string) $json, true);
        if (!is_array($data) || !isset($data['detail']) || !is_array($data['detail'])) {
            return false;
        }
        $diproses = [];
        foreach ($data['detail'] as $row) {
            if (!is_array($row) || count($row) < 3) {
                return false;
            }
            $diproses[(int) $row[0]] = $row[1] . ':' . ($row[2] ?? '');
        }
        $sekarang = [];
        foreach (KenaikanDraft::bySemester($baruId) as $d) {
            if ($d['tujuan'] !== null) {
                $sekarang[(int) $d['siswa_id']] = $d['tujuan'] . ':' . ($d['kelas_tujuan_id'] ?? '');
            }
        }
        ksort($diproses);
        ksort($sekarang);
        return $diproses === $sekarang;
    }
}
