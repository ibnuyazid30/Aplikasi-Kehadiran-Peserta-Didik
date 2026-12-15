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
     * Kondisi SQL "baris jadwal berlaku pada tanggal :p1/:p2" (dua nama parameter karena
     * PDO tanpa emulasi tidak mengizinkan nama parameter yang sama dipakai dua kali).
     * NULL pada berlaku_mulai / berlaku_sampai berarti sejak awal / sampai akhir semester.
     */
    public static function sqlBerlaku(string $alias, string $p1, string $p2): string
    {
        return "({$alias}.berlaku_mulai IS NULL OR {$alias}.berlaku_mulai <= :{$p1})"
            . " AND ({$alias}.berlaku_sampai IS NULL OR {$alias}.berlaku_sampai >= :{$p2})";
    }

    public static function berlakuPada(array $row, string $tanggal): bool
    {
        return ($row['berlaku_mulai'] === null || $row['berlaku_mulai'] <= $tanggal)
            && ($row['berlaku_sampai'] === null || $row['berlaku_sampai'] >= $tanggal);
    }

    /**
     * Cara perubahan jadwal berlaku di satu semester.
     * - langsung : semester Draft, atau Aktif yang belum dimulai -> perubahan langsung berlaku (tanpa tanggal).
     * - mingguan : semester Aktif yang sudah berjalan -> perubahan berlaku mulai Senin minggu depan;
     *              minggu ini tetap memakai jadwal lama sampai hari Minggu.
     * - arsip    : hanya dibaca (jadwal terakhir yang berlaku).
     *
     * @return array{mode: string, acuan: string, mulai: ?string, tutup: bool}
     *   acuan = tanggal jadwal "rencana" yang ditampilkan & diubah di grid;
     *   mulai = Senin tanggal berlakunya perubahan (mode mingguan);
     *   tutup = true bila Senin depan sudah melewati akhir semester (jadwal tidak bisa diubah lagi).
     */
    public static function mode(array $semester): array
    {
        $hariIni = today();
        if ($semester['status'] === 'arsip') {
            return ['mode' => 'arsip', 'acuan' => (string) $semester['tgl_selesai'], 'mulai' => null, 'tutup' => true];
        }
        if ($semester['status'] !== 'aktif' || $hariIni < $semester['tgl_mulai']) {
            return ['mode' => 'langsung', 'acuan' => (string) $semester['tgl_mulai'], 'mulai' => null, 'tutup' => false];
        }
        $senin = (new \DateTimeImmutable($hariIni))->modify('monday next week')->format('Y-m-d');
        return ['mode' => 'mingguan', 'acuan' => $senin, 'mulai' => $senin, 'tutup' => $senin > $semester['tgl_selesai']];
    }

    /**
     * Ringkasan mengajar guru per kelas & mapel di satu semester, menurut jadwal yang berlaku pada $tanggal.
     */
    public static function ringkasanGuru(int $guruId, int $semesterId, ?string $tanggal = null): array
    {
        return Database::fetchAll(
            'SELECT k.id AS kelas_id, k.nama AS kelas, m.nama AS mapel, COUNT(*) AS jam_per_minggu
               FROM jadwal j
               JOIN kelas k ON k.id = j.kelas_id
               JOIN mapel m ON m.id = j.mapel_id
              WHERE j.semester_id = :s AND j.guru_id = :g AND ' . self::sqlBerlaku('j', 't1', 't2') . '
              GROUP BY k.id, k.nama, m.id, m.nama
              ORDER BY k.nama, m.nama',
            ['s' => $semesterId, 'g' => $guruId, 't1' => $tanggal ?? today(), 't2' => $tanggal ?? today()]
        );
    }

    /**
     * Jadwal satu kelas yang berlaku pada $tanggal: ["hari-jam_ke" => row (+ mapel, guru, terkunci)].
     * Slot terkunci = sudah memiliki sesi kehadiran (tidak boleh diubah/dihapus di tempat;
     * di semester yang berjalan slot itu diakhiri lalu diganti mulai Senin berikutnya).
     */
    public static function gridKelas(int $semesterId, int $kelasId, string $tanggal): array
    {
        $rows = Database::fetchAll(
            'SELECT j.*, m.kode AS mapel_kode, m.nama AS mapel, g.nama AS guru,
                    EXISTS (SELECT 1 FROM sesi_kehadiran s WHERE s.jadwal_id = j.id) AS terkunci
               FROM jadwal j
               JOIN mapel m ON m.id = j.mapel_id
               JOIN guru g ON g.id = j.guru_id
              WHERE j.semester_id = :s AND j.kelas_id = :k AND ' . self::sqlBerlaku('j', 't1', 't2'),
            ['s' => $semesterId, 'k' => $kelasId, 't1' => $tanggal, 't2' => $tanggal]
        );
        $grid = [];
        foreach ($rows as $row) {
            $grid[$row['hari'] . '-' . $row['jam_ke']] = $row;
        }
        return $grid;
    }

    /**
     * Slot yang dipakai guru di kelas lain pada $tanggal: ["guru-hari-jam" => nama kelas].
     */
    public static function slotGuruKelasLain(int $semesterId, int $kelasId, string $tanggal): array
    {
        $hasil = [];
        foreach (Database::fetchAll(
            'SELECT j.guru_id, j.hari, j.jam_ke, k.nama
               FROM jadwal j JOIN kelas k ON k.id = j.kelas_id
              WHERE j.semester_id = :s AND j.kelas_id <> :k AND ' . self::sqlBerlaku('j', 't1', 't2'),
            ['s' => $semesterId, 'k' => $kelasId, 't1' => $tanggal, 't2' => $tanggal]
        ) as $row) {
            $hasil[$row['guru_id'] . '-' . $row['hari'] . '-' . $row['jam_ke']] = $row['nama'];
        }
        return $hasil;
    }

    /**
     * Kelas lain tempat guru sudah mengajar di hari & jam yang sama pada rentang tanggal yang beririsan.
     * $mulai / $sampai null = sejak awal / sampai akhir semester.
     */
    private static function bentrokRentang(int $semesterId, int $kelasId, int $guruId, int $hari, int $jamKe, ?string $mulai, ?string $sampai): ?string
    {
        $nama = Database::value(
            'SELECT k.nama FROM jadwal j JOIN kelas k ON k.id = j.kelas_id
              WHERE j.semester_id = :s AND j.kelas_id <> :k AND j.guru_id = :g AND j.hari = :h AND j.jam_ke = :j
                AND (j.berlaku_mulai IS NULL OR j.berlaku_mulai <= :sampai)
                AND (j.berlaku_sampai IS NULL OR j.berlaku_sampai >= :mulai)
              LIMIT 1',
            [
                's' => $semesterId, 'k' => $kelasId, 'g' => $guruId, 'h' => $hari, 'j' => $jamKe,
                'sampai' => $sampai ?? '9999-12-31', 'mulai' => $mulai ?? '0001-01-01',
            ]
        );
        return $nama === null ? null : (string) $nama;
    }

    /**
     * Menyimpan grid jadwal satu kelas.
     *
     * Mode "langsung" (Draft / semester belum dimulai): baris diubah, ditambah, atau dihapus di tempat.
     * Mode "mingguan" (semester Aktif yang berjalan), per sel yang diubah, dengan R = baris yang berlaku
     * Senin depan (M) dan C = baris yang berlaku hari ini:
     * - pilihan dikembalikan ke isi C yang berakhir Minggu ini -> perubahan tertunda dibatalkan, C berlaku lagi;
     * - R belum punya data kehadiran -> R diubah / dihapus langsung (perubahan tertunda, atau slot salah input);
     * - R sudah punya data kehadiran -> R diakhiri hari Minggu (M - 1) dan baris baru berlaku mulai M;
     * - slot kosong diisi -> baris baru berlaku mulai M.
     * Data kehadiran lama tidak pernah dihapus atau dipindahkan.
     *
     * @param array<string, string> $sel   "hari-jam_ke" => "mapel_id:guru_id" atau "" (kosong)
     * @param array<string, string> $asal  nilai tiap sel saat halaman dibuka (untuk mendeteksi perubahan orang lain)
     * @param ?int $hanyaGuruId            null = boleh mengubah semua slot (Admin / Wali Kelas);
     *                                     selain itu hanya slot kosong atau milik guru ini, diisi dengan guru ini
     * @return array<string, string> error per sel (kosong = tersimpan)
     */
    public static function simpanGrid(int $semesterId, int $kelasId, array $sel, array $asal = [], ?int $hanyaGuruId = null): array
    {
        return Database::transaction(function () use ($semesterId, $kelasId, $sel, $asal, $hanyaGuruId): array {
            // Kunci baris semester: penyimpanan jadwal di semester yang sama berjalan bergantian,
            // sehingga pemeriksaan bentrok tidak didahului penyimpanan lain.
            $semester = Database::fetch('SELECT * FROM semester WHERE id = :id FOR UPDATE', ['id' => $semesterId]);
            if ($semester === null) {
                return ['_' => 'Semester tidak ditemukan.'];
            }
            $mode = self::mode($semester);
            if ($mode['mode'] === 'arsip' || $mode['tutup']) {
                return ['_' => $mode['mode'] === 'arsip'
                    ? 'Jadwal semester arsip tidak dapat diubah.'
                    : 'Semester berakhir sebelum Senin depan sehingga jadwal tidak bisa diubah lagi.'];
            }
            $mingguan = $mode['mode'] === 'mingguan';
            $mulaiBaru = $mode['mulai'];
            $mingguLalu = $mingguan ? (new \DateTimeImmutable($mulaiBaru))->modify('-1 day')->format('Y-m-d') : null;

            $rencana = self::gridKelas($semesterId, $kelasId, $mode['acuan']);
            $kini = $mingguan ? self::gridKelas($semesterId, $kelasId, today()) : [];
            $jamValid = [];
            foreach (JamPelajaran::bySemester($semesterId) as $j) {
                $jamValid[$j['hari'] . '-' . $j['jam_ke']] = true;
            }
            $pasangan = [];
            foreach (Guru::pasanganMapel() as $p) {
                $pasangan[$p['mapel_id'] . ':' . $p['guru_id']] = $p;
            }

            $errors = [];
            $aksi = [];
            foreach ($sel as $key => $nilai) {
                if (!preg_match('/^([1-6])-([0-9]{1,2})$/', (string) $key, $m)) {
                    continue;
                }
                [$hari, $jamKe] = [(int) $m[1], (int) $m[2]];
                $label = sprintf('%s jam ke-%d', nama_hari($hari), $jamKe);
                $nilai = trim((string) $nilai);
                $ada = $rencana[$key] ?? null;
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
                if (!$mingguan && $ada !== null && (int) $ada['terkunci'] === 1) {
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

                // Baris minggu ini yang berakhir Minggu ini karena digantikan (atau dikosongkan) mulai Senin depan.
                $c = $kini[$key] ?? null;
                $cBerakhir = $mingguan && $c !== null && $c['berlaku_sampai'] === $mingguLalu
                    && ($ada === null || (int) $ada['id'] !== (int) $c['id']);
                $kembaliKeC = $cBerakhir && $nilai === $c['mapel_id'] . ':' . $c['guru_id'];

                if ($nilai === '') {
                    if (!$mingguan || (int) $ada['terkunci'] === 0) {
                        $aksi[] = ['hapus', $ada];
                    } else {
                        $aksi[] = ['akhiri', $ada, $mingguLalu];
                    }
                    continue;
                }
                if (!isset($jamValid[$key])) {
                    $errors[$key] = $label . ': melebihi jumlah jam pelajaran pada hari tersebut.';
                    continue;
                }
                if (!isset($pasangan[$nilai]) && !$kembaliKeC) {
                    $errors[$key] = $label . ': guru tidak mengampu mata pelajaran tersebut atau tidak aktif.';
                    continue;
                }
                [$mapelId, $guruId] = array_map('intval', explode(':', $nilai));

                // Rentang berlaku baris hasil perubahan, untuk pemeriksaan bentrok.
                if ($kembaliKeC) {
                    [$dari, $sampai] = [$c['berlaku_mulai'], $ada['berlaku_sampai'] ?? null];
                } elseif ($ada !== null && (!$mingguan || (int) $ada['terkunci'] === 0)) {
                    [$dari, $sampai] = [$ada['berlaku_mulai'], $ada['berlaku_sampai']];
                } else {
                    [$dari, $sampai] = [$mingguan ? $mulaiBaru : null, $ada['berlaku_sampai'] ?? null];
                }
                $kelasLain = self::bentrokRentang($semesterId, $kelasId, $guruId, $hari, $jamKe, $dari, $sampai);
                if ($kelasLain !== null) {
                    $errors[$key] = sprintf(
                        '%s: %s sudah mengajar di kelas %s pada jam yang sama%s.',
                        $label,
                        $pasangan[$nilai]['guru'] ?? $c['guru'],
                        $kelasLain,
                        $mingguan && $dari !== null ? ' (mulai ' . tanggal_indo($dari) . ')' : ''
                    );
                    continue;
                }

                if ($kembaliKeC) {
                    $aksi[] = ['batal', $ada, $c];
                } elseif ($ada !== null && (!$mingguan || (int) $ada['terkunci'] === 0)) {
                    $aksi[] = ['ubah', $ada, $mapelId, $guruId];
                } elseif ($ada !== null) {
                    $aksi[] = ['akhiri', $ada, $mingguLalu];
                    $aksi[] = ['tambah', $hari, $jamKe, $mapelId, $guruId, $mulaiBaru, $ada['berlaku_sampai']];
                } else {
                    $aksi[] = ['tambah', $hari, $jamKe, $mapelId, $guruId, $mingguan ? $mulaiBaru : null, null];
                }
            }
            if ($errors !== []) {
                return $errors;
            }

            foreach ($aksi as $a) {
                switch ($a[0]) {
                    case 'hapus':
                        Database::execute('DELETE FROM jadwal WHERE id = :id', ['id' => (int) $a[1]['id']]);
                        break;
                    case 'akhiri':
                        Database::execute('UPDATE jadwal SET berlaku_sampai = :t WHERE id = :id', ['t' => $a[2], 'id' => (int) $a[1]['id']]);
                        break;
                    case 'batal':
                        if ($a[1] !== null) {
                            Database::execute('DELETE FROM jadwal WHERE id = :id', ['id' => (int) $a[1]['id']]);
                        }
                        Database::execute(
                            'UPDATE jadwal SET berlaku_sampai = :t WHERE id = :id',
                            ['t' => $a[1]['berlaku_sampai'] ?? null, 'id' => (int) $a[2]['id']]
                        );
                        break;
                    case 'ubah':
                        Database::execute(
                            'UPDATE jadwal SET mapel_id = :m, guru_id = :g WHERE id = :id',
                            ['m' => $a[2], 'g' => $a[3], 'id' => (int) $a[1]['id']]
                        );
                        break;
                    case 'tambah':
                        Database::insert(
                            'INSERT INTO jadwal (semester_id, kelas_id, hari, jam_ke, mapel_id, guru_id, berlaku_mulai, berlaku_sampai)
                             VALUES (:s, :k, :h, :j, :m, :g, :bm, :bs)',
                            [
                                's' => $semesterId, 'k' => $kelasId, 'h' => $a[1], 'j' => $a[2], 'm' => $a[3], 'g' => $a[4],
                                'bm' => $a[5], 'bs' => $a[6],
                            ]
                        );
                        break;
                }
            }
            return [];
        });
    }
}
