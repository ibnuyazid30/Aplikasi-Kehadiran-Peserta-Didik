<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Tabel guru + guru_mapel.
 */
final class Guru
{
    public const MAKS_MAPEL = 2;

    public static function find(int $id): ?array
    {
        $guru = Database::fetch(
            'SELECT g.*, u.id AS user_id, u.username
               FROM guru g LEFT JOIN users u ON u.guru_id = g.id
              WHERE g.id = :id',
            ['id' => $id]
        );
        if ($guru !== null) {
            $guru['mapel_ids'] = array_map(
                'intval',
                array_column(Database::fetchAll('SELECT mapel_id FROM guru_mapel WHERE guru_id = :g ORDER BY mapel_id', ['g' => $id]), 'mapel_id')
            );
        }
        return $guru;
    }

    public static function findByNip(string $nip): ?array
    {
        return Database::fetch('SELECT * FROM guru WHERE nip = :n', ['n' => $nip]);
    }

    public static function daftar(string $q, string $status, int $limit, int $offset): array
    {
        [$where, $params] = self::filterSql($q, $status);
        $params['lim'] = $limit;
        $params['off'] = $offset;
        return Database::fetchAll(
            "SELECT g.*, u.username, u.id AS user_id,
                    (SELECT GROUP_CONCAT(m.nama ORDER BY m.nama SEPARATOR ', ')
                       FROM guru_mapel gm JOIN mapel m ON m.id = gm.mapel_id WHERE gm.guru_id = g.id) AS mapel
               FROM guru g
               LEFT JOIN users u ON u.guru_id = g.id
              WHERE $where
              ORDER BY g.nama
              LIMIT :lim OFFSET :off",
            $params
        );
    }

    public static function jumlah(string $q, string $status): int
    {
        [$where, $params] = self::filterSql($q, $status);
        return (int) Database::value("SELECT COUNT(*) FROM guru g LEFT JOIN users u ON u.guru_id = g.id WHERE $where", $params);
    }

    private static function filterSql(string $q, string $status): array
    {
        $where = ['1 = 1'];
        $params = [];
        if ($q !== '') {
            $where[] = '(g.nama LIKE :q1 OR g.nip LIKE :q2 OR u.username LIKE :q3)';
            $params['q1'] = $params['q2'] = $params['q3'] = '%' . $q . '%';
        }
        if (in_array($status, ['aktif', 'nonaktif'], true)) {
            $where[] = 'g.status = :st';
            $params['st'] = $status;
        }
        return [implode(' AND ', $where), $params];
    }

    /**
     * Semua guru aktif (untuk pilihan wali kelas / jadwal).
     */
    public static function aktif(): array
    {
        return Database::fetchAll("SELECT id, nama, nip FROM guru WHERE status = 'aktif' ORDER BY nama");
    }

    /**
     * Kombinasi mapel + guru aktif yang mengampunya (untuk grid jadwal).
     */
    public static function pasanganMapel(): array
    {
        return Database::fetchAll(
            "SELECT gm.mapel_id, gm.guru_id, m.kode, m.nama AS mapel, g.nama AS guru
               FROM guru_mapel gm
               JOIN mapel m ON m.id = gm.mapel_id
               JOIN guru g ON g.id = gm.guru_id
              WHERE g.status = 'aktif'
              ORDER BY m.nama, g.nama"
        );
    }

    public static function nipDipakai(string $nip, ?int $kecualiId = null): bool
    {
        return Database::value('SELECT 1 FROM guru WHERE nip = :n AND id <> :id', ['n' => $nip, 'id' => $kecualiId ?? 0]) !== null;
    }

