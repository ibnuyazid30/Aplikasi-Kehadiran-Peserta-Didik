<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Tabel jam_pelajaran (per semester). Hari sekolah = hari yang punya baris jam.
 */
final class JamPelajaran
{
    public const MAKS_JAM = 10;

    public static function bySemester(int $semesterId): array
    {
        return Database::fetchAll(
            'SELECT * FROM jam_pelajaran WHERE semester_id = :s ORDER BY hari, jam_ke',
            ['s' => $semesterId]
        );
    }

    /**
     * Jam per hari: [hari => [jam_ke => row]].
     */
    public static function perHari(int $semesterId): array
    {
        $hasil = [];
        foreach (self::bySemester($semesterId) as $row) {
            $hasil[(int) $row['hari']][(int) $row['jam_ke']] = $row;
        }
        return $hasil;
    }

    /**
     * Hari sekolah semester ini (1=Senin ... 6=Sabtu).
     *
     * @return list<int>
     */
    public static function hariSekolah(int $semesterId): array
    {
        return array_map('intval', array_column(Database::fetchAll(
            'SELECT DISTINCT hari FROM jam_pelajaran WHERE semester_id = :s ORDER BY hari',
            ['s' => $semesterId]
        ), 'hari'));
    }

    /**
     * Validasi susunan jam: maksimal 10 jam per hari, jam selesai > jam mulai,
     * dan tidak tumpang tindih dengan jam sebelumnya.
     *
     * @param array<int, list<array{mulai:string, selesai:string}>> $data  hari => daftar jam berurutan
     * @return array<string, string>
     */
    public static function validasi(array $data): array
    {
        $errors = [];
        if ($data === []) {
            $errors['hari'] = 'Pilih minimal satu hari sekolah.';
        }
        foreach ($data as $hari => $jamList) {
            $n = count($jamList);
            if ($n < 1 || $n > self::MAKS_JAM) {
                $errors["jumlah.$hari"] = sprintf('Jumlah jam %s harus 1 sampai %d.', nama_hari($hari), self::MAKS_JAM);
                continue;
            }
            $selesaiSebelum = null;
            foreach ($jamList as $i => $jam) {
                $ke = $i + 1;
                $key = "jam.$hari.$ke";
                if (!self::waktuValid($jam['mulai']) || !self::waktuValid($jam['selesai'])) {
                    $errors[$key] = sprintf('%s jam ke-%d: isi jam mulai dan selesai (format JJ:MM).', nama_hari($hari), $ke);
                    continue;
                }
                if ($jam['selesai'] <= $jam['mulai']) {
                    $errors[$key] = sprintf('%s jam ke-%d: jam selesai harus setelah jam mulai.', nama_hari($hari), $ke);
                } elseif ($selesaiSebelum !== null && $jam['mulai'] < $selesaiSebelum) {
                    $errors[$key] = sprintf('%s jam ke-%d bertumpang tindih dengan jam ke-%d.', nama_hari($hari), $ke, $ke - 1);
                }
                $selesaiSebelum = $jam['selesai'];
            }
        }
        return $errors;
    }

    private static function waktuValid(string $waktu): bool
    {
        return (bool) preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $waktu);
    }

    /**
     * Menyimpan susunan jam satu semester. Jam yang masih dipakai jadwal tidak boleh dihapus.
     *
     * @param array<int, list<array{mulai:string, selesai:string}>> $data
     * @return list<string> daftar pesan error (kosong = berhasil)
     */
    public static function simpan(int $semesterId, array $data): array
    {
        $baru = [];
        foreach ($data as $hari => $jamList) {
            foreach ($jamList as $i => $jam) {
                $baru[$hari . '-' . ($i + 1)] = $jam;
            }
        }
        $lama = [];
        foreach (self::bySemester($semesterId) as $row) {
            $lama[$row['hari'] . '-' . $row['jam_ke']] = $row;
        }

        $dihapus = array_diff_key($lama, $baru);
        $errors = [];
        foreach ($dihapus as $key => $row) {
            $dipakai = Database::value(
                'SELECT COUNT(*) FROM jadwal WHERE semester_id = :s AND hari = :h AND jam_ke = :j',
                ['s' => $semesterId, 'h' => (int) $row['hari'], 'j' => (int) $row['jam_ke']]
            );
            if ((int) $dipakai > 0) {
                $errors[] = sprintf(
                    '%s jam ke-%d masih dipakai %d slot jadwal. Hapus jadwalnya terlebih dahulu.',
                    nama_hari((int) $row['hari']),
                    (int) $row['jam_ke'],
                    (int) $dipakai
                );
            }
        }
        if ($errors !== []) {
            return $errors;
        }

        Database::transaction(function () use ($semesterId, $baru, $lama, $dihapus) {
            foreach ($dihapus as $row) {
                Database::execute('DELETE FROM jam_pelajaran WHERE id = :id', ['id' => (int) $row['id']]);
            }
            foreach ($baru as $key => $jam) {
                [$hari, $ke] = array_map('intval', explode('-', $key));
                if (isset($lama[$key])) {
                    Database::execute(
                        'UPDATE jam_pelajaran SET jam_mulai = :m, jam_selesai = :s WHERE id = :id',
                        ['m' => $jam['mulai'] . ':00', 's' => $jam['selesai'] . ':00', 'id' => (int) $lama[$key]['id']]
                    );
                } else {
                    Database::insert(
                        'INSERT INTO jam_pelajaran (semester_id, hari, jam_ke, jam_mulai, jam_selesai)
                         VALUES (:sem, :h, :j, :m, :s)',
                        ['sem' => $semesterId, 'h' => $hari, 'j' => $ke, 'm' => $jam['mulai'] . ':00', 's' => $jam['selesai'] . ':00']
                    );
                }
            }
        });
        return [];
    }
}
