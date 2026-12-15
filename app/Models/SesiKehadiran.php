<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Tabel sesi_kehadiran + kehadiran (siswa yang hadir tidak disimpan).
 */
final class SesiKehadiran
{
    private const SELECT = "SELECT s.*,
                COALESCE(gp.nama, sp.nama, up.username) AS pengisi_nama,
                COALESCE(gv.nama, uv.username) AS verifikator_nama,
                (SELECT COUNT(*) FROM kehadiran k WHERE k.sesi_id = s.id) AS jumlah_tidak_hadir
           FROM sesi_kehadiran s
           JOIN users up ON up.id = s.diisi_oleh
           LEFT JOIN guru gp ON gp.id = up.guru_id
           LEFT JOIN siswa sp ON sp.id = up.siswa_id
           LEFT JOIN users uv ON uv.id = s.diverifikasi_oleh
           LEFT JOIN guru gv ON gv.id = uv.guru_id";

    public static function find(int $id): ?array
    {
        return Database::fetch(self::SELECT . ' WHERE s.id = :id', ['id' => $id]);
    }

    public static function cari(int $kelasId, string $tanggal, string $jenis, int $jamKe): ?array
    {
        return Database::fetch(
            self::SELECT . ' WHERE s.kelas_id = :k AND s.tanggal = :t AND s.jenis = :j AND s.jam_ke = :jk',
            ['k' => $kelasId, 't' => $tanggal, 'j' => $jenis, 'jk' => $jamKe]
        );
    }

    /**
     * Semua sesi satu kelas pada satu tanggal, dengan key "harian-0" / "per_jam-N".
     *
     * @return array<string, array>
     */
    public static function perKelasTanggal(int $kelasId, string $tanggal): array
    {
        $hasil = [];
        foreach (Database::fetchAll(self::SELECT . ' WHERE s.kelas_id = :k AND s.tanggal = :t', ['k' => $kelasId, 't' => $tanggal]) as $row) {
            $hasil[$row['jenis'] . '-' . $row['jam_ke']] = $row;
        }
        return $hasil;
    }

    /**
     * Status tidak hadir per siswa: [siswa_id => ['status' => .., 'keterangan' => ..]].
     */
    public static function catatan(int $sesiId): array
    {
        $hasil = [];
        foreach (Database::fetchAll('SELECT siswa_id, status, keterangan FROM kehadiran WHERE sesi_id = :s', ['s' => $sesiId]) as $row) {
            $hasil[(int) $row['siswa_id']] = ['status' => $row['status'], 'keterangan' => $row['keterangan']];
        }
        return $hasil;
    }

    /**
     * Riwayat sesi yang diisi oleh satu akun di satu semester.
     */
    public static function riwayatPengisi(int $userId, int $semesterId, int $limit, int $offset): array
    {
        return Database::fetchAll(
            "SELECT s.*, k.nama AS kelas_nama, m.nama AS mapel_nama,
                    (SELECT COUNT(*) FROM kehadiran kh WHERE kh.sesi_id = s.id) AS jumlah_tidak_hadir
               FROM sesi_kehadiran s
               JOIN kelas k ON k.id = s.kelas_id
               LEFT JOIN jadwal j ON j.id = s.jadwal_id
               LEFT JOIN mapel m ON m.id = j.mapel_id
              WHERE s.diisi_oleh = :u AND s.semester_id = :s
              ORDER BY s.tanggal DESC, s.jam_ke DESC, k.nama
              LIMIT :lim OFFSET :off",
            ['u' => $userId, 's' => $semesterId, 'lim' => $limit, 'off' => $offset]
        );
    }

    public static function jumlahRiwayatPengisi(int $userId, int $semesterId): int
    {
        return (int) Database::value(
            'SELECT COUNT(*) FROM sesi_kehadiran WHERE diisi_oleh = :u AND semester_id = :s',
            ['u' => $userId, 's' => $semesterId]
        );
    }
}