    public static function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO guru (nama, nip, email, status) VALUES (:n, :nip, :e, :s)',
            ['n' => $data['nama'], 'nip' => $data['nip'], 'e' => $data['email'], 's' => $data['status'] ?? 'aktif']
        );
    }

    public static function update(int $id, array $data): void
    {
        Database::execute(
            'UPDATE guru SET nama = :n, nip = :nip, email = :e, status = :s WHERE id = :id',
            ['n' => $data['nama'], 'nip' => $data['nip'], 'e' => $data['email'], 's' => $data['status'], 'id' => $id]
        );
    }

    /**
     * Mengganti daftar mapel yang diampu (maksimal 2; trigger DB juga menjaga).
     *
     * @param list<int> $mapelIds
     */
    public static function setMapel(int $guruId, array $mapelIds): void
    {
        Database::execute('DELETE FROM guru_mapel WHERE guru_id = :g', ['g' => $guruId]);
        foreach (array_values(array_unique($mapelIds)) as $mapelId) {
            Database::execute('INSERT INTO guru_mapel (guru_id, mapel_id) VALUES (:g, :m)', ['g' => $guruId, 'm' => $mapelId]);
        }
    }

    /**
     * Peringatan untuk mapel yang dilepas dari guru tetapi masih tercatat di jadwalnya.
     * Jadwal tidak diubah: semester lama tetap menyimpan mapel lama.
     *
     * @param list<int> $mapelIds mapel yang dilepas
     * @return list<string>
     */
    public static function peringatanMapelDilepas(int $guruId, string $namaGuru, array $mapelIds): array
    {
        $hasil = [];
        foreach (array_unique($mapelIds) as $mapelId) {
            $baris = Database::fetchAll(
                'SELECT s.tahun_ajaran, s.semester, s.status, COUNT(*) AS jumlah
                   FROM jadwal j JOIN semester s ON s.id = j.semester_id
                  WHERE j.guru_id = :g AND j.mapel_id = :m
                  GROUP BY s.id, s.tahun_ajaran, s.semester, s.status
                  ORDER BY s.tgl_mulai',
                ['g' => $guruId, 'm' => (int) $mapelId]
            );
            if ($baris === []) {
                continue;
            }
            $daftar = array_map(
                static fn ($b) => Semester::label($b) . ' (' . ucfirst($b['status']) . ', ' . (int) $b['jumlah'] . ' slot)',
                $baris
            );
            $hasil[] = sprintf(
                '%s masih dipakai di jadwal %s: %s. Slot tersebut tetap tersimpan; ganti di Jadwal Pelajaran semester baru bila perlu.',
                Mapel::find((int) $mapelId)['nama'] ?? 'Mapel',
                $namaGuru,
                implode(', ', $daftar)
            );
        }
        return $hasil;
    }

    public static function alasanTidakBisaDihapus(int $id): ?string
    {
        if (Database::value('SELECT 1 FROM jadwal WHERE guru_id = :g LIMIT 1', ['g' => $id]) !== null) {
            return 'Guru sudah memiliki jadwal mengajar. Nonaktifkan saja agar riwayat tetap utuh, atau ganti mapel diampu untuk semester baru di menu Ubah.';
        }
        if (Database::value('SELECT 1 FROM kelas WHERE wali_kelas_id = :g LIMIT 1', ['g' => $id]) !== null) {
            return 'Guru pernah/sedang menjadi wali kelas. Nonaktifkan saja agar riwayat tetap utuh.';
        }
        $userId = Database::value('SELECT id FROM users WHERE guru_id = :g', ['g' => $id]);
        if ($userId !== null && Database::value(
            'SELECT 1 FROM sesi_kehadiran WHERE diisi_oleh = :u OR diverifikasi_oleh = :u2 LIMIT 1',
            ['u' => (int) $userId, 'u2' => (int) $userId]
        ) !== null) {
            return 'Guru sudah pernah mengisi kehadiran. Nonaktifkan saja agar riwayat tetap utuh.';
        }
        return null;
    }

    public static function delete(int $id): void
    {
        Database::execute('DELETE FROM guru WHERE id = :id', ['id' => $id]);
    }
}
