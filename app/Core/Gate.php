<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\Semester;

/**
 * Pemeriksaan kepemilikan data di sisi server.
 * Dipakai oleh AksesMiddleware/ArsipMiddleware maupun langsung oleh controller/service.
 * Admin selalu diizinkan.
 */
final class Gate
{
    /**
     * Wali kelas hanya boleh mengakses kelas yang dia ampu (termasuk kelas
     * semester arsip yang dulu dia ampu, untuk keperluan baca/rekap).
     */
    public static function waliKelas(int $kelasId): bool
    {
        if (Auth::isAdmin()) {
            return true;
        }
        $guruId = Auth::guruId();
        if ($guruId === null || $kelasId <= 0) {
            return false;
        }
        return Database::value(
            'SELECT 1 FROM kelas WHERE id = :k AND wali_kelas_id = :g',
            ['k' => $kelasId, 'g' => $guruId]
        ) !== null;
    }

    /**
     * Guru mapel hanya boleh mengakses kelas yang ada di jadwal mengajarnya.
     */
    public static function pengajarKelas(int $kelasId): bool
    {
        if (Auth::isAdmin()) {
            return true;
        }
        $guruId = Auth::guruId();
        if ($guruId === null || $kelasId <= 0) {
            return false;
        }
        return Database::value(
            'SELECT 1 FROM jadwal WHERE kelas_id = :k AND guru_id = :g LIMIT 1',
            ['k' => $kelasId, 'g' => $guruId]
        ) !== null;
    }

    /**
     * Guru mapel hanya boleh mengakses slot jadwal (kelas + hari + jam) miliknya.
     */
    public static function guruMapelJadwal(int $jadwalId): bool
    {
        if (Auth::isAdmin()) {
            return true;
        }
        $guruId = Auth::guruId();
        if ($guruId === null || $jadwalId <= 0) {
            return false;
        }
        return Database::value(
            'SELECT 1 FROM jadwal WHERE id = :j AND guru_id = :g',
            ['j' => $jadwalId, 'g' => $guruId]
        ) !== null;
    }

    /**
     * Sekretaris hanya boleh mengakses kelasnya sendiri di semester aktif.
     */
    public static function sekretarisKelas(int $kelasId): bool
    {
        if (Auth::isAdmin()) {
            return true;
        }
        $kelas = Auth::kelasSekretaris();
        return $kelas !== null && (int) $kelas['id'] === $kelasId;
    }

    /**
     * Data semester berstatus arsip tidak bisa diubah siapa pun.
     */
    public static function semesterDapatDiubah(int $semesterId): bool
    {
        $semester = Semester::find($semesterId);
        return $semester !== null && $semester['status'] !== 'arsip';
    }

    /**
     * Menentukan semester dari parameter route {semester}, {kelas}, atau {jadwal}.
     */
    public static function semesterDariParameter(array $params): ?int
    {
        if (isset($params['semester'])) {
            return (int) $params['semester'];
        }
        if (isset($params['kelas'])) {
            $id = Database::value('SELECT semester_id FROM kelas WHERE id = :id', ['id' => (int) $params['kelas']]);
            return $id === null ? null : (int) $id;
        }
        if (isset($params['jadwal'])) {
            $id = Database::value('SELECT semester_id FROM jadwal WHERE id = :id', ['id' => (int) $params['jadwal']]);
            return $id === null ? null : (int) $id;
        }
        return null;
    }

    /**
     * Menghentikan request dengan 403 bila kondisi tidak terpenuhi.
     */
    public static function authorize(bool $condition, string $message = ''): void
    {
        if (!$condition) {
            throw new HttpException(403, $message);
        }
    }

    /**
     * Menghentikan request bila semester berstatus arsip.
     */
    public static function pastikanBukanArsip(int $semesterId): void
    {
        if (!self::semesterDapatDiubah($semesterId)) {
            throw new HttpException(403, 'Data semester arsip tidak dapat diubah.');
        }
    }
}
