<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\AnggotaKelas;
use App\Models\AuditLog;
use App\Models\Jadwal;
use App\Models\KenaikanDraft;
use App\Models\Semester;
use DateTimeImmutable;
use RuntimeException;

/**
 * Pengelolaan semester: buat, ubah, hapus draft, salin dari semester sebelumnya, aktifkan.
 */
final class SemesterService
{
    public const OPSI_SALIN = [
        'kelas'      => 'Kelas + wali kelas',
        'anggota'    => 'Anggota kelas',
        'sekretaris' => 'Sekretaris kelas',
        'jam'        => 'Jam pelajaran',
        'jadwal'     => 'Jadwal pelajaran',
    ];

    /**
     * @return array<string, string>
     */
    public static function validasi(array $data, ?int $kecualiId = null): array
    {
        $errors = [];
        if (!preg_match('/^([0-9]{4})\/([0-9]{4})$/', $data['tahun_ajaran'], $m) || (int) $m[2] !== (int) $m[1] + 1) {
            $errors['tahun_ajaran'] = 'Tahun ajaran harus berformat TTTT/TTTT berurutan, mis. 2026/2027.';
        }
        if (!in_array($data['semester'], ['Ganjil', 'Genap'], true)) {
            $errors['semester'] = 'Pilih Ganjil atau Genap.';
        }
        $mulai = self::tanggal($data['tgl_mulai']);
        $selesai = self::tanggal($data['tgl_selesai']);
        if ($mulai === null) {
            $errors['tgl_mulai'] = 'Tanggal mulai tidak valid.';
        }
        if ($selesai === null) {
            $errors['tgl_selesai'] = 'Tanggal selesai tidak valid.';
        }
        if ($mulai !== null && $selesai !== null && $selesai <= $mulai) {
            $errors['tgl_selesai'] = 'Tanggal selesai harus setelah tanggal mulai.';
        }
        if (!isset($errors['tahun_ajaran']) && !isset($errors['semester'])
            && Semester::duplikat($data['tahun_ajaran'], $data['semester'], $kecualiId)) {
            $errors['semester'] = 'Semester ' . $data['tahun_ajaran'] . ' ' . $data['semester'] . ' sudah ada.';
        }
        if ($mulai !== null && $selesai !== null && $selesai > $mulai
            && ($lain = Semester::tumpangTindih($mulai, $selesai, $kecualiId)) !== null) {
            $errors['tgl_mulai'] = 'Rentang tanggal bertumpang tindih dengan semester ' . Semester::label($lain) . '.';
        }
        return $errors;
    }

