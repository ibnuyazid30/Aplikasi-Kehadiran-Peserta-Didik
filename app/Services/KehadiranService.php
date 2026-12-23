<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Models\AuditLog;
use App\Models\HariLibur;
use App\Models\Jadwal;
use App\Models\JamPelajaran;
use App\Models\Pengaturan;
use App\Models\Semester;
use App\Models\SesiKehadiran;
use DateTimeImmutable;
use PDOException;
use RuntimeException;

/**
 * Aturan input kehadiran (bagian 8-11 spesifikasi).
 *
 * Prioritas (disetujui): Admin = Wali Kelas > Guru Mapel > Sekretaris.
 *  - Data dari peran lebih tinggi tidak bisa ditimpa peran lebih rendah.
 *  - Bila ditimpa peran lebih tinggi (atau diubah), versi lama disimpan di audit log.
 *  - Setiap pengisian membuat 1 sesi walaupun semua hadir.
 */
final class KehadiranService
{
    public const PERINGKAT = ['sekretaris' => 1, 'guru_mapel' => 2, 'wali_kelas' => 3, 'admin' => 3];

    public const STATUS_HARIAN = ['S', 'I', 'A', 'D'];
    public const STATUS_PER_JAM = ['S', 'I', 'A', 'D', 'C'];

    public const LABEL_STATUS = [
        'H' => 'Hadir',
        'S' => 'Sakit',
        'I' => 'Izin',
        'A' => 'Alpa',
        'D' => 'Dispensasi',
        'C' => 'Cabut',
    ];

    // -----------------------------------------------------------------
    // Tanggal & jadwal
    // -----------------------------------------------------------------

    /**
     * Alasan tanggal tidak bisa diisi untuk kelas ini (null = boleh).
     * Berlaku untuk semua peran: hanya semester aktif, dalam rentang semester,
     * bukan masa depan, bukan hari libur, dan hari sekolah.
     */
    public static function alasanTanggalDitolak(array $kelas, string $tanggal): ?string
    {
        $semester = Semester::find((int) $kelas['semester_id']);
        if ($semester === null) {
            return 'Semester tidak ditemukan.';
        }
        if ($semester['status'] === 'arsip') {
            return 'Data semester arsip tidak dapat diubah.';
        }
        if ($semester['status'] !== 'aktif') {
            return 'Kehadiran hanya bisa diisi pada semester aktif.';
        }
        if (!self::tanggalValid($tanggal)) {
            return 'Tanggal tidak valid.';
        }
        if ($tanggal > today()) {
            return 'Tidak bisa mengisi kehadiran untuk tanggal di masa depan.';
        }
        if ($tanggal < $semester['tgl_mulai'] || $tanggal > $semester['tgl_selesai']) {
            return 'Tanggal di luar rentang semester aktif (' . tanggal_indo($semester['tgl_mulai']) . ' - ' . tanggal_indo($semester['tgl_selesai']) . ').';
        }
        $libur = HariLibur::find($tanggal);
        if ($libur !== null) {
            return 'Hari libur: ' . $libur['keterangan'] . '.';
        }
        if (!in_array(self::hari($tanggal), JamPelajaran::hariSekolah((int) $semester['id']), true)) {
            return 'Hari ' . nama_hari(self::hari($tanggal)) . ' bukan hari sekolah.';
        }
        return null;
    }

