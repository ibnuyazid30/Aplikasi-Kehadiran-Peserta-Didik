<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Fungsi bantu di app/Core/helpers.php.
 */
final class HelpersTest extends TestCase
{
    public function testEscapeMenetralkanHtml(): void
    {
        self::assertSame('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', e('<script>alert("x")</script>'));
        self::assertSame('&#039;', e("'"));
        self::assertSame('', e(null));
        self::assertSame('12', e(12));
    }

    public function testNamaHari(): void
    {
        self::assertSame('Senin', nama_hari(1));
        self::assertSame('Jumat', nama_hari(5));
        self::assertSame('Minggu', nama_hari(7));
        self::assertSame('-', nama_hari(9));
    }

    public function testTanggalIndonesia(): void
    {
        self::assertSame('17 Agustus 2026', tanggal_indo('2026-08-17'));
        self::assertSame('Senin, 17 Agustus 2026', tanggal_indo('2026-08-17', true));
        self::assertSame('-', tanggal_indo(null));
        self::assertSame('-', tanggal_indo(''));
    }

    #[DataProvider('labelStatus')]
    public function testLabelStatusSiswa(string $status, string $label): void
    {
        self::assertSame($label, label_status_siswa($status));
    }

    public static function labelStatus(): array
    {
        return [['aktif', 'Aktif'], ['pindah', 'Pindah'], ['keluar', 'Keluar'], ['lulus', 'Lulus'], ['lain', 'lain']];
    }

    public function testLabelPeran(): void
    {
        self::assertSame('Admin', label_peran('admin'));
        self::assertSame('Wali Kelas', label_peran('wali_kelas'));
        self::assertSame('Guru Mapel', label_peran('guru_mapel'));
        self::assertSame('Sekretaris Kelas', label_peran('sekretaris'));
    }

    public function testTodaySesuaiZonaWaktuAplikasi(): void
    {
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', today());
        self::assertSame(now()->format('Y-m-d'), today());
    }
}
