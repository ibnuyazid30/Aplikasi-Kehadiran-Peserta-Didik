<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Core\Database;
use App\Models\Jadwal;
use Tests\Support\DatabaseTestCase;

/**
 * Jadwal mingguan (GUR-10): di semester Aktif yang berjalan, perubahan jadwal berlaku mulai Senin depan;
 * slot yang sudah punya data kehadiran diakhiri (tidak diubah di tempat) sehingga data lama tetap utuh.
 *
 * Data contoh: kelas X-1 (semester 2) Senin jam 1 = Matematika — Budi Santoso,
 * Senin jam 7 = Biologi — Dewi Lestari; kelas XI-1 Senin jam 7 = Matematika — Budi Santoso.
 */
final class JadwalMingguanTest extends DatabaseTestCase
{
    private array $semester;
    private array $x1;
    private array $xi1;
    private int $budi;
    private string $seninDepan;
    private string $mingguIni;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semester = $this->semesterAktifBerjalan();
        $this->x1 = $this->kelas('X-1', 2);
        $this->xi1 = $this->kelas('XI-1', 2);
        $this->budi = $this->idGuru('Budi Santoso');
        $this->seninDepan = (new \DateTimeImmutable(today()))->modify('monday next week')->format('Y-m-d');
        $this->mingguIni = (new \DateTimeImmutable($this->seninDepan))->modify('-1 day')->format('Y-m-d');
    }

    private function nilai(string $mapel, string $guru): string
    {
        return $this->idMapel($mapel) . ':' . $this->idGuru($guru);
    }

    private function slot(array $kelas, string $tanggal, string $key): ?array
    {
        return Jadwal::gridKelas(2, (int) $kelas['id'], $tanggal)[$key] ?? null;
    }

    /** Memastikan slot punya data kehadiran (terkunci) dengan satu sesi pada awal semester. */
    private function kunciSlot(array $kelas, string $key): array
    {
        $baris = $this->slot($kelas, today(), $key);
        self::assertNotNull($baris);
        [$hari, $jamKe] = array_map('intval', explode('-', $key));
        $tanggal = (new \DateTimeImmutable($this->semester['tgl_mulai']))->modify('+' . ($hari - 1) . ' days')->format('Y-m-d');
        Database::execute(
            "DELETE FROM sesi_kehadiran WHERE kelas_id = :k AND tanggal = :t AND jenis = 'per_jam' AND jam_ke = :j",
            ['k' => $kelas['id'], 't' => $tanggal, 'j' => $jamKe]
        );
        Database::insert(
            "INSERT INTO sesi_kehadiran (semester_id, kelas_id, tanggal, jenis, jam_ke, jadwal_id, diisi_oleh, peran_pengisi)
             VALUES (2, :k, :t, 'per_jam', :j, :jd, :u, 'admin')",
            ['k' => $kelas['id'], 't' => $tanggal, 'j' => $jamKe, 'jd' => $baris['id'], 'u' => $this->idAdmin()]
        );
        return $baris;
    }

    public function testModeMingguanBerlakuSeninDepan(): void
    {
        $mode = Jadwal::mode($this->semester);
        self::assertSame('mingguan', $mode['mode']);
        self::assertSame($this->seninDepan, $mode['mulai']);
        self::assertSame($this->seninDepan, $mode['acuan']);
        self::assertFalse($mode['tutup']);
    }

    public function testSlotTerkunciDiakhiriMingguIniDanDigantiSeninDepan(): void
    {
        $lama = $this->kunciSlot($this->x1, '1-1');
        $jumlahSesi = (int) Database::value('SELECT COUNT(*) FROM sesi_kehadiran WHERE jadwal_id = :j', ['j' => $lama['id']]);

        $errors = Jadwal::simpanGrid(2, (int) $this->x1['id'], ['1-1' => $this->nilai('Fisika', 'Budi Santoso')]);

        self::assertSame([], $errors);
        $barisLama = Jadwal::find((int) $lama['id']);
        self::assertSame($this->mingguIni, $barisLama['berlaku_sampai'], 'baris lama diakhiri hari Minggu ini');
        self::assertSame((int) $this->idMapel('Matematika'), (int) $barisLama['mapel_id'], 'baris lama tidak diubah');
        self::assertSame('Matematika', $this->slot($this->x1, today(), '1-1')['mapel'], 'minggu ini tetap jadwal lama');
        $baru = $this->slot($this->x1, $this->seninDepan, '1-1');
        self::assertSame('Fisika', $baru['mapel']);
        self::assertSame($this->seninDepan, $baru['berlaku_mulai']);
        self::assertSame(
            $jumlahSesi,
            (int) Database::value('SELECT COUNT(*) FROM sesi_kehadiran WHERE jadwal_id = :j', ['j' => $lama['id']]),
            'data kehadiran lama tetap menunjuk jadwal lama'
        );
    }

    public function testPerubahanTertundaBisaDiubahLagiDanDibatalkan(): void
    {
        $lama = $this->kunciSlot($this->x1, '1-1');
        $asalMatematika = $this->nilai('Matematika', 'Budi Santoso');
        self::assertSame([], Jadwal::simpanGrid(2, (int) $this->x1['id'], ['1-1' => $this->nilai('Fisika', 'Budi Santoso')]));
        $tertunda = $this->slot($this->x1, $this->seninDepan, '1-1');

        // Diubah lagi sebelum berlaku: baris tertunda diubah di tempat, tidak menambah baris.
        $jumlah = (int) Database::value('SELECT COUNT(*) FROM jadwal WHERE kelas_id = :k', ['k' => $this->x1['id']]);
        self::assertSame([], Jadwal::simpanGrid(2, (int) $this->x1['id'], ['1-1' => $this->nilai('Biologi', 'Dewi Lestari')], ['1-1' => $this->nilai('Fisika', 'Budi Santoso')]));
        self::assertSame($jumlah, (int) Database::value('SELECT COUNT(*) FROM jadwal WHERE kelas_id = :k', ['k' => $this->x1['id']]));
        self::assertSame((int) $tertunda['id'], (int) $this->slot($this->x1, $this->seninDepan, '1-1')['id']);

        // Dikembalikan ke isi minggu ini: perubahan dibatalkan, jadwal lama berlaku lagi tanpa batas.
        self::assertSame([], Jadwal::simpanGrid(2, (int) $this->x1['id'], ['1-1' => $asalMatematika]));
        self::assertNull(Jadwal::find((int) $tertunda['id']));
        self::assertNull(Jadwal::find((int) $lama['id'])['berlaku_sampai']);
        self::assertSame((int) $lama['id'], (int) $this->slot($this->x1, $this->seninDepan, '1-1')['id']);
    }

    public function testBentrokGuruDitolak(): void
    {
        $errors = Jadwal::simpanGrid(2, (int) $this->x1['id'], ['1-7' => $this->nilai('Matematika', 'Budi Santoso')]);

        self::assertArrayHasKey('1-7', $errors);
        self::assertStringContainsString('sudah mengajar di kelas XI-1', $errors['1-7']);
        self::assertSame('Biologi', $this->slot($this->x1, $this->seninDepan, '1-7')['mapel'], 'tidak ada yang tersimpan');
    }

    public function testBentrokDiperiksaPerRentangTanggal(): void
    {
        // XI-1 Senin jam 7 (Budi) dikosongkan mulai Senin depan.
        $this->kunciSlot($this->xi1, '1-7');
        self::assertSame([], Jadwal::simpanGrid(2, (int) $this->xi1['id'], ['1-7' => '']));
        self::assertNull($this->slot($this->xi1, $this->seninDepan, '1-7'));
        self::assertSame('Matematika', $this->slot($this->xi1, today(), '1-7')['mapel']);

        // Budi bebas di jam itu mulai Senin depan, jadi boleh mengajar X-1.
        $this->kunciSlot($this->x1, '1-7');
        self::assertSame([], Jadwal::simpanGrid(2, (int) $this->x1['id'], ['1-7' => $this->nilai('Matematika', 'Budi Santoso')]));
        self::assertSame('Budi Santoso', $this->slot($this->x1, $this->seninDepan, '1-7')['guru']);
        self::assertSame('Dewi Lestari', $this->slot($this->x1, today(), '1-7')['guru']);
    }

    public function testGuruHanyaBolehMengubahSlotSendiri(): void
    {
        $errors = Jadwal::simpanGrid(2, (int) $this->x1['id'], ['1-3' => $this->nilai('Matematika', 'Budi Santoso')], [], $this->budi);
        self::assertStringContainsString('slot milik Siti Rahmawati', $errors['1-3'] ?? '');

        $errors = Jadwal::simpanGrid(2, (int) $this->x1['id'], ['1-1' => $this->nilai('Bahasa Indonesia', 'Siti Rahmawati')], [], $this->budi);
        self::assertStringContainsString('hanya bisa mengisi slot dengan diri sendiri', $errors['1-1'] ?? '');
    }

    public function testGuruHarusMengampuMapel(): void
    {
        $errors = Jadwal::simpanGrid(2, (int) $this->x1['id'], ['1-1' => $this->nilai('Bahasa Indonesia', 'Budi Santoso')]);
        self::assertStringContainsString('tidak mengampu', $errors['1-1'] ?? '');
    }

    public function testPerubahanOrangLainSejakHalamanDibuka(): void
    {
        $errors = Jadwal::simpanGrid(
            2,
            (int) $this->x1['id'],
            ['1-1' => $this->nilai('Fisika', 'Budi Santoso')],
            ['1-1' => $this->nilai('Biologi', 'Dewi Lestari')]
        );
        self::assertStringContainsString('sudah diubah oleh orang lain', $errors['1-1'] ?? '');
    }

    public function testSemesterBerakhirSebelumSeninDepanTidakBisaDiubah(): void
    {
        Database::execute('UPDATE semester SET tgl_selesai = :s WHERE id = 2', ['s' => $this->mingguIni]);
        $semester = $this->semester(2);
        self::assertTrue(Jadwal::mode($semester)['tutup']);

        $errors = Jadwal::simpanGrid(2, (int) $this->x1['id'], ['1-1' => $this->nilai('Fisika', 'Budi Santoso')]);
        self::assertStringContainsString('Semester berakhir sebelum Senin depan', $errors['_'] ?? '');
    }

    public function testSemesterArsipHanyaDibaca(): void
    {
        $arsip = $this->semester(1);
        self::assertSame('arsip', Jadwal::mode($arsip)['mode']);
        $x1Lama = $this->kelas('X-1', 1);

        $errors = Jadwal::simpanGrid(1, (int) $x1Lama['id'], ['1-1' => '']);
        self::assertSame(['_' => 'Jadwal semester arsip tidak dapat diubah.'], $errors);
    }

    public function testSemesterDraftLangsungBerlaku(): void
    {
        Database::execute("UPDATE semester SET status = 'draft' WHERE id = 2");
        $mode = Jadwal::mode($this->semester(2));
        self::assertSame('langsung', $mode['mode']);
        self::assertNull($mode['mulai']);
    }
}
