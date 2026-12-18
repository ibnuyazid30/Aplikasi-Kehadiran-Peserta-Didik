<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Core\Database;
use PDOException;
use Tests\Support\DatabaseTestCase;

/**
 * Aturan yang dijaga database (trigger & constraint di schema.sql), lapis terakhir
 * bila kode aplikasi lalai: semester arsip terkunci, C hanya per jam, satu semester aktif, dst.
 */
final class IntegritasDataTest extends DatabaseTestCase
{
    private function harusDitolak(string $pesan, callable $aksi): void
    {
        try {
            $aksi();
        } catch (PDOException $e) {
            self::assertStringContainsString($pesan, $e->getMessage());
            return;
        }
        self::fail("Seharusnya ditolak database: $pesan");
    }

    public function testDataKehadiranSemesterArsipTidakBisaDiubah(): void
    {
        $sesi = Database::fetch('SELECT * FROM sesi_kehadiran WHERE semester_id = 1 LIMIT 1');
        self::assertNotNull($sesi, 'seed memiliki data kehadiran semester arsip');
        $kelasArsip = (int) $sesi['kelas_id'];

        $this->harusDitolak('Data semester arsip tidak dapat diubah.', fn () => Database::execute(
            'DELETE FROM sesi_kehadiran WHERE id = :id',
            ['id' => $sesi['id']]
        ));
        $this->harusDitolak('Data semester arsip tidak dapat diubah.', fn () => Database::insert(
            "INSERT INTO sesi_kehadiran (semester_id, kelas_id, tanggal, jenis, jam_ke, diisi_oleh, peran_pengisi)
             VALUES (1, :k, '2026-06-19', 'harian', 0, :u, 'admin')",
            ['k' => $kelasArsip, 'u' => $this->idAdmin()]
        ));
    }

    public function testStatusCabutHanyaPadaSesiPerJam(): void
    {
        $sesi = Database::fetch("SELECT * FROM sesi_kehadiran WHERE semester_id = 2 AND jenis = 'harian' LIMIT 1");
        self::assertNotNull($sesi);
        $siswa = (int) Database::value(
            'SELECT siswa_id FROM anggota_kelas WHERE kelas_id = :k
              AND siswa_id NOT IN (SELECT siswa_id FROM kehadiran WHERE sesi_id = :s) LIMIT 1',
            ['k' => $sesi['kelas_id'], 's' => $sesi['id']]
        );

        $this->harusDitolak('Status C (Cabut) hanya boleh pada input per jam.', fn () => Database::insert(
            "INSERT INTO kehadiran (sesi_id, siswa_id, status) VALUES (:s, :w, 'C')",
            ['s' => $sesi['id'], 'w' => $siswa]
        ));
    }

    public function testHanyaSatuSemesterAktif(): void
    {
        $this->harusDitolak('Hanya boleh ada satu semester aktif.', fn () => Database::execute(
            "UPDATE semester SET status = 'aktif' WHERE id = 1"
        ));
    }

    public function testGuruMaksimalDuaMapel(): void
    {
        $budi = $this->idGuru('Budi Santoso');
        $this->harusDitolak('maksimal mengampu 2 mata pelajaran', fn () => Database::insert(
            'INSERT INTO guru_mapel (guru_id, mapel_id) VALUES (:g, :m)',
            ['g' => $budi, 'm' => $this->idMapel('Biologi')]
        ));
    }

    public function testSatuSesiPerKelasTanggalJenisJam(): void
    {
        $sesi = Database::fetch("SELECT * FROM sesi_kehadiran WHERE semester_id = 2 LIMIT 1");
        $this->harusDitolak('Duplicate', fn () => Database::insert(
            'INSERT INTO sesi_kehadiran (semester_id, kelas_id, tanggal, jenis, jam_ke, diisi_oleh, peran_pengisi)
             VALUES (:s, :k, :t, :j, :jam, :u, :p)',
            [
                's' => $sesi['semester_id'], 'k' => $sesi['kelas_id'], 't' => $sesi['tanggal'], 'j' => $sesi['jenis'],
                'jam' => $sesi['jam_ke'], 'u' => $sesi['diisi_oleh'], 'p' => $sesi['peran_pengisi'],
            ]
        ));
    }
}