    private static function tanggal(string $nilai): ?string
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $nilai);
        return ($d !== false && $d->format('Y-m-d') === $nilai) ? $nilai : null;
    }

    public static function buat(array $data): int
    {
        $id = Semester::create($data);
        AuditLog::catat('tambah', 'semester', $id, null, $data);
        return $id;
    }

    /**
     * Draft boleh diubah seluruhnya; semester aktif hanya tanggalnya; arsip tidak boleh.
     */
    public static function ubah(array $semester, array $data): void
    {
        if ($semester['status'] === 'arsip') {
            throw new RuntimeException('Data semester arsip tidak dapat diubah.');
        }
        if ($semester['status'] === 'draft') {
            Database::execute(
                'UPDATE semester SET tahun_ajaran = :ta, semester = :sm, tgl_mulai = :m, tgl_selesai = :s WHERE id = :id',
                ['ta' => $data['tahun_ajaran'], 'sm' => $data['semester'], 'm' => $data['tgl_mulai'], 's' => $data['tgl_selesai'], 'id' => (int) $semester['id']]
            );
        } else {
            Semester::updateTanggal((int) $semester['id'], $data['tgl_mulai'], $data['tgl_selesai']);
        }
        AuditLog::catat('ubah', 'semester', (int) $semester['id'], $semester, $data);
        Semester::lupakanCache();
    }

    /**
     * Hanya semester draft tanpa data kehadiran yang boleh dihapus (beserta kelas, jam, jadwal).
     */
    public static function hapus(array $semester): void
    {
        if ($semester['status'] !== 'draft') {
            throw new RuntimeException('Hanya semester berstatus Draft yang bisa dihapus.');
        }
        if (Semester::punyaKehadiran((int) $semester['id'])) {
            throw new RuntimeException('Semester sudah memiliki data kehadiran.');
        }
        Database::transaction(function () use ($semester) {
            $id = (int) $semester['id'];
            Database::execute('DELETE FROM kenaikan_draft WHERE semester_baru_id = :s', ['s' => $id]);
            Database::execute('DELETE FROM jadwal WHERE semester_id = :s', ['s' => $id]);
            Database::execute('DELETE FROM semester WHERE id = :s', ['s' => $id]);
            AuditLog::catat('hapus', 'semester', $id, $semester, null);
        });
    }

    /**
     * Ganti tahun ajaran (mis. Genap -> Ganjil tahun berikutnya) = siswa naik kelas.
     */
    public static function gantiTahunAjaran(array $baru, ?array $sumber): bool
    {
        return $sumber !== null && $sumber['tahun_ajaran'] !== $baru['tahun_ajaran'];
    }

    /**
     * Centang bawaan wizard langkah 2:
     *  - tahun ajaran sama (Ganjil -> Genap): semua tercentang;
     *  - ganti tahun ajaran: hanya jam pelajaran yang tercentang.
     *
     * @return array<string, bool>
     */
    public static function opsiSalinBawaan(array $baru, ?array $sumber): array
    {
        $semua = !self::gantiTahunAjaran($baru, $sumber);
        return [
            'kelas'      => $semua,
            'anggota'    => $semua,
            'sekretaris' => $semua,
            'jam'        => true,
            'jadwal'     => $semua,
        ];
    }

    /**
     * Langkah 2 wizard: menyalin data dari semester sumber ke semester draft.
     * Bagian yang sudah berisi data di semester baru dilewati.
     *
     * @param array<string, bool> $opsi
     * @return list<string> ringkasan hasil
     */
    public static function salin(array $baru, array $sumber, array $opsi): array
    {
        if ($baru['status'] !== 'draft') {
            throw new RuntimeException('Penyalinan hanya untuk semester berstatus Draft.');
        }
        // Ketergantungan antar bagian.
        $opsi['anggota'] = !empty($opsi['anggota']) && !empty($opsi['kelas']);
        $opsi['sekretaris'] = !empty($opsi['sekretaris']) && $opsi['anggota'];
        $opsi['jadwal'] = !empty($opsi['jadwal']) && !empty($opsi['kelas']) && !empty($opsi['jam']);

        $baruId = (int) $baru['id'];
        $sumberId = (int) $sumber['id'];
        $ringkas = Semester::ringkasan($baruId);
        $hasil = [];

        Database::transaction(function () use ($opsi, $baruId, $sumberId, $ringkas, &$hasil, $baru, $sumber) {
            $petaKelas = [];

            if (!empty($opsi['jam'])) {
                if ((int) $ringkas['jam'] > 0) {
                    $hasil[] = 'Jam pelajaran dilewati karena semester baru sudah memiliki jam pelajaran.';
                } else {
                    $n = Database::execute(
                        'INSERT INTO jam_pelajaran (semester_id, hari, jam_ke, jam_mulai, jam_selesai)
                         SELECT :baru, hari, jam_ke, jam_mulai, jam_selesai FROM jam_pelajaran WHERE semester_id = :sumber',
                        ['baru' => $baruId, 'sumber' => $sumberId]
                    );
                    $hasil[] = "$n jam pelajaran disalin.";
                }
            }

            if (!empty($opsi['kelas'])) {
                if ((int) $ringkas['kelas'] > 0) {
                    $hasil[] = 'Kelas dilewati karena semester baru sudah memiliki kelas (anggota, sekretaris, dan jadwal juga dilewati).';
                    $opsi['anggota'] = $opsi['sekretaris'] = $opsi['jadwal'] = false;
                } else {
                    foreach (Database::fetchAll(
                        "SELECT k.*, g.status AS wali_status FROM kelas k LEFT JOIN guru g ON g.id = k.wali_kelas_id
                          WHERE k.semester_id = :s ORDER BY k.tingkat, k.nama",
                        ['s' => $sumberId]
                    ) as $k) {
                        $wali = ($k['wali_kelas_id'] !== null && $k['wali_status'] === 'aktif') ? (int) $k['wali_kelas_id'] : null;
                        $petaKelas[(int) $k['id']] = Database::insert(
                            'INSERT INTO kelas (semester_id, nama, tingkat, wali_kelas_id) VALUES (:s, :n, :t, :w)',
                            ['s' => $baruId, 'n' => $k['nama'], 't' => (int) $k['tingkat'], 'w' => $wali]
                        );
                    }
                    $hasil[] = count($petaKelas) . ' kelas (beserta wali kelas aktif) disalin.';
                }
            }

            if (!empty($opsi['anggota'])) {
                $n = 0;
                foreach (Database::fetchAll(
                    "SELECT a.kelas_id, a.siswa_id FROM anggota_kelas a JOIN siswa s ON s.id = a.siswa_id
                      WHERE a.semester_id = :s AND s.status = 'aktif'",
                    ['s' => $sumberId]
                ) as $a) {
                    if (!isset($petaKelas[(int) $a['kelas_id']])) {
                        continue;
                    }
                    Database::insert(
                        'INSERT INTO anggota_kelas (semester_id, kelas_id, siswa_id, no_absen) VALUES (:s, :k, :si, 0)',
                        ['s' => $baruId, 'k' => $petaKelas[(int) $a['kelas_id']], 'si' => (int) $a['siswa_id']]
                    );
                    $n++;
                }
                AnggotaKelas::nomoriUlangSemester($baruId);
                $hasil[] = "$n anggota kelas (siswa aktif) disalin.";
            }

            if (!empty($opsi['sekretaris'])) {
                $n = 0;
                foreach (Database::fetchAll(
                    'SELECT sk.* FROM sekretaris_kelas sk JOIN kelas k ON k.id = sk.kelas_id WHERE k.semester_id = :s',
                    ['s' => $sumberId]
                ) as $sk) {
                    $kelasBaru = $petaKelas[(int) $sk['kelas_id']] ?? null;
                    $anggota = $kelasBaru === null ? null : Database::value(
                        'SELECT 1 FROM anggota_kelas WHERE kelas_id = :k AND siswa_id = :s',
                        ['k' => $kelasBaru, 's' => (int) $sk['siswa_id']]
                    );
                    if ($anggota === null) {
                        continue;
                    }
                    Database::insert(
                        'INSERT INTO sekretaris_kelas (kelas_id, siswa_id, user_id) VALUES (:k, :s, :u)',
                        ['k' => $kelasBaru, 's' => (int) $sk['siswa_id'], 'u' => (int) $sk['user_id']]
                    );
                    $n++;
                }
                $hasil[] = "$n sekretaris kelas disalin.";
            }

            if (!empty($opsi['jadwal'])) {
                $n = 0;
                $lewati = 0;
                foreach (Database::fetchAll(
                    "SELECT j.* FROM jadwal j
                       JOIN guru g ON g.id = j.guru_id AND g.status = 'aktif'
                       JOIN guru_mapel gm ON gm.guru_id = j.guru_id AND gm.mapel_id = j.mapel_id
                      WHERE j.semester_id = :s AND " . Jadwal::sqlBerlaku('j', 't1', 't2'),
                    // Hanya jadwal terakhir yang berlaku (di akhir semester sumber); salinan berlaku sepanjang semester baru.
                    ['s' => $sumberId, 't1' => $sumber['tgl_selesai'], 't2' => $sumber['tgl_selesai']]
                ) as $j) {
                    $kelasBaru = $petaKelas[(int) $j['kelas_id']] ?? null;
                    $jamAda = Database::value(
                        'SELECT 1 FROM jam_pelajaran WHERE semester_id = :s AND hari = :h AND jam_ke = :j',
                        ['s' => $baruId, 'h' => (int) $j['hari'], 'j' => (int) $j['jam_ke']]
                    );
                    if ($kelasBaru === null || $jamAda === null) {
                        $lewati++;
                        continue;
                    }
                    Database::insert(
                        'INSERT INTO jadwal (semester_id, kelas_id, hari, jam_ke, mapel_id, guru_id) VALUES (:s, :k, :h, :j, :m, :g)',
                        ['s' => $baruId, 'k' => $kelasBaru, 'h' => (int) $j['hari'], 'j' => (int) $j['jam_ke'], 'm' => (int) $j['mapel_id'], 'g' => (int) $j['guru_id']]
                    );
                    $n++;
                }
                $total = (int) Database::value(
                    'SELECT COUNT(*) FROM jadwal j WHERE j.semester_id = :s AND ' . Jadwal::sqlBerlaku('j', 't1', 't2'),
                    ['s' => $sumberId, 't1' => $sumber['tgl_selesai'], 't2' => $sumber['tgl_selesai']]
                );
                $lewati += $total - $n - $lewati;
                $hasil[] = "$n slot jadwal disalin" . ($lewati > 0 ? " ($lewati dilewati: guru nonaktif / tidak lagi mengampu mapel / jam tidak ada)." : '.');
            }

            if ($hasil === []) {
                $hasil[] = 'Tidak ada data yang dipilih untuk disalin.';
            }
            AuditLog::catat('salin_semester', 'semester', $baruId, ['sumber' => Semester::label($sumber)], ['opsi' => $opsi, 'hasil' => $hasil]);
        });

        return $hasil;
    }

    /**
     * Syarat aktivasi semester draft. Mengembalikan daftar masalah (kosong = boleh diaktifkan).
     *
     * @return list<string>
     */
    public static function syaratAktivasi(array $baru): array
    {
        $masalah = [];
        if ($baru['status'] !== 'draft') {
            $masalah[] = 'Hanya semester berstatus Draft yang bisa diaktifkan.';
            return $masalah;
        }
        $ringkas = Semester::ringkasan((int) $baru['id']);
        if ((int) $ringkas['kelas'] === 0) {
            $masalah[] = 'Semester baru belum memiliki kelas.';
        }
        $sumber = Semester::sebelum($baru);
        if (self::gantiTahunAjaran($baru, $sumber)) {
            KenaikanKelasService::sinkronkan($baru, $sumber);
            $tanpa = KenaikanDraft::jumlahTanpaTujuan((int) $baru['id']);
            if ($tanpa > 0) {
                $masalah[] = "$tanpa siswa belum memiliki tujuan kenaikan kelas.";
            } elseif (!KenaikanKelasService::sudahDiprosesTerbaru((int) $baru['id'])) {
                $masalah[] = 'Kenaikan kelas belum diproses (atau draft diubah setelah diproses). Buka halaman ringkasan lalu proses.';
            }
        }
        return $masalah;
    }

    /**
     * Mengaktifkan semester draft. Semester aktif sebelumnya otomatis menjadi Arsip.
     */
    public static function aktifkan(array $baru): void
    {
        $masalah = self::syaratAktivasi($baru);
        if ($masalah !== []) {
            throw new RuntimeException(implode(' ', $masalah));
        }
        Database::transaction(function () use ($baru) {
            $lama = Semester::aktif();
            Database::execute("UPDATE semester SET status = 'arsip' WHERE status = 'aktif'");
            Database::execute("UPDATE semester SET status = 'aktif' WHERE id = :id", ['id' => (int) $baru['id']]);
            AuditLog::catat(
                'aktifkan_semester',
                'semester',
                (int) $baru['id'],
                $lama !== null ? ['semester_lama' => Semester::label($lama), 'id' => (int) $lama['id']] : null,
                ['semester_aktif' => Semester::label($baru)]
            );
        });
        Semester::lupakanCache();
    }
}
