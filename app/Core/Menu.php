<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Menu navigasi berdasarkan peran pengguna. Guru dengan dua peran
 * (Wali Kelas + Guru Mapel) mendapat menu gabungan.
 *
 * Setiap item: ['label' => ..., 'url' => path, 'aktif' => prefix path untuk penanda aktif].
 */
final class Menu
{
    /**
     * @return list<array{judul:string, items:list<array{label:string, url:string, aktif:string}>}>
     */
    public static function untukPengguna(): array
    {
        $bagian = [];
        $bagian[] = [
            'judul' => '',
            'items' => [
                ['label' => 'Beranda', 'url' => '/', 'aktif' => '/'],
            ],
        ];

        if (Auth::isAdmin()) {
            $bagian[] = [
                'judul' => 'Data Induk',
                'items' => [
                    ['label' => 'Guru', 'url' => '/admin/guru', 'aktif' => '/admin/guru'],
                    ['label' => 'Mata Pelajaran', 'url' => '/admin/mapel', 'aktif' => '/admin/mapel'],
                    ['label' => 'Siswa', 'url' => '/admin/siswa', 'aktif' => '/admin/siswa'],
                    ['label' => 'Import CSV', 'url' => '/admin/import', 'aktif' => '/admin/import'],
                ],
            ];
            $bagian[] = [
                'judul' => 'Semester',
                'items' => [
                    ['label' => 'Semester & Kenaikan', 'url' => '/admin/semester', 'aktif' => '/admin/semester'],
                    ['label' => 'Kelas', 'url' => '/admin/kelas', 'aktif' => '/admin/kelas'],
                    ['label' => 'Jam Pelajaran', 'url' => '/admin/jam', 'aktif' => '/admin/jam'],
                    ['label' => 'Jadwal Pelajaran', 'url' => '/admin/jadwal', 'aktif' => '/admin/jadwal'],
                    ['label' => 'Hari Libur', 'url' => '/admin/hari-libur', 'aktif' => '/admin/hari-libur'],
                ],
            ];
            $bagian[] = [
                'judul' => 'Kehadiran',
                'items' => [
                    ['label' => 'Koreksi Kehadiran', 'url' => '/admin/koreksi', 'aktif' => '/admin/koreksi'],
                    ['label' => 'Rekap Kehadiran', 'url' => '/rekap', 'aktif' => '/rekap'],
                    ['label' => 'Rekap per Mapel', 'url' => '/rekap/mapel', 'aktif' => '/rekap/mapel'],
                    ['label' => 'Statistik', 'url' => '/admin/statistik', 'aktif' => '/admin/statistik'],
                    ['label' => 'Cetak PDF', 'url' => '/admin/cetak', 'aktif' => '/admin/cetak'],
                ],
            ];
            $bagian[] = [
                'judul' => 'Sistem',
                'items' => [
                    ['label' => 'Pengaturan Sekolah', 'url' => '/admin/pengaturan', 'aktif' => '/admin/pengaturan'],
                    ['label' => 'Manajemen Akun', 'url' => '/admin/akun', 'aktif' => '/admin/akun'],
                    ['label' => 'Backup', 'url' => '/admin/backup', 'aktif' => '/admin/backup'],
                ],
            ];
        }

        $kelasWali = Auth::hasRole('wali_kelas') ? Auth::kelasWali() : null;
        if ($kelasWali !== null) {
            $k = '/kelas/' . (int) $kelasWali['id'];
            $bagian[] = [
                'judul' => 'Wali Kelas ' . $kelasWali['nama'],
                'items' => [
                    ['label' => 'Data Kehadiran', 'url' => $k . '/kehadiran', 'aktif' => $k . '/kehadiran'],
                    ['label' => 'Siswa', 'url' => $k . '/siswa', 'aktif' => $k . '/siswa'],
                    ['label' => 'Sekretaris Kelas', 'url' => $k . '/sekretaris', 'aktif' => $k . '/sekretaris'],
                ],
            ];
        }

        if (Auth::hasRole('guru_mapel')) {
            $bagian[] = [
                'judul' => 'Guru Mapel',
                'items' => [
                    ['label' => 'Jadwal Hari Ini', 'url' => '/mengajar', 'aktif' => '/mengajar/jadwal'],
                    ['label' => 'Riwayat Input', 'url' => '/mengajar/riwayat', 'aktif' => '/mengajar/riwayat'],
                ],
            ];
        }

        // Jadwal Pelajaran: semua akun guru (Wali Kelas mengisi kelasnya, Guru Mapel slot kosong / miliknya).
        if (!Auth::isAdmin() && Auth::guruId() !== null) {
            $bagian[] = [
                'judul' => 'Jadwal',
                'items' => [
                    ['label' => 'Jadwal Pelajaran', 'url' => '/jadwal-pelajaran', 'aktif' => '/jadwal-pelajaran'],
                ],
            ];
        }

        // Rekap juga untuk guru yang pernah menjadi wali / mengajar di semester arsip.
        if (!Auth::isAdmin() && Auth::guruId() !== null) {
            $rekap = [];
            if (Database::value('SELECT 1 FROM kelas WHERE wali_kelas_id = :g LIMIT 1', ['g' => Auth::guruId()]) !== null) {
                $rekap[] = ['label' => 'Rekap Kehadiran Kelas', 'url' => '/rekap', 'aktif' => '/rekap'];
            }
            if (Database::value('SELECT 1 FROM jadwal WHERE guru_id = :g LIMIT 1', ['g' => Auth::guruId()]) !== null) {
                $rekap[] = ['label' => 'Rekap per Mapel', 'url' => '/rekap/mapel', 'aktif' => '/rekap/mapel'];
            }
            if ($rekap !== []) {
                $bagian[] = ['judul' => 'Rekap', 'items' => $rekap];
            }
        }

        if (Auth::hasRole('sekretaris')) {
            $bagian[] = [
                'judul' => 'Sekretaris Kelas',
                'items' => [
                    ['label' => 'Kehadiran Hari Ini', 'url' => '/sekretaris', 'aktif' => '/sekretaris'],
                ],
            ];
        }

        $bagian[] = [
            'judul' => 'Akun',
            'items' => [
                ['label' => 'Ganti Password', 'url' => '/ganti-password', 'aktif' => '/ganti-password'],
            ],
        ];

        return array_values(array_filter($bagian, static fn (array $b) => $b['items'] !== []));
    }

    /**
     * Prefix menu yang paling cocok dengan path (yang terpanjang), agar hanya satu menu
     * yang ditandai aktif. Contoh: di /rekap/mapel yang aktif "Rekap per Mapel",
     * bukan juga "Rekap Kehadiran" (/rekap).
     *
     * @param list<array{judul:string, items:list<array{label:string, url:string, aktif:string}>}> $menu
     */
    public static function prefixAktif(array $menu, string $path): ?string
    {
        $terbaik = null;
        foreach ($menu as $bagian) {
            foreach ($bagian['items'] as $item) {
                if (self::aktif($item['aktif'], $path)
                    && ($terbaik === null || strlen($item['aktif']) > strlen($terbaik))) {
                    $terbaik = $item['aktif'];
                }
            }
        }
        return $terbaik;
    }

    public static function aktif(string $prefix, string $path): bool
    {
        if ($prefix === '/') {
            return $path === '/';
        }
        return $path === $prefix || str_starts_with($path, rtrim($prefix, '/') . '/');
    }
}
