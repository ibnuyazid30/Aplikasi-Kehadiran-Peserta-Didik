<?php

declare(strict_types=1);

namespace Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\HttpTestCase;

/**
 * Hak akses per peran (bagian 14; KAM-08) dan halaman utama tiap peran bisa dibuka.
 *
 * Akun contoh: admin; budisantoso = Wali Kelas X-1 (kelas id 3) + Guru Mapel;
 * sitirahmawati = Wali Kelas XI-1 (id 4); 0101234502 = Sekretaris X-1.
 * Kelas id 1 = X-1 semester arsip.
 */
final class HakAksesTest extends HttpTestCase
{
    private const AKUN = [
        'admin'      => ['admin', 'admin123'],
        'wali'       => ['budisantoso', 'demo123'],
        'sekretaris' => ['0101234502', 'demo123'],
    ];

    private function masuk(string $siapa): void
    {
        [$u, $p] = self::AKUN[$siapa];
        $r = $this->login($siapa, $u, $p);
        self::assertSame('/', $this->alamatRedirect($r), "login $u");
    }

    public static function halamanAdmin(): array
    {
        $daftar = [
            '/', '/admin/mapel', '/admin/guru', '/admin/siswa', '/admin/import', '/admin/kelas', '/admin/jam',
            '/admin/jadwal', '/admin/hari-libur', '/admin/semester', '/admin/pengaturan', '/admin/akun',
            '/admin/backup', '/admin/koreksi', '/admin/cetak', '/admin/statistik', '/rekap', '/rekap/mapel',
            '/kelas/3/kehadiran', '/kelas/3/siswa',
        ];
        return array_combine($daftar, array_map(static fn ($p) => [$p], $daftar));
    }

    #[DataProvider('halamanAdmin')]
    public function testHalamanAdminTerbuka(string $path): void
    {
        $this->masuk('admin');
        $r = $this->get('admin', $path);
        self::assertSame(200, $r['status'], "$path: " . $this->alert($r));
        self::assertStringNotContainsString('Kesalahan Server', $r['body']);
    }

    public function testWaliKelasDanGuruMapel(): void
    {
        $this->masuk('wali');
        foreach (['/', '/kelas/3/kehadiran', '/kelas/3/siswa', '/kelas/3/sekretaris', '/mengajar', '/jadwal-pelajaran', '/rekap'] as $path) {
            self::assertSame(200, $this->get('wali', $path)['status'], $path);
        }
        foreach (['/admin/guru', '/admin/backup', '/kelas/4/siswa', '/kelas/4/kehadiran', '/sekretaris'] as $path) {
            self::assertSame(403, $this->get('wali', $path)['status'], "$path harus 403");
        }
    }

    public function testSekretaris(): void
    {
        $this->masuk('sekretaris');
        self::assertSame(200, $this->get('sekretaris', '/sekretaris')['status']);
        foreach (['/admin/siswa', '/kelas/3/siswa', '/mengajar', '/admin/statistik/data?jenis=keaktifan'] as $path) {
            self::assertSame(403, $this->get('sekretaris', $path)['status'], "$path harus 403");
        }
    }

    public function testTulisKeSemesterArsipDitolak(): void
    {
        $this->masuk('admin');
        $r = $this->post('admin', '/kelas/1/siswa', ['nama' => 'Uji Arsip', 'jenis_kelamin' => 'L'], '/kelas/1/siswa');
        self::assertSame(403, $r['status']);
        self::assertStringContainsString('Data semester arsip tidak dapat diubah.', $r['body']);
        self::assertSame(200, $this->get('admin', '/kelas/1/siswa')['status'], 'arsip tetap bisa dibaca');
    }

    public function testHalamanTidakAda404(): void
    {
        $this->masuk('admin');
        self::assertSame(404, $this->get('admin', '/tidak-ada-halaman-ini')['status']);
    }

    public function testJadwalPelajaranGuruBukanUntukAdmin(): void
    {
        $this->masuk('admin');
        self::assertSame(403, $this->get('admin', '/jadwal-pelajaran')['status'], 'Admin memakai /admin/jadwal');
    }
}
