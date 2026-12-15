<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Tabel jadwal pelajaran (per semester).
 */
final class Jadwal
{
    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM jadwal WHERE id = :id', ['id' => $id]);
    }

    public static function guruPunyaJadwal(int $guruId, int $semesterId): bool
    {
        return Database::value(
            'SELECT 1 FROM jadwal WHERE semester_id = :s AND guru_id = :g LIMIT 1',
            ['s' => $semesterId, 'g' => $guruId]
        ) !== null;
    }

    /**
     * Ringkasan mengajar guru per kelas & mapel di satu semester.
     */
    public static function ringkasanGuru(int $guruId, int $semesterId): array
    {
        return Database::fetchAll(
            'SELECT k.id AS kelas_id, k.nama AS kelas, m.nama AS mapel, COUNT(*) AS jam_per_minggu
               FROM jadwal j
               JOIN kelas k ON k.id = j.kelas_id
               JOIN mapel m ON m.id = j.mapel_id
              WHERE j.semester_id = :s AND j.guru_id = :g
              GROUP BY k.id, k.nama, m.id, m.nama
              ORDER BY k.nama, m.nama',
            ['s' => $semesterId, 'g' => $guruId]
        );
    }

    /**
     * Jadwal satu kelas: ["hari-jam_ke" => row (+ mapel, guru, terkunci)].
     * Slot terkunci = sudah memiliki sesi kehadiran (tidak boleh diubah/dihapus).
     */
    public static function gridKelas(int $semesterId, int $kelasId): array
    {
        $rows = Database::fetchAll(
            'SELECT j.*, m.kode AS mapel_kode, m.nama AS mapel, g.nama AS guru,
                    EXISTS (SELECT 1 FROM sesi_kehadiran s WHERE s.jadwal_id = j.id) AS terkunci
               FROM jadwal j
               JOIN mapel m ON m.id = j.mapel_id
               JOIN guru g ON g.id = j.guru_id
              WHERE j.semester_id = :s AND j.kelas_id = :k',
            ['s' => $semesterId, 'k' => $kelasId]
        );
        $grid = [];
        foreach ($rows as $row) {
            $grid[$row['hari'] . '-' . $row['jam_ke']] = $row;
        }
        return $grid;
    }

    /**
     * Slot yang sudah dipakai guru di kelas lain: ["guru-hari-jam" => nama kelas].
     */
    public static function slotGuruKelasLain(int $semesterId, int $kelasId): array
    {
        $hasil = [];
        foreach (Database::fetchAll(
            'SELECT j.guru_id, j.hari, j.jam_ke, k.nama
               FROM jadwal j JOIN kelas k ON k.id = j.kelas_id
              WHERE j.semester_id = :s AND j.kelas_id <> :k',
            ['s' => $semesterId, 'k' => $kelasId]
        ) as $row) {
            $hasil[$row['guru_id'] . '-' . $row['hari'] . '-' . $row['jam_ke']] = $row['nama'];
        }
        return $hasil;
    }

    /**
     * Menyimpan grid jadwal satu kelas.
     *
     * @param array<string, string> $sel   "hari-jam_ke" => "mapel_id:guru_id" atau "" (kosong)
     * @param array<string, string> $asal  nilai tiap sel saat halaman dibuka (untuk mendeteksi perubahan orang lain)
     * @param ?int $hanyaGuruId            null = boleh mengubah semua slot (Admin / Wali Kelas);
     *                                     selain itu hanya slot kosong atau milik guru ini, diisi dengan guru ini
     * @return array<string, string> error per sel (kosong = tersimpan)
     */
    public static function simpanGrid(int $semesterId, int $kelasId, array $sel, array $asal = [], ?int $hanyaGuruId = null): array
    {
        $lama = self::gridKelas($semesterId, $kelasId);
        $jamValid = [];
        foreach (JamPelajaran::bySemester($semesterId) as $j) {
            $jamValid[$j['hari'] . '-' . $j['jam_ke']] = true;
        }
        $pasangan = [];
        foreach (Guru::pasanganMapel() as $p) {
            $pasangan[$p['mapel_id'] . ':' . $p['guru_id']] = $p;
        }
        $bentrok = self::slotGuruKelasLain($semesterId, $kelasId);

        $errors = [];
        $aksi = [];
        foreach ($sel as $key => $nilai) {
            if (!preg_match('/^([1-6])-([0-9]{1,2})$/', (string) $key, $m)) {
                continue;
            }
            [$hari, $jamKe] = [(int) $m[1], (int) $m[2]];
            $label = sprintf('%s jam ke-%d', nama_hari($hari), $jamKe);
            $nilai = trim((string) $nilai);
            $ada = $lama[$key] ?? null;
            $nilaiLama = $ada !== null ? $ada['mapel_id'] . ':' . $ada['guru_id'] : '';

            $nilaiAsal = array_key_exists($key, $asal) ? trim((string) $asal[$key]) : null;
            if ($nilai === $nilaiLama || $nilai === $nilaiAsal) {
                continue; // tidak diubah oleh pengguna ini
            }
            if ($nilaiAsal !== null && $nilaiAsal !== $nilaiLama) {
                $errors[$key] = $label . ': slot sudah diubah oleh orang lain sejak halaman dibuka (sekarang: '
                    . ($ada !== null ? $ada['mapel'] . ' — ' . $ada['guru'] : 'kosong') . '); muat ulang halaman.';
                continue;
            }
            if ($ada !== null && (int) $ada['terkunci'] === 1) {
                $errors[$key] = $label . ': slot ini sudah memiliki data kehadiran sehingga tidak bisa diubah atau dihapus.';
                continue;
            }
            if ($hanyaGuruId !== null) {
                if ($ada !== null && (int) $ada['guru_id'] !== $hanyaGuruId) {
                    $errors[$key] = $label . ': slot milik ' . $ada['guru'] . '; hanya Wali Kelas atau Admin yang bisa mengubahnya.';
                    continue;
                }
                if ($nilai !== '' && (int) (explode(':', $nilai)[1] ?? 0) !== $hanyaGuruId) {
                    $errors[$key] = $label . ': Anda hanya bisa mengisi slot dengan diri sendiri.';
                    continue;
                }
            }
            if ($nilai === '') {
                $aksi[] = ['hapus', $ada];
                continue;
            }
            if (!isset($jamValid[$key])) {
                $errors[$key] = $label . ': melebihi jumlah jam pelajaran pada hari tersebut.';
                continue;
            }
            if (!isset($pasangan[$nilai])) {
                $errors[$key] = $label . ': guru tidak mengampu mata pelajaran tersebut atau tidak aktif.';
                continue;
            }
            [$mapelId, $guruId] = array_map('intval', explode(':', $nilai));
            if (isset($bentrok[$guruId . '-' . $hari . '-' . $jamKe])) {
                $errors[$key] = sprintf(
                    '%s: %s sudah mengajar di kelas %s pada jam yang sama.',
                    $label,
                    $pasangan[$nilai]['guru'],
                    $bentrok[$guruId . '-' . $hari . '-' . $jamKe]
                );
                continue;
            }
            $aksi[] = $ada !== null
                ? ['ubah', $ada, $mapelId, $guruId]
                : ['tambah', $hari, $jamKe, $mapelId, $guruId];
        }
        if ($errors !== []) {
            return $errors;
        }

        Database::transaction(function () use ($aksi, $semesterId, $kelasId) {
            // Hapus & ubah dulu agar slot guru yang dibebaskan bisa dipakai lagi.
            foreach ($aksi as $a) {
                if ($a[0] === 'hapus') {
                    Database::execute('DELETE FROM jadwal WHERE id = :id', ['id' => (int) $a[1]['id']]);
                }
            }
            foreach ($aksi as $a) {
                if ($a[0] === 'ubah') {
                    Database::execute(
                        'UPDATE jadwal SET mapel_id = :m, guru_id = :g WHERE id = :id',
                        ['m' => $a[2], 'g' => $a[3], 'id' => (int) $a[1]['id']]
                    );
                } elseif ($a[0] === 'tambah') {
                    Database::insert(
                        'INSERT INTO jadwal (semester_id, kelas_id, hari, jam_ke, mapel_id, guru_id)
                         VALUES (:s, :k, :h, :j, :m, :g)',
                        ['s' => $semesterId, 'k' => $kelasId, 'h' => $a[1], 'j' => $a[2], 'm' => $a[3], 'g' => $a[4]]
                    );
                }
            }
        });
        return [];
    }
}
