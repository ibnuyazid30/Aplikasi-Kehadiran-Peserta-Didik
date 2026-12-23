<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Core\Database;
use App\Core\View;
use Tests\Support\HttpTestCase;

/**
 * Siswa Perlu Perhatian: hak akses riwayat siswa, batas di Pengaturan Sekolah, dan isi kartu di Beranda.
 *
 * budisantoso = Wali Kelas X-1 (kelas id 3); sitirahmawati = Wali Kelas XI-1 (id 4);
 * 0101234502 = Sekretaris X-1.
 */
final class PeringatanHttpTest extends HttpTestCase
{
    private static function siswaPertama(int $kelasId): int
    {
        return (int) Database::value('SELECT siswa_id FROM anggota_kelas WHERE kelas_id = :k ORDER BY no_absen LIMIT 1', ['k' => $kelasId]);
    }

    public function testRiwayatSiswaHanyaUntukWaliKelasnyaDanAdmin(): void
    {
        $x1 = self::siswaPertama(3);
        $xi1 = self::siswaPertama(4);
        $this->login('admin', 'admin', 'admin123');
        $this->login('wali', 'budisantoso', 'demo123');
        $this->login('waliLain', 'sitirahmawati', 'demo123');
        $this->login('sekretaris', '0101234502', 'demo123');

        foreach (['wali', 'admin'] as $siapa) {
            $r = $this->get($siapa, "/kelas/3/siswa/$x1/riwayat?dari=2026-09-01&sampai=2026-09-30");
            self::assertSame(200, $r['status'], $siapa);
            self::assertStringContainsString('Riwayat Ketidakhadiran', $r['body']);
            self::assertStringContainsString('1 September 2026 s.d. 30 September 2026', $r['body']);
            self::assertStringContainsString('Kembali ke Beranda', $r['body']);
        }
        self::assertSame(404, $this->get('wali', "/kelas/3/siswa/$xi1/riwayat")['status'], 'siswa kelas lain lewat kelas sendiri');
        self::assertSame(403, $this->get('wali', "/kelas/4/siswa/$xi1/riwayat")['status'], 'kelas lain');
        self::assertSame(403, $this->get('waliLain', "/kelas/3/siswa/$x1/riwayat")['status']);
        self::assertSame(403, $this->get('sekretaris', "/kelas/3/siswa/$x1/riwayat")['status']);
        self::assertSame(403, $this->get('wali', "/admin/statistik/siswa/$x1")['status'], 'halaman statistik tetap khusus Admin');

        $r = $this->get('admin', "/admin/statistik/siswa/$x1");
        self::assertSame(200, $r['status']);
        self::assertStringContainsString('Kembali ke Statistik', $r['body']);
    }

    /**
     * Semester aktif digeser sementara supaya mencakup hari ini: di luar rentang semester kartu
     * tidak tampil untuk siapa pun, sehingga tes "tidak melihat" tidak membuktikan apa-apa.
     */
    public function testHanyaWaliKelasDanAdminMelihatPeringatan(): void
    {
        $lama = Database::fetch('SELECT tgl_mulai, tgl_selesai FROM semester WHERE id = 2');
        $geser = static fn (string $h) => (new \DateTimeImmutable(today()))->modify($h)->format('Y-m-d');
        try {
            Database::execute('UPDATE semester SET tgl_mulai = :a, tgl_selesai = :b WHERE id = 2', ['a' => $geser('-60 days'), 'b' => $geser('+60 days')]);
            // Guru Mapel yang bukan wali kelas di semester aktif.
            Database::execute("UPDATE users SET wajib_ganti_password = 0 WHERE username = 'dewilestari'");
            foreach ([['admin', 'admin123'], ['budisantoso', 'demo123'], ['dewilestari', 'guru123'], ['0101234502', 'demo123']] as [$u, $p]) {
                self::assertSame('/', $this->alamatRedirect($this->login($u, $u, $p)), "login $u");
            }
            foreach (['admin', 'budisantoso'] as $u) {
                self::assertStringContainsString('Siswa Perlu Perhatian', $this->get($u, '/')['body'], $u);
            }
            $guru = $this->get('dewilestari', '/');
            self::assertStringContainsString('Guru Mapel', $guru['body']);
            foreach (['dewilestari' => ['/'], '0101234502' => ['/', '/sekretaris']] as $u => $halaman) {
                foreach ($halaman as $path) {
                    $r = $this->get((string) $u, $path);
                    self::assertSame(200, $r['status']);
                    self::assertStringNotContainsString('Siswa Perlu Perhatian', $r['body'], "$u $path");
                }
            }
        } finally {
            Database::execute('UPDATE semester SET tgl_mulai = :a, tgl_selesai = :b WHERE id = 2', ['a' => $lama['tgl_mulai'], 'b' => $lama['tgl_selesai']]);
            Database::execute("UPDATE users SET wajib_ganti_password = 1 WHERE username = 'dewilestari'");
        }
    }