    public static function tanggalValid(string $tanggal): bool
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal);
        return $d !== false && $d->format('Y-m-d') === $tanggal;
    }

    /**
     * 1 = Senin ... 7 = Minggu.
     */
    public static function hari(string $tanggal): int
    {
        return (int) (new DateTimeImmutable($tanggal))->format('N');
    }

    /**
     * Slot jadwal kelas yang berlaku pada tanggal (hari & rentang berlaku), dengan mapel, guru, jam: [jam_ke => row].
     */
    public static function jadwalKelasHari(array $kelas, string $tanggal): array
    {
        $hasil = [];
        foreach (Database::fetchAll(
            'SELECT j.*, m.nama AS mapel, m.kode AS mapel_kode, g.nama AS guru, jp.jam_mulai, jp.jam_selesai
               FROM jadwal j
               JOIN mapel m ON m.id = j.mapel_id
               JOIN guru g ON g.id = j.guru_id
               JOIN jam_pelajaran jp ON jp.semester_id = j.semester_id AND jp.hari = j.hari AND jp.jam_ke = j.jam_ke
              WHERE j.kelas_id = :k AND j.hari = :h AND ' . Jadwal::sqlBerlaku('j', 't1', 't2') . '
              ORDER BY j.jam_ke',
            ['k' => (int) $kelas['id'], 'h' => self::hari($tanggal), 't1' => $tanggal, 't2' => $tanggal]
        ) as $row) {
            $hasil[(int) $row['jam_ke']] = $row;
        }
        return $hasil;
    }

    /**
     * Slot jadwal seorang guru yang berlaku pada tanggal (semua kelas), urut jam.
     */
    public static function jadwalGuruHari(int $guruId, int $semesterId, string $tanggal): array
    {
        return Database::fetchAll(
            'SELECT j.*, k.nama AS kelas_nama, k.semester_id AS kelas_semester_id, m.nama AS mapel, m.kode AS mapel_kode,
                    jp.jam_mulai, jp.jam_selesai
               FROM jadwal j
               JOIN kelas k ON k.id = j.kelas_id
               JOIN mapel m ON m.id = j.mapel_id
               JOIN jam_pelajaran jp ON jp.semester_id = j.semester_id AND jp.hari = j.hari AND jp.jam_ke = j.jam_ke
              WHERE j.guru_id = :g AND j.semester_id = :s AND j.hari = :h AND ' . Jadwal::sqlBerlaku('j', 't1', 't2') . '
              ORDER BY j.jam_ke, k.nama',
            ['g' => $guruId, 's' => $semesterId, 'h' => self::hari($tanggal), 't1' => $tanggal, 't2' => $tanggal]
        );
    }

    /**
     * Siswa aktif anggota kelas (urut nomor absen).
     */
    public static function siswaKelas(int $kelasId): array
    {
        return Database::fetchAll(
            "SELECT s.id, s.nama, s.jenis_kelamin, s.nis, s.nisn, a.no_absen
               FROM anggota_kelas a JOIN siswa s ON s.id = a.siswa_id
              WHERE a.kelas_id = :k AND s.status = 'aktif'
              ORDER BY a.no_absen, s.nama",
            ['k' => $kelasId]
        );
    }

    /**
     * Ringkasan satu kelas pada satu tanggal untuk halaman Sekretaris. Hanya nomor absen, nama, dan status:
     * NIS/NISN dan keterangan siswa lain tidak diikutkan.
     *
     * @return array{harian_terisi:bool, hadir:?int, tidak_hadir:?int,
     *               siswa:list<array{no_absen:int, nama:string, status:string}>,
     *               cabut:list<array{no_absen:int, nama:string, jam:list<int>}>,
     *               jam_selesai:int, jam_terisi:int}
     *         hadir/tidak_hadir = null bila harian belum diisi (berbeda dari semua hadir)
     */
    public static function ringkasanKelas(array $kelas, string $tanggal, string $jamSekarang): array
    {
        $sesi = SesiKehadiran::perKelasTanggal((int) $kelas['id'], $tanggal);
        $anggota = [];
        foreach (self::siswaKelas((int) $kelas['id']) as $s) {
            $anggota[(int) $s['id']] = ['no_absen' => (int) $s['no_absen'], 'nama' => $s['nama']];
        }

        $harian = $sesi['harian-0'] ?? null;
        $siswa = [];
        if ($harian !== null) {
            $catatan = SesiKehadiran::catatan((int) $harian['id']);
            foreach ($anggota as $id => $a) {
                if (isset($catatan[$id])) {
                    $siswa[] = $a + ['status' => $catatan[$id]['status']];
                }
            }
        }

        $jamCabut = [];
        foreach (Database::fetchAll(
            "SELECT k.siswa_id, s.jam_ke
               FROM sesi_kehadiran s JOIN kehadiran k ON k.sesi_id = s.id AND k.status = 'C'
              WHERE s.kelas_id = :k AND s.tanggal = :t AND s.jenis = 'per_jam'
              ORDER BY s.jam_ke",
            ['k' => (int) $kelas['id'], 't' => $tanggal]
        ) as $r) {
            $jamCabut[(int) $r['siswa_id']][] = (int) $r['jam_ke'];
        }
        $cabut = [];
        foreach ($anggota as $id => $a) {
            if (isset($jamCabut[$id])) {
                $cabut[] = $a + ['jam' => $jamCabut[$id]];
            }
        }

        $selesai = array_filter(
            self::jadwalKelasHari($kelas, $tanggal),
            static fn (array $j) => $j['jam_selesai'] <= $jamSekarang
        );
        return [
            'harian_terisi' => $harian !== null,
            'hadir'         => $harian !== null ? count($anggota) - count($siswa) : null,
            'tidak_hadir'   => $harian !== null ? count($siswa) : null,
            'siswa'         => $siswa,
            'cabut'         => $cabut,
            'jam_selesai'   => count($selesai),
            'jam_terisi'    => count(array_filter(array_keys($selesai), static fn (int $jamKe) => isset($sesi['per_jam-' . $jamKe]))),
        ];
    }

    // -----------------------------------------------------------------
    // Hak isi
    // -----------------------------------------------------------------

    /**
     * Apakah peran ini boleh mengisi/mengubah sesi (tanggal sudah lolos alasanTanggalDitolak()).
     *
     * @param ?array $sesi   sesi yang sudah ada (null = belum diisi)
     * @param ?array $jadwal slot jadwal untuk sesi per jam
     * @return ?string alasan read-only (null = boleh)
     */
    public static function alasanReadOnly(string $peran, string $jenis, string $tanggal, ?array $sesi, ?array $jadwal): ?string
    {
        if ($jenis === 'per_jam' && $jadwal === null) {
            return 'Tidak ada jadwal pelajaran pada jam ini.';
        }
        // Slot yang sudah berakhir (jadwal diganti mulai minggu berikutnya): kehadirannya tetap tersimpan
        // dan hanya bisa dikoreksi Wali Kelas atau Admin.
        if (
            $jadwal !== null && in_array($peran, ['sekretaris', 'guru_mapel'], true)
            && $jadwal['berlaku_sampai'] !== null && $jadwal['berlaku_sampai'] < today()
        ) {
            return 'Jadwal jam ini sudah berakhir pada ' . tanggal_indo($jadwal['berlaku_sampai'], true)
                . ' karena jadwal pelajaran berubah; kehadirannya hanya bisa dikoreksi Wali Kelas atau Admin.';
        }
        switch ($peran) {
            case 'sekretaris':
                if ($tanggal !== today()) {
                    return 'Sekretaris hanya bisa mengisi kehadiran hari ini.';
                }
                break;
            case 'guru_mapel':
                if ($jenis !== 'per_jam') {
                    return 'Guru Mapel hanya mengisi kehadiran per jam.';
                }
                if ((int) $jadwal['guru_id'] !== (int) Auth::guruId()) {
                    return 'Jam ini bukan jadwal mengajar Anda.';
                }
                $batas = Pengaturan::int('batas_edit_hari', 3);
                if (self::selisihHari($tanggal) > $batas) {
                    return 'Melewati batas pengisian/edit Guru Mapel (' . $batas . ' hari).';
                }
                break;
            case 'wali_kelas':
            case 'admin':
                break;
            default:
                return 'Peran tidak dikenal.';
        }
        if ($sesi !== null) {
            $lama = $sesi['peran_pengisi'];
            if (self::PERINGKAT[$lama] > self::PERINGKAT[$peran]) {
                return 'Sudah ' . self::labelSesi($sesi) . '; tidak bisa diubah oleh ' . label_peran($peran) . '.';
            }
            if ($peran === 'sekretaris' && $sesi['diverifikasi_oleh'] !== null) {
                return 'Sudah diverifikasi Wali Kelas.';
            }
        }
        return null;
    }

    public static function selisihHari(string $tanggal): int
    {
        return (int) (new DateTimeImmutable($tanggal))->diff(new DateTimeImmutable(today()))->format('%r%a');
    }

    /**
     * Label pengisian sesi: "diisi Sekretaris", "diisi Guru", "dikoreksi Wali Kelas", "dikoreksi Admin".
     */
    public static function labelSesi(?array $sesi): string
    {
        if ($sesi === null) {
            return 'belum diisi';
        }
        return match ($sesi['peran_pengisi']) {
            'sekretaris' => 'diisi Sekretaris',
            'guru_mapel' => 'diisi Guru',
            'wali_kelas' => $sesi['jenis'] === 'harian' ? 'diisi Wali Kelas' : 'dikoreksi Wali Kelas',
            'admin'      => 'dikoreksi Admin',
            default      => 'diisi',
        };
    }

    // -----------------------------------------------------------------
    // Data form
    // -----------------------------------------------------------------

    /**
     * Data awal form: catatan sesi bila sudah ada; untuk sesi per jam yang belum
     * diisi, status dari input harian hari itu dipakai sebagai data awal.
     *
     * @return array{sesi:?array, catatan:array<int, array{status:string, keterangan:?string}>, sumber:string}
     */
    public static function dataForm(array $kelas, string $tanggal, string $jenis, int $jamKe): array
    {
        $sesi = SesiKehadiran::cari((int) $kelas['id'], $tanggal, $jenis, $jenis === 'harian' ? 0 : $jamKe);
        if ($sesi !== null) {
            return ['sesi' => $sesi, 'catatan' => SesiKehadiran::catatan((int) $sesi['id']), 'sumber' => 'sesi'];
        }
        if ($jenis === 'per_jam') {
            $harian = SesiKehadiran::cari((int) $kelas['id'], $tanggal, 'harian', 0);
            if ($harian !== null) {
                return ['sesi' => null, 'catatan' => SesiKehadiran::catatan((int) $harian['id']), 'sumber' => 'harian'];
            }
        }
        return ['sesi' => null, 'catatan' => [], 'sumber' => 'kosong'];
    }

    // -----------------------------------------------------------------
    // Simpan
    // -----------------------------------------------------------------

    /**
     * Menyimpan satu sesi kehadiran (harian atau per jam) dalam transaksi.
     *
     * @param array<int|string, string> $status     siswa_id => H|S|I|A|D|C
     * @param array<int|string, string> $keterangan siswa_id => teks
     * @return array{sesi_id:int, tidak_hadir:int, baru:bool}
     */
    public static function simpan(array $kelas, string $tanggal, string $jenis, int $jamKe, string $peran, array $status, array $keterangan): array
    {
        $alasan = self::alasanTanggalDitolak($kelas, $tanggal);
        if ($alasan !== null) {
            throw new HttpException(403, $alasan);
        }
        $jamKe = $jenis === 'harian' ? 0 : $jamKe;
        $jadwal = $jenis === 'per_jam' ? (self::jadwalKelasHari($kelas, $tanggal)[$jamKe] ?? null) : null;
        $boleh = $jenis === 'harian' ? self::STATUS_HARIAN : self::STATUS_PER_JAM;

        // Validasi isian.
        $anggota = [];
        foreach (self::siswaKelas((int) $kelas['id']) as $s) {
            $anggota[(int) $s['id']] = $s;
        }
        $catatan = [];
        foreach ($status as $siswaId => $st) {
            $siswaId = (int) $siswaId;
            $st = strtoupper(trim((string) $st));
            if (!isset($anggota[$siswaId])) {
                throw new RuntimeException('Data siswa tidak valid (bukan anggota aktif kelas ini).');
            }
            if ($st === 'H' || $st === '') {
                continue;
            }
            if (!in_array($st, $boleh, true)) {
                throw new RuntimeException(sprintf(
                    'Status "%s" untuk %s tidak diizinkan pada input %s.',
                    $st,
                    $anggota[$siswaId]['nama'],
                    $jenis === 'harian' ? 'harian (C/Cabut hanya untuk per jam)' : 'per jam'
                ));
            }
            $ket = trim((string) preg_replace('/\s+/u', ' ', (string) ($keterangan[$siswaId] ?? $keterangan[(string) $siswaId] ?? '')));
            if (mb_strlen($ket) > 255) {
                throw new RuntimeException('Keterangan untuk ' . $anggota[$siswaId]['nama'] . ' maksimal 255 karakter.');
            }
            $catatan[$siswaId] = ['status' => $st, 'keterangan' => $ket === '' ? null : $ket];
        }

        try {
            return Database::transaction(function () use ($kelas, $tanggal, $jenis, $jamKe, $jadwal, $peran, $catatan) {
                $lama = Database::fetch(
                    'SELECT * FROM sesi_kehadiran WHERE kelas_id = :k AND tanggal = :t AND jenis = :j AND jam_ke = :jk FOR UPDATE',
                    ['k' => (int) $kelas['id'], 't' => $tanggal, 'j' => $jenis, 'jk' => $jamKe]
                );
                $alasan = self::alasanReadOnly($peran, $jenis, $tanggal, $lama, $jadwal);
                if ($alasan !== null) {
                    throw new HttpException(403, $alasan);
                }
                $userId = (int) Auth::id();
                if ($lama === null) {
                    $sesiId = Database::insert(
                        'INSERT INTO sesi_kehadiran (semester_id, kelas_id, tanggal, jenis, jam_ke, jadwal_id, diisi_oleh, peran_pengisi)
                         VALUES (:s, :k, :t, :j, :jk, :jd, :u, :p)',
                        [
                            's' => (int) $kelas['semester_id'], 'k' => (int) $kelas['id'], 't' => $tanggal, 'j' => $jenis,
                            'jk' => $jamKe, 'jd' => $jadwal !== null ? (int) $jadwal['id'] : null, 'u' => $userId, 'p' => $peran,
                        ]
                    );
                    $versiLama = null;
                } else {
                    $sesiId = (int) $lama['id'];
                    $versiLama = [
                        'diisi_oleh'        => (int) $lama['diisi_oleh'],
                        'peran_pengisi'     => $lama['peran_pengisi'],
                        'diverifikasi_oleh' => $lama['diverifikasi_oleh'],
                        'updated_at'        => $lama['updated_at'],
                        'catatan'           => SesiKehadiran::catatan($sesiId),
                    ];
                    Database::execute(
                        'UPDATE sesi_kehadiran SET diisi_oleh = :u, peran_pengisi = :p, diverifikasi_oleh = NULL, updated_at = NOW() WHERE id = :id',
                        ['u' => $userId, 'p' => $peran, 'id' => $sesiId]
                    );
                    Database::execute('DELETE FROM kehadiran WHERE sesi_id = :s', ['s' => $sesiId]);
                }
                foreach ($catatan as $siswaId => $c) {
                    Database::execute(
                        'INSERT INTO kehadiran (sesi_id, siswa_id, status, keterangan) VALUES (:s, :si, :st, :k)',
                        ['s' => $sesiId, 'si' => $siswaId, 'st' => $c['status'], 'k' => $c['keterangan']]
                    );
                }
                AuditLog::catat(
                    $lama === null ? 'isi_kehadiran' : 'ubah_kehadiran',
                    'sesi_kehadiran',
                    $sesiId,
                    $versiLama,
                    [
                        'kelas_id' => (int) $kelas['id'], 'tanggal' => $tanggal, 'jenis' => $jenis, 'jam_ke' => $jamKe,
                        'peran_pengisi' => $peran, 'catatan' => $catatan,
                    ]
                );
                StatistikService::hapusCache((int) $kelas['semester_id']);
                return ['sesi_id' => $sesiId, 'tidak_hadir' => count($catatan), 'baru' => $lama === null];
            });
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new RuntimeException('Sesi ini baru saja diisi pengguna lain. Muat ulang halaman lalu periksa kembali.');
            }
            throw $e;
        }
    }

    /**
     * Wali Kelas / Admin memverifikasi input Sekretaris (data tidak berubah).
     */
    public static function verifikasi(array $sesi, array $kelas): void
    {
        if ((int) $sesi['kelas_id'] !== (int) $kelas['id']) {
            throw new HttpException(404, 'Sesi tidak ditemukan.');
        }
        if ((Semester::find((int) $kelas['semester_id'])['status'] ?? '') !== 'aktif') {
            throw new HttpException(403, 'Hanya sesi di semester aktif yang bisa diverifikasi.');
        }
        if ($sesi['peran_pengisi'] !== 'sekretaris') {
            throw new RuntimeException('Hanya input Sekretaris yang perlu diverifikasi.');
        }
        Database::execute(
            'UPDATE sesi_kehadiran SET diverifikasi_oleh = :u WHERE id = :id AND peran_pengisi = \'sekretaris\'',
            ['u' => (int) Auth::id(), 'id' => (int) $sesi['id']]
        );
        AuditLog::catat('verifikasi_kehadiran', 'sesi_kehadiran', (int) $sesi['id'], ['diverifikasi_oleh' => $sesi['diverifikasi_oleh']], ['diverifikasi_oleh' => Auth::id()]);
    }
}
