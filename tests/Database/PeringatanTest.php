<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Core\Database;
use App\Models\Pengaturan;
use App\Services\PeringatanService;
use App\Services\RekapService;
use Tests\Support\DatabaseTestCase;

/**
 * Siswa Perlu Perhatian di Beranda: alpa >= batas (hari) atau cabut >= batas (jam) dalam 30 hari
 * terakhir, dengan cara hitung yang sama seperti rekap.
 *
 * "Hari ini" = Selasa 15 September 2026, jadi periodenya 17 Agustus s.d. 15 September 2026.
 * Kehadiran contoh di semester 2 dikosongkan, kecuali di tes yang membandingkan dengan rekap.
 */
final class PeringatanTest extends DatabaseTestCase
{
    private const HARI_INI = '2026-09-15';

    private array $semester;
    private array $x1;
    /** @var list<int> */
    private array $siswa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semester = $this->semester(2);
        $this->x1 = $this->kelas('X-1', 2);
        $this->siswa = array_map('intval', array_column(RekapService::anggota((int) $this->x1['id']), 'id'));
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        // Pengaturan yang diubah tes sudah di-rollback; buang salinannya di memori.
        (new \ReflectionProperty(Pengaturan::class, 'cache'))->setValue(null, null);
    }

    private function kosongkan(): void
    {
        Database::execute('DELETE FROM sesi_kehadiran WHERE semester_id = 2');
    }

    /** @param array<int, string> $absen siswa_id => status */
    private function sesi(string $tanggal, int $jamKe, array $absen, ?array $kelas = null): void
    {
        $id = Database::insert(
            "INSERT INTO sesi_kehadiran (semester_id, kelas_id, tanggal, jenis, jam_ke, diisi_oleh, peran_pengisi)
             VALUES (2, :k, :t, :j, :jam, :u, 'admin')",
            ['k' => ($kelas ?? $this->x1)['id'], 't' => $tanggal, 'j' => $jamKe === 0 ? 'harian' : 'per_jam',
             'jam' => $jamKe, 'u' => $this->idAdmin()]
        );
        foreach ($absen as $siswaId => $status) {
            Database::insert(
                'INSERT INTO kehadiran (sesi_id, siswa_id, status) VALUES (:s, :w, :st)',
                ['s' => $id, 'w' => $siswaId, 'st' => $status]
            );
        }
    }

    /** @return array<int, array> siswa_id => baris */
    private function daftar(?array $kelas = null): array
    {
        $hasil = PeringatanService::daftar($this->semester, $kelas === null ? null : (int) $kelas['id'], self::HARI_INI);
        self::assertNotNull($hasil);
        return array_column($hasil['siswa'], null, 'id');
    }

    public function testTepatDiBatasMasukDanDiBawahBatasTidak(): void
    {
        $this->kosongkan();
        [$a, $b, $c, $d] = $this->siswa;
        // A alpa 3 hari (masuk), B alpa 2 hari (tidak).
        $this->sesi('2026-09-08', 0, [$a => 'A', $b => 'A']);
        $this->sesi('2026-09-09', 0, [$a => 'A', $b => 'A']);
        $this->sesi('2026-09-10', 0, [$a => 'A', $b => 'S']);
        // C cabut 4 jam (masuk), D cabut 3 jam (tidak).
        $this->sesi('2026-09-08', 1, [$c => 'C', $d => 'C']);
        $this->sesi('2026-09-08', 2, [$c => 'C', $d => 'C']);
        $this->sesi('2026-09-14', 1, [$c => 'C', $d => 'C']);
        $this->sesi('2026-09-14', 2, [$c => 'C']);

        $daftar = $this->daftar($this->x1);

        self::assertEqualsCanonicalizing([$a, $c], array_keys($daftar));
        self::assertSame([3, 0, '2026-09-10'], [$daftar[$a]['alpa'], $daftar[$a]['cabut'], $daftar[$a]['terakhir']]);
        self::assertSame([0, 4, '2026-09-14'], [$daftar[$c]['alpa'], $daftar[$c]['cabut'], $daftar[$c]['terakhir']]);
    }

    public function testSakitIzinDispensasiTidakDihitung(): void
    {
        $this->kosongkan();
        [$a] = $this->siswa;
        foreach (['2026-09-07' => 'S', '2026-09-08' => 'I', '2026-09-09' => 'D', '2026-09-10' => 'A', '2026-09-11' => 'A'] as $t => $st) {
            $this->sesi($t, 0, [$a => $st]);
        }
        self::assertSame([], $this->daftar($this->x1));
    }

    public function testAlpaDariPerJamMengikutiAturanHarianEfektif(): void
    {
        $this->kosongkan();
        [$a, $b] = $this->siswa;
        foreach (['2026-09-08', '2026-09-09', '2026-09-10'] as $t) {
            // A alpa di semua jam terisi = alpa sehari; B hanya di satu jam = bukan alpa harian.
            $this->sesi($t, 1, [$a => 'A', $b => 'A']);
            $this->sesi($t, 2, [$a => 'A']);
        }
        self::assertSame([$a], array_keys($this->daftar($this->x1)));
    }

    public function testHanyaTigaPuluhHariTerakhirDanTidakMelewatiAwalSemester(): void
    {
        self::assertSame(['2026-08-17', '2026-09-15'], PeringatanService::periode($this->semester, self::HARI_INI));
        self::assertSame(['2026-07-13', '2026-07-20'], PeringatanService::periode($this->semester, '2026-07-20'), 'dibatasi awal semester');
        self::assertSame(['2026-12-01', '2026-12-19'], PeringatanService::periode($this->semester, '2026-12-30'), 'dibatasi akhir semester');
        self::assertNull(PeringatanService::periode($this->semester, '2026-07-12'), 'semester belum mulai');
        self::assertNull(PeringatanService::periode($this->semester, '2027-02-01'), 'semester sudah lama selesai');

        $this->kosongkan();
        [$a, $b] = $this->siswa;
        // Periode dimulai 17 Agustus: alpa 14 Agustus tidak ikut, 18 Agustus ikut.
        $this->sesi('2026-08-14', 0, [$a => 'A']);
        $this->sesi('2026-08-18', 0, [$a => 'A', $b => 'A']);
        $this->sesi('2026-08-19', 0, [$a => 'A', $b => 'A']);
        $this->sesi('2026-09-15', 0, [$b => 'A']);
        self::assertSame([$b], array_keys($this->daftar($this->x1)));
    }

    public function testBatasDariPengaturanDanNolMematikan(): void
    {
        $this->kosongkan();
        [$a, $b] = $this->siswa;
        $this->sesi('2026-09-08', 0, [$a => 'A']);
        $this->sesi('2026-09-09', 0, [$a => 'A']);
        foreach ([1, 2, 3, 4, 5] as $jam) {
            $this->sesi('2026-09-10', $jam, [$b => 'C']);
        }
        self::assertSame([$b], array_keys($this->daftar($this->x1)), 'batas bawaan 3 hari / 4 jam');

        Pengaturan::set('batas_alpa_hari', '2');
        self::assertEqualsCanonicalizing([$a, $b], array_keys($this->daftar($this->x1)));

        Pengaturan::set('batas_cabut_jam', '0');
        self::assertSame([$a], array_keys($this->daftar($this->x1)), 'cabut dimatikan');

        Pengaturan::set('batas_alpa_hari', '0');
        self::assertNull(PeringatanService::daftar($this->semester, null, self::HARI_INI), 'keduanya dimatikan');
    }

    public function testBelumAdaPengaturanMemakaiBawaan(): void
    {
        Database::execute("DELETE FROM pengaturan WHERE `key` IN ('batas_alpa_hari', 'batas_cabut_jam')");
        (new \ReflectionProperty(Pengaturan::class, 'cache'))->setValue(null, null);
        self::assertSame(['alpa' => 3, 'cabut' => 4], PeringatanService::batas());
    }

    public function testHanyaSiswaAktifDanKelasYangDiminta(): void
    {
        $this->kosongkan();
        [$a, $b] = $this->siswa;
        $xi1 = $this->kelas('XI-1', 2);
        $c = (int) RekapService::anggota((int) $xi1['id'])[0]['id'];
        foreach (['2026-09-08', '2026-09-09', '2026-09-10'] as $t) {
            $this->sesi($t, 0, [$a => 'A', $b => 'A']);
            $this->sesi($t, 0, [$c => 'A'], $xi1);
        }
        Database::execute("UPDATE siswa SET status = 'pindah' WHERE id = :id", ['id' => $b]);

        self::assertSame([$a], array_keys($this->daftar($this->x1)));
        self::assertSame([$c], array_keys($this->daftar($xi1)));
        $semua = $this->daftar();
        self::assertEqualsCanonicalizing([$a, $c], array_keys($semua));
        self::assertSame('XI-1', $semua[$c]['kelas']);
    }

    public function testUrutanDariYangPalingJauhMelewatiBatas(): void
    {
        $this->kosongkan();
        [$a, $b, $c] = $this->siswa;
        foreach (['2026-09-07', '2026-09-08', '2026-09-09', '2026-09-10'] as $i => $t) {
            $this->sesi($t, 0, $i < 3 ? [$a => 'A', $c => 'A'] : [$c => 'A']);
        }
        foreach (['2026-09-11', '2026-09-14'] as $t) {
            foreach ([1, 2, 3, 4] as $jam) {
                $this->sesi($t, $jam, [$b => 'C']);
            }
        }
        // B cabut 8 jam (2x batas), C alpa 4 hari (1,33x), A alpa 3 hari (1x).
        self::assertSame([$b, $c, $a], array_keys($this->daftar($this->x1)));
    }

    /** Angka peringatan harus selalu sama dengan Rekap Ringkas untuk periode yang sama. */
    public function testAngkaSamaDenganRekapRingkas(): void
    {
        Pengaturan::set('batas_alpa_hari', '1');
        Pengaturan::set('batas_cabut_jam', '1');
        [$dari, $sampai] = PeringatanService::periode($this->semester, self::HARI_INI);
        $diperiksa = 0;
        foreach (['X-1', 'XI-1', 'XI-2'] as $nama) {
            $kelas = $this->kelas($nama, 2);
            $harapan = [];
            foreach (RekapService::ringkas($kelas, $this->semester, $dari, $sampai)['baris'] as $r) {
                if ($r['status'] === 'aktif' && ($r['A'] > 0 || $r['jC'] > 0)) {
                    $harapan[(int) $r['id']] = [$r['A'], $r['jC']];
                }
            }
            $hasil = array_map(static fn ($r) => [$r['alpa'], $r['cabut']], $this->daftar($kelas));
            ksort($harapan);
            ksort($hasil);
            self::assertSame($harapan, $hasil, $nama);
            $diperiksa += count($harapan);
        }
        self::assertGreaterThan(3, $diperiksa, 'data contoh harus punya siswa alpa/cabut');
    }
}
