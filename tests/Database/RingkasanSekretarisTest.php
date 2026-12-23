<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Core\Database;
use App\Services\KehadiranService;
use Tests\Support\DatabaseTestCase;

/**
 * Ringkasan kelas hari ini di halaman Sekretaris: jumlah hadir/tidak hadir, nama + status, cabut per jam,
 * dan jam terisi. Kamis 15 Oktober 2026 kelas X-1 dikosongkan lalu diisi data yang diketahui
 * (8 jam pelajaran: jam ke-5 selesai 11.15, jam ke-6 selesai 12.00).
 */
final class RingkasanSekretarisTest extends DatabaseTestCase
{
    private const TANGGAL = '2026-10-15';

    private array $x1;
    /** @var list<array> */
    private array $siswa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->x1 = $this->kelas('X-1', 2);
        $this->siswa = KehadiranService::siswaKelas((int) $this->x1['id']);
        Database::execute(
            'DELETE FROM sesi_kehadiran WHERE kelas_id = :k AND tanggal = :t',
            ['k' => $this->x1['id'], 't' => self::TANGGAL]
        );
    }

    /** @param array<int, string> $absen siswa_id => status */
    private function sesi(int $jamKe, array $absen): void
    {
        $id = Database::insert(
            "INSERT INTO sesi_kehadiran (semester_id, kelas_id, tanggal, jenis, jam_ke, diisi_oleh, peran_pengisi)
             VALUES (2, :k, :t, :j, :jam, :u, 'sekretaris')",
            ['k' => $this->x1['id'], 't' => self::TANGGAL, 'j' => $jamKe === 0 ? 'harian' : 'per_jam', 'jam' => $jamKe, 'u' => $this->idAdmin()]
        );
        foreach ($absen as $siswaId => $status) {
            Database::insert(
                "INSERT INTO kehadiran (sesi_id, siswa_id, status, keterangan) VALUES (:s, :w, :st, 'rahasia')",
                ['s' => $id, 'w' => $siswaId, 'st' => $status]
            );
        }
    }

    private function ringkasan(string $jam = '11:30:00'): array
    {
        return KehadiranService::ringkasanKelas($this->x1, self::TANGGAL, $jam);
    }

    public function testJumlahNamaDanStatus(): void
    {
        [$a, $b, $c] = $this->siswa;
        $this->sesi(0, [(int) $a['id'] => 'S', (int) $c['id'] => 'A']);

        $r = $this->ringkasan();

        self::assertTrue($r['harian_terisi']);
        self::assertSame(2, $r['tidak_hadir']);
        self::assertSame(count($this->siswa) - 2, $r['hadir']);
        self::assertSame(
            [['no_absen' => (int) $a['no_absen'], 'nama' => $a['nama'], 'status' => 'S'],
             ['no_absen' => (int) $c['no_absen'], 'nama' => $c['nama'], 'status' => 'A']],
            $r['siswa'],
            'hanya nomor absen, nama, status: tanpa NIS/NISN dan keterangan'
        );
    }

    public function testHarianBelumDiisiTidakDianggapSemuaHadir(): void
    {
        $this->sesi(1, []);
        $r = $this->ringkasan();
        self::assertFalse($r['harian_terisi']);
        self::assertNull($r['hadir']);
        self::assertNull($r['tidak_hadir']);
        self::assertSame([], $r['siswa']);
    }

    public function testSemuaHadirBerbedaDariBelumDiisi(): void
    {
        $this->sesi(0, []);
        $r = $this->ringkasan();
        self::assertTrue($r['harian_terisi']);
        self::assertSame([count($this->siswa), 0], [$r['hadir'], $r['tidak_hadir']]);
    }

    public function testCabutPerSiswaBesertaJamnya(): void
    {
        [$a, $b] = $this->siswa;
        $this->sesi(2, [(int) $b['id'] => 'C', (int) $a['id'] => 'S']);
        $this->sesi(5, [(int) $b['id'] => 'C']);
        self::assertSame(
            [['no_absen' => (int) $b['no_absen'], 'nama' => $b['nama'], 'jam' => [2, 5]]],
            $this->ringkasan()['cabut']
        );
    }

    public function testJamTerisiHanyaDariJamYangSudahSelesai(): void
    {
        $this->sesi(1, []);
        $this->sesi(3, []);
        $this->sesi(6, []); // diisi, tetapi pukul 11.30 jam ke-6 belum selesai
        self::assertSame([5, 2], [$this->ringkasan('11:30:00')['jam_selesai'], $this->ringkasan('11:30:00')['jam_terisi']]);
        self::assertSame([6, 3], [$this->ringkasan('12:00:00')['jam_selesai'], $this->ringkasan('12:00:00')['jam_terisi']]);
        self::assertSame([0, 0], [$this->ringkasan('06:30:00')['jam_selesai'], $this->ringkasan('06:30:00')['jam_terisi']]);
    }

    public function testSiswaTidakAktifTidakIkut(): void
    {
        [$a, $b] = $this->siswa;
        $this->sesi(0, [(int) $a['id'] => 'A', (int) $b['id'] => 'S']);
        Database::execute("UPDATE siswa SET status = 'keluar' WHERE id = :id", ['id' => $a['id']]);
        $r = $this->ringkasan();
        self::assertSame([$b['nama']], array_column($r['siswa'], 'nama'));
        self::assertSame(count($this->siswa) - 2, $r['hadir']);
    }
}
