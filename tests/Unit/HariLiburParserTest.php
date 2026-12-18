<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\HariLiburService;
use PHPUnit\Framework\TestCase;

/**
 * Pembaca kalender libur nasional (iCal) dan CSV hari libur (README bagian Hari Libur, ADM-21).
 */
final class HariLiburParserTest extends TestCase
{
    private ?string $fileCsv = null;

    protected function tearDown(): void
    {
        if ($this->fileCsv !== null) {
            @unlink($this->fileCsv);
        }
        parent::tearDown();
    }

    public function testIcsLiburNasionalPerayaanDanAcaraBeberapaHari(): void
    {
        $ics = implode("\r\n", [
            'BEGIN:VCALENDAR',
            'BEGIN:VEVENT',
            'DTSTART;VALUE=DATE:20260817',
            'DTEND;VALUE=DATE:20260818',
            'SUMMARY:Hari Kemerdekaan Indonesia',
            'DESCRIPTION:Hari libur nasional',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'DTSTART;VALUE=DATE:20261231',
            'DTEND;VALUE=DATE:20270101',
            'SUMMARY:Malam Tahun Baru',
            'DESCRIPTION:Perayaan\\nUntuk menyembunyikan perayaan',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'DTSTART;VALUE=DATE:20270310',
            'DTEND;VALUE=DATE:20270312',
            'SUMMARY:Idul Fitri\\, 1448 H',
            ' (belum pasti)',
            'DESCRIPTION:Hari libur nasional',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'DTSTART:20270101T090000Z',
            'SUMMARY:Acara berjam (diabaikan)',
            'END:VEVENT',
            'END:VCALENDAR',
        ]);

        $hasil = HariLiburService::bacaIcs($ics);

        self::assertSame([
            ['tanggal' => '2026-08-17', 'keterangan' => 'Hari Kemerdekaan Indonesia', 'jenis' => 'nasional'],
            ['tanggal' => '2026-12-31', 'keterangan' => 'Malam Tahun Baru', 'jenis' => 'perayaan'],
            ['tanggal' => '2027-03-10', 'keterangan' => 'Idul Fitri, 1448 H(belum pasti)', 'jenis' => 'nasional'],
            ['tanggal' => '2027-03-11', 'keterangan' => 'Idul Fitri, 1448 H(belum pasti)', 'jenis' => 'nasional'],
        ], $hasil);
    }

    public function testIcsKosongAtauBukanIcs(): void
    {
        self::assertSame([], HariLiburService::bacaIcs(''));
        self::assertSame([], HariLiburService::bacaIcs('<html>bukan kalender</html>'));
    }

    public function testCsvBerbagaiFormatTanggalDanBarisSalah(): void
    {
        $this->fileCsv = tempnam(sys_get_temp_dir(), 'libur') ?: null;
        self::assertNotNull($this->fileCsv);
        file_put_contents($this->fileCsv, implode("\n", [
            'tanggal;keterangan',
            '2026-08-17;Hari Kemerdekaan',
            '25/12/2026;Natal',
            '1/1/2027;Tahun Baru',
            '20-05-2027;Kenaikan',
            '2026-02-30;Tanggal mustahil',
            '17/08/2026;',
        ]) . "\n");

        $hasil = HariLiburService::bacaCsv($this->fileCsv);

        self::assertCount(6, $hasil);
        self::assertSame(['2026-08-17', '2026-12-25', '2027-01-01', '2027-05-20'], array_column(array_slice($hasil, 0, 4), 'tanggal'));
        foreach (array_slice($hasil, 0, 4) as $baris) {
            self::assertArrayNotHasKey('error', $baris);
            self::assertSame('csv', $baris['jenis']);
        }
        self::assertStringContainsString('tidak valid', $hasil[4]['error']);
        self::assertSame('Keterangan wajib diisi.', $hasil[5]['error']);
    }
}
