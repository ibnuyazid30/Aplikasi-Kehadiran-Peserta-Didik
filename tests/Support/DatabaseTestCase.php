<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Database;
use PHPUnit\Framework\TestCase;

/**
 * Dasar tes yang memakai database uji. Setiap tes berjalan di dalam transaksi yang
 * di-rollback di akhir, sehingga data contoh (seed) selalu kembali utuh.
 * Database::transaction() di kode aplikasi ikut transaksi ini (tidak membuka transaksi baru).
 */
abstract class DatabaseTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Database::connection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $pdo = Database::connection();
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        parent::tearDown();
    }

    protected function semester(int $id): array
    {
        $row = Database::fetch('SELECT * FROM semester WHERE id = :id', ['id' => $id]);
        self::assertNotNull($row, "Semester $id tidak ada di seed.");
        return $row;
    }

    protected function kelas(string $nama, int $semesterId): array
    {
        $row = Database::fetch('SELECT * FROM kelas WHERE nama = :n AND semester_id = :s', ['n' => $nama, 's' => $semesterId]);
        self::assertNotNull($row, "Kelas $nama tidak ada di seed.");
        return $row;
    }

    protected function idGuru(string $nama): int
    {
        return (int) Database::value('SELECT id FROM guru WHERE nama = :n', ['n' => $nama]);
    }

    protected function idMapel(string $nama): int
    {
        return (int) Database::value('SELECT id FROM mapel WHERE nama = :n', ['n' => $nama]);
    }

    protected function idAdmin(): int
    {
        return (int) Database::value("SELECT id FROM users WHERE username = 'admin'");
    }

    /**
     * Menggeser semester aktif (id 2 di seed) supaya "hari ini" berada di tengah semester,
     * apa pun tanggal tes dijalankan. Data kehadiran contoh tidak dipakai oleh tes yang memanggil ini.
     *
     * @return array semester setelah digeser
     */
    protected function semesterAktifBerjalan(): array
    {
        $mulai = (new \DateTimeImmutable(today()))->modify('monday this week')->modify('-4 weeks')->format('Y-m-d');
        $selesai = (new \DateTimeImmutable(today()))->modify('+90 days')->format('Y-m-d');
        Database::execute(
            "UPDATE semester SET tgl_mulai = :m, tgl_selesai = :s WHERE id = 2 AND status = 'aktif'",
            ['m' => $mulai, 's' => $selesai]
        );
        return $this->semester(2);
    }
}
