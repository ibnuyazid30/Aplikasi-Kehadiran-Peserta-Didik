<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Services\KehadiranService;
use Tests\Support\DatabaseTestCase;

/**
 * Aturan input kehadiran (bagian 8–11): tanggal yang boleh diisi dan prioritas peran
 * Admin = Wali Kelas > Guru Mapel > Sekretaris.
 */
final class AturanKehadiranTest extends DatabaseTestCase
{
    public function testTanggalYangDitolak(): void
    {
        $x1 = $this->kelas('X-1', 2);
        $besok = (new \DateTimeImmutable(today()))->modify('+1 day')->format('Y-m-d');

        self::assertSame('Tidak bisa mengisi kehadiran untuk tanggal di masa depan.', KehadiranService::alasanTanggalDitolak($x1, $besok));
        self::assertSame('Hari libur: Hari Kemerdekaan Republik Indonesia.', KehadiranService::alasanTanggalDitolak($x1, '2026-08-17'));
        self::assertSame('Hari Minggu bukan hari sekolah.', KehadiranService::alasanTanggalDitolak($x1, '2026-08-16'));
        self::assertStringStartsWith('Tanggal di luar rentang semester aktif', (string) KehadiranService::alasanTanggalDitolak($x1, '2026-07-10'));
        self::assertSame('Tanggal tidak valid.', KehadiranService::alasanTanggalDitolak($x1, '2026-02-30'));
        self::assertNull(KehadiranService::alasanTanggalDitolak($x1, '2026-08-18'));

        self::assertSame('Data semester arsip tidak dapat diubah.', KehadiranService::alasanTanggalDitolak($this->kelas('X-1', 1), '2026-03-02'));
    }

    public function testSekretarisHanyaHariIniDanTidakMenimpaPeranLebihTinggi(): void
    {
        $kemarin = (new \DateTimeImmutable(today()))->modify('-1 day')->format('Y-m-d');
        self::assertSame('Sekretaris hanya bisa mengisi kehadiran hari ini.', KehadiranService::alasanReadOnly('sekretaris', 'harian', $kemarin, null, null));
        self::assertNull(KehadiranService::alasanReadOnly('sekretaris', 'harian', today(), null, null));

        $sesiWali = ['jenis' => 'harian', 'peran_pengisi' => 'wali_kelas', 'diverifikasi_oleh' => null, 'diisi_oleh' => 1];
        self::assertStringContainsString('tidak bisa diubah oleh Sekretaris Kelas', (string) KehadiranService::alasanReadOnly('sekretaris', 'harian', today(), $sesiWali, null));

        $sesiSekretaris = ['peran_pengisi' => 'sekretaris', 'diverifikasi_oleh' => 5] + $sesiWali;
        self::assertSame('Sudah diverifikasi Wali Kelas.', KehadiranService::alasanReadOnly('sekretaris', 'harian', today(), $sesiSekretaris, null));
        self::assertNull(KehadiranService::alasanReadOnly('wali_kelas', 'harian', today(), $sesiSekretaris, null), 'wali kelas boleh menimpa');
        self::assertNull(KehadiranService::alasanReadOnly('admin', 'harian', $kemarin, $sesiWali, null), 'admin setara wali kelas');
    }

    public function testGuruMapelHanyaPerJamDanJadwalnyaSendiri(): void
    {
        self::assertSame('Guru Mapel hanya mengisi kehadiran per jam.', KehadiranService::alasanReadOnly('guru_mapel', 'harian', today(), null, ['guru_id' => 1, 'berlaku_sampai' => null]));
        self::assertSame('Tidak ada jadwal pelajaran pada jam ini.', KehadiranService::alasanReadOnly('guru_mapel', 'per_jam', today(), null, null));
        // Tanpa login, guru_id pengguna = 0: jadwal guru lain.
        self::assertSame('Jam ini bukan jadwal mengajar Anda.', KehadiranService::alasanReadOnly('guru_mapel', 'per_jam', today(), null, ['guru_id' => 1, 'berlaku_sampai' => null]));
    }

    public function testSlotJadwalBerakhirHanyaUntukWaliDanAdmin(): void
    {
        $kemarin = (new \DateTimeImmutable(today()))->modify('-1 day')->format('Y-m-d');
        $tanggal = (new \DateTimeImmutable(today()))->modify('-3 days')->format('Y-m-d');
        $jadwalBerakhir = ['guru_id' => 1, 'berlaku_sampai' => $kemarin];

        self::assertStringContainsString('hanya bisa dikoreksi Wali Kelas atau Admin', (string) KehadiranService::alasanReadOnly('guru_mapel', 'per_jam', $tanggal, null, $jadwalBerakhir));
        self::assertNull(KehadiranService::alasanReadOnly('wali_kelas', 'per_jam', $tanggal, null, $jadwalBerakhir));
    }
}
