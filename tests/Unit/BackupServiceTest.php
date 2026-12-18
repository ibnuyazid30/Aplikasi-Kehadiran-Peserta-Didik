<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\BackupService;
use PHPUnit\Framework\TestCase;

/**
 * Pembacaan folder backup (README bagian 9, KAM-12/13). Folder = BACKUP_DIR uji (folder sementara).
 */
final class BackupServiceTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = BackupService::folder();
        @mkdir($this->dir, 0700, true);
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            unlink($f);
        }
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            unlink($f);
        }
        parent::tearDown();
    }

    private function buat(string $nama, string $isi = 'x'): void
    {
        file_put_contents($this->dir . '/' . $nama, $isi);
    }

    public function testFolderMengikutiBackupDirLingkungan(): void
    {
        self::assertSame($GLOBALS['TES_LINGKUNGAN']['BACKUP_DIR'], $this->dir);
    }

    public function testDaftarHanyaFileSahTerbaruDiAtas(): void
    {
        $this->buat('kehadiran-harian-20261201-013000.sql.gz', '12345');
        $this->buat('kehadiran-berkas-20261201-013000.tar.gz');
        $this->buat('kehadiran-20261205-101500.sql.gz');
        $this->buat('kehadiran-harian-20261203-013000.sql.gz');
        // Tidak sah: jenis & ekstensi tidak cocok, nama asing, status.
        $this->buat('kehadiran-berkas-20261201-013000.sql.gz');
        $this->buat('kehadiran-harian-20261201-013000.tar.gz');
        $this->buat('catatan.txt');
        $this->buat('status.json', '{}');

        $daftar = BackupService::daftar();

        self::assertSame([
            'kehadiran-20261205-101500.sql.gz',
            'kehadiran-harian-20261203-013000.sql.gz',
            'kehadiran-berkas-20261201-013000.tar.gz',
            'kehadiran-harian-20261201-013000.sql.gz',
        ], array_column($daftar, 'nama'));
        self::assertSame(['update', 'harian', 'berkas', 'harian'], array_column($daftar, 'jenis'));
        self::assertSame(5, $daftar[3]['ukuran']);
        self::assertSame('2026-12-03 01:30:00', $daftar[1]['waktu']->format('Y-m-d H:i:s'));
    }

    public function testInfoMenolakNamaBerbahaya(): void
    {
        self::assertNull(BackupService::info('../../etc/passwd'));
        self::assertNull(BackupService::info('status.json'));
        self::assertNull(BackupService::info('kehadiran-harian-20261201-013000.sql.gz'), 'file tidak ada');
        self::assertSame($this->dir . '/passwd', BackupService::path('../../etc/passwd'));
    }

    public function testPeringatan(): void
    {
        self::assertStringContainsString('Belum ada backup harian', (string) BackupService::peringatan());

        $kemarin = now()->modify('-1 day')->format('Ymd');
        $this->buat("kehadiran-harian-$kemarin-013000.sql.gz");
        self::assertNull(BackupService::peringatan());

        $this->buat('status.json', '{"waktu":"2026-12-18 01:30:02","berhasil":false,"pesan":"mysqldump gagal"}');
        self::assertStringContainsString('GAGAL: mysqldump gagal', (string) BackupService::peringatan());

        unlink($this->dir . '/status.json');
        unlink($this->dir . "/kehadiran-harian-$kemarin-013000.sql.gz");
        $lama = now()->modify('-4 days')->format('Ymd');
        $this->buat("kehadiran-harian-$lama-013000.sql.gz");
        self::assertStringContainsString('hari yang lalu', (string) BackupService::peringatan());
    }

    public function testUkuranTerbaca(): void
    {
        self::assertSame('512 B', BackupService::ukuranTerbaca(512));
        self::assertSame('1,5 KB', BackupService::ukuranTerbaca(1536));
        self::assertSame('2,0 MB', BackupService::ukuranTerbaca(2 * 1024 * 1024));
    }
}
