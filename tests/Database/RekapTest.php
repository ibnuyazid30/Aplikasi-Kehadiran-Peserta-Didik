<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Core\Database;
use App\Services\RekapService;
use Tests\Support\DatabaseTestCase;

/**
 * Rumus rekap (bagian 12):
 *  - status HARIAN = input harian; bila tidak ada, S/I/A/D di SEMUA jam terisi hari itu;
 *  - % hadir = (hari terisi - hari tidak hadir) / hari terisi x 100;
 *  - rekap JAM hanya dari sesi per jam; C (cabut) hanya dihitung di rekap jam.
 *
 * Minggu 3–7 Agustus 2026 kelas X-1 dikosongkan lalu diisi data yang angkanya diketahui.
 */
final class RekapTest extends DatabaseTestCase
{
    private const DARI = '2026-08-03';
    private const SAMPAI = '2026-08-07';

    private array $semester;
    private array $kelas;
    /** @var list<int> */
    private array $siswa;
    private int $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semester = $this->semester(2);
        $this->kelas = $this->kelas('X-1', 2);
        $this->admin = $this->idAdmin();
        $this->siswa = array_map('intval', array_column(RekapService::anggota((int) $this->kelas['id']), 'id'));
        self::assertGreaterThanOrEqual(3, count($this->siswa));