    public function testBatasDiPengaturanDivalidasiDanDisimpan(): void
    {
        $this->login('admin', 'admin', 'admin123');
        $form = [];
        foreach (Database::fetchAll('SELECT `key`, `value` FROM pengaturan') as $r) {
            $form[$r['key']] = (string) $r['value'];
        }
        $form = array_diff_key($form, array_flip(['logo_sekolah', 'logo_pemda', 'password_default_guru_hash', 'password_default_sekretaris_hash']));
        $nilai = static fn (string $k) => Database::value('SELECT `value` FROM pengaturan WHERE `key` = :k', ['k' => $k]);

        try {
            foreach (['31', '-1', '', '2.5', 'x'] as $salah) {
                $this->post('admin', '/admin/pengaturan', ['batas_alpa_hari' => $salah] + $form);
                self::assertStringContainsString('Batas Alpa berupa angka 0 sampai 30 hari.', $this->get('admin', '/admin/pengaturan')['body'], "nilai '$salah'");
            }
            $this->post('admin', '/admin/pengaturan', ['batas_cabut_jam' => '101'] + $form);
            self::assertStringContainsString('Batas Cabut berupa angka 0 sampai 100 jam.', $this->get('admin', '/admin/pengaturan')['body']);
            self::assertSame(['3', '4'], [$nilai('batas_alpa_hari'), $nilai('batas_cabut_jam')], 'nilai salah tidak tersimpan');

            $this->post('admin', '/admin/pengaturan', ['batas_alpa_hari' => '05', 'batas_cabut_jam' => '0'] + $form);
            self::assertSame(['5', '0'], [$nilai('batas_alpa_hari'), $nilai('batas_cabut_jam')]);
        } finally {
            Database::execute("UPDATE pengaturan SET `value` = '3' WHERE `key` = 'batas_alpa_hari'");
            Database::execute("UPDATE pengaturan SET `value` = '4' WHERE `key` = 'batas_cabut_jam'");
        }
    }

    // -----------------------------------------------------------------
    // Isi kartu (dirender langsung supaya tidak bergantung pada tanggal tes dijalankan)
    // -----------------------------------------------------------------

    private static function kartu(int $jumlah, bool $semuaKelas): string
    {
        $siswa = [];
        for ($i = 1; $i <= $jumlah; $i++) {
            $siswa[] = ['id' => $i, 'nama' => "Siswa <b>$i</b>", 'kelas_id' => 3, 'kelas' => 'X-1',
                'alpa' => 3, 'cabut' => 1, 'terakhir' => '2026-09-10'];
        }
        return View::partial('dashboard/_peringatan', [
            'peringatan' => ['dari' => '2026-08-17', 'sampai' => '2026-09-15', 'batas' => ['alpa' => 3, 'cabut' => 4], 'siswa' => $siswa],
            'semuaKelas' => $semuaKelas,
        ]);
    }

    public function testKartuAdminSepuluhTeratasWaliSemua(): void
    {
        $admin = self::kartu(12, true);
        [$atas, $sisa] = explode('id="peringatan-sisa"', $admin, 2);
        self::assertSame(10, substr_count($atas, '/riwayat?'));
        self::assertSame(2, substr_count($sisa, '/riwayat?'));
        self::assertStringContainsString('Tampilkan 2 siswa lainnya', $sisa);

        self::assertStringNotContainsString('peringatan-sisa', self::kartu(10, true));
        $wali = self::kartu(12, false);
        self::assertSame(12, substr_count($wali, '/riwayat?'));
        self::assertStringNotContainsString('peringatan-sisa', $wali);
        self::assertStringNotContainsString('<b>', $wali, 'nama di-escape');
        self::assertStringContainsString('Alpa minimal 3 hari atau cabut minimal 4 jam', $wali);
    }

    public function testKartuKosong(): void
    {
        self::assertStringContainsString('Tidak ada siswa yang melewati batas.', self::kartu(0, false));
    }
}