        Database::execute(
            'DELETE FROM sesi_kehadiran WHERE kelas_id = :k AND tanggal BETWEEN :a AND :b',
            ['k' => $this->kelas['id'], 'a' => self::DARI, 'b' => self::SAMPAI]
        );
    }

    /** @param array<int, string> $absen siswa_id => status */
    private function sesi(string $tanggal, string $jenis, int $jamKe, array $absen): void
    {
        $id = Database::insert(
            "INSERT INTO sesi_kehadiran (semester_id, kelas_id, tanggal, jenis, jam_ke, diisi_oleh, peran_pengisi)
             VALUES (2, :k, :t, :j, :jam, :u, 'admin')",
            ['k' => $this->kelas['id'], 't' => $tanggal, 'j' => $jenis, 'jam' => $jamKe, 'u' => $this->admin]
        );
        foreach ($absen as $siswaId => $status) {
            Database::insert(
                'INSERT INTO kehadiran (sesi_id, siswa_id, status) VALUES (:s, :w, :st)',
                ['s' => $id, 'w' => $siswaId, 'st' => $status]
            );
        }
    }

    private function baris(array $rekap, int $siswaId): array
    {
        foreach ($rekap['baris'] as $b) {
            if ((int) $b['id'] === $siswaId) {
                return $b;
            }
        }
        self::fail("Siswa $siswaId tidak ada di rekap.");
    }

    public function testRekapRingkasSesuaiRumus(): void
    {
        [$a, $b] = $this->siswa;

        // Senin: input harian.
        $this->sesi('2026-08-03', 'harian', 0, [$a => 'S', $b => 'A']);
        // Selasa: hanya per jam. A izin di semua jam -> harian I. B alpa 1 jam + cabut 1 jam -> bukan harian.
        $this->sesi('2026-08-04', 'per_jam', 1, [$a => 'I', $b => 'A']);
        $this->sesi('2026-08-04', 'per_jam', 2, [$a => 'I', $b => 'C']);
        // Rabu: ada input harian (semua hadir) -> menang atas input per jam.
        $this->sesi('2026-08-05', 'harian', 0, []);
        $this->sesi('2026-08-05', 'per_jam', 1, [$a => 'S']);

        $rekap = RekapService::ringkas($this->kelas, $this->semester, self::DARI, self::SAMPAI);

        self::assertSame(3, $rekap['hari_terisi']);
        self::assertSame(5, $rekap['hari_efektif']);
        self::assertSame(3, $rekap['jam_terisi']);

        $ra = $this->baris($rekap, $a);
        self::assertSame([1, 1, 0, 0, 2], [$ra['S'], $ra['I'], $ra['A'], $ra['D'], $ra['tidak_hadir']]);
        self::assertEqualsWithDelta(100 / 3, $ra['persen'], 0.001);
        self::assertSame([1, 2, 0, 0, 0], [$ra['jS'], $ra['jI'], $ra['jA'], $ra['jD'], $ra['jC']]);

        $rb = $this->baris($rekap, $b);
        self::assertSame([0, 0, 1, 0, 1], [$rb['S'], $rb['I'], $rb['A'], $rb['D'], $rb['tidak_hadir']]);
        self::assertEqualsWithDelta(200 / 3, $rb['persen'], 0.001);
        self::assertSame([0, 0, 1, 0, 1], [$rb['jS'], $rb['jI'], $rb['jA'], $rb['jD'], $rb['jC']]);

        $lain = $this->baris($rekap, $this->siswa[2]);
        self::assertSame(0, $lain['tidak_hadir']);
        self::assertEqualsWithDelta(100.0, $lain['persen'], 0.001);

        $n = count($rekap['baris']);
        self::assertSame(3, $rekap['total']['tidak_hadir']);
        self::assertSame(1, $rekap['total']['jC']);
        self::assertEqualsWithDelta((3 * $n - 3) / (3 * $n) * 100, $rekap['total']['persen'], 0.001);
    }

    public function testStatusHarianDariJamMemakaiStatusTerbanyak(): void
    {
        [$a] = $this->siswa;
        $this->sesi('2026-08-06', 'per_jam', 1, [$a => 'A']);
        $this->sesi('2026-08-06', 'per_jam', 2, [$a => 'S']);
        $this->sesi('2026-08-06', 'per_jam', 3, [$a => 'S']);

        $ra = $this->baris(RekapService::ringkas($this->kelas, $this->semester, self::DARI, self::SAMPAI), $a);

        self::assertSame([1, 0, 0], [$ra['S'], $ra['A'], $ra['I']]);
        self::assertSame([2, 1], [$ra['jS'], $ra['jA']]);
    }

    public function testTanpaDataPersenKosong(): void
    {
        $rekap = RekapService::ringkas($this->kelas, $this->semester, self::DARI, self::SAMPAI);
        self::assertSame(0, $rekap['hari_terisi']);
        self::assertNull($rekap['baris'][0]['persen']);
        self::assertNull($rekap['total']['persen']);
    }

    public function testJenisTanggalMengenaliMingguDanLibur(): void
    {
        $jenis = RekapService::jenisTanggal($this->semester, '2026-08-14', '2026-08-17');
        self::assertSame('efektif', $jenis['2026-08-14']['jenis']);
        self::assertSame('bukan_sekolah', $jenis['2026-08-15']['jenis'], 'Sabtu tanpa jam pelajaran');
        self::assertSame('minggu', $jenis['2026-08-16']['jenis']);
        self::assertSame('libur', $jenis['2026-08-17']['jenis']);
        self::assertSame('Hari Kemerdekaan Republik Indonesia', $jenis['2026-08-17']['keterangan']);

        $luar = RekapService::jenisTanggal($this->semester, '2026-07-10', '2026-07-13');
        self::assertSame('luar_semester', $luar['2026-07-10']['jenis']);
        self::assertSame('efektif', $luar['2026-07-13']['jenis']);
    }

    public function testPeriodeDibatasiRentangSemester(): void
    {
        self::assertSame(['2026-07-13', '2026-08-01'], RekapService::periode($this->semester, '2026-01-01', '2026-08-01'));
        self::assertSame(['2026-08-01', '2026-12-19'], RekapService::periode($this->semester, '2026-08-01', '2027-03-01'));
        self::assertSame(['2026-08-01', '2026-08-10'], RekapService::periode($this->semester, '2026-08-10', '2026-08-01'));
    }
}
