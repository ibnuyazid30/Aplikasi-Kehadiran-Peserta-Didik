<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

/**
 * Membaca folder backup yang diisi deploy/backup.sh (harian) dan deploy/update.sh (sebelum pembaruan).
 * Aplikasi web hanya membaca: membuat dan menghapus backup dilakukan skrip server (root).
 */
final class BackupService
{
    /** Nama file yang diakui; selain pola ini tidak ditampilkan maupun bisa diunduh. */
    private const POLA = '/^([A-Za-z0-9_]{1,64})-(?:(harian|berkas)-)?(\d{8})-(\d{6})\.(sql\.gz|tar\.gz)$/';

    /** Batas umur backup harian terakhir sebelum Beranda Admin memberi peringatan. */
    public const BATAS_JAM = 48;

    public const JENIS = [
        'harian' => 'Database (harian)',
        'update' => 'Database (sebelum pembaruan)',
        'berkas' => 'Berkas (.env & logo)',
    ];

    public static function folder(): string
    {
        return (string) config('app.backup_dir', '/var/backups/kehadiran');
    }

    public static function folderTerbaca(): bool
    {
        $dir = self::folder();
        return is_dir($dir) && is_readable($dir);
    }

    /**
     * Daftar backup, terbaru di atas.
     *
     * @return list<array{nama:string, jenis:string, waktu:DateTimeImmutable, ukuran:int}>
     */
    public static function daftar(): array
    {
        if (!self::folderTerbaca()) {
            return [];
        }
        $hasil = [];
        foreach (scandir(self::folder()) ?: [] as $nama) {
            $info = self::info($nama);
            if ($info !== null) {
                $hasil[] = $info;
            }
        }
        usort($hasil, static fn (array $a, array $b): int => [$b['waktu'], $a['jenis']] <=> [$a['waktu'], $b['jenis']]);
        return $hasil;
    }

    /**
     * Data satu file backup, atau null bila nama tidak sah / file tidak ada / tidak terbaca.
     *
     * @return array{nama:string, jenis:string, waktu:DateTimeImmutable, ukuran:int}|null
     */
    public static function info(string $nama): ?array
    {
        if (!preg_match(self::POLA, $nama, $m)) {
            return null;
        }
        $jenis = $m[2] !== '' ? $m[2] : 'update';
        if (($jenis === 'berkas') !== ($m[5] === 'tar.gz')) {
            return null;
        }
        $waktu = DateTimeImmutable::createFromFormat('!Ymd-His', $m[3] . '-' . $m[4]);
        $path = self::path($nama);
        if ($waktu === false || !is_file($path) || is_link($path) || !is_readable($path)) {
            return null;
        }
        return [
            'nama'   => $nama,
            'jenis'  => $jenis,
            'waktu'  => $waktu,
            'ukuran' => (int) filesize($path),
        ];
    }

    public static function path(string $nama): string
    {
        return self::folder() . '/' . basename($nama);
    }

    /**
     * Hasil backup harian terakhir menurut status.json yang ditulis backup.sh.
     *
     * @return array{waktu:string, berhasil:bool, pesan:string}|null
     */
    public static function status(): ?array
    {
        $file = self::folder() . '/status.json';
        if (!is_file($file) || !is_readable($file)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($file, false, null, 0, 4096), true);
        if (!is_array($data) || !isset($data['waktu'], $data['berhasil'])) {
            return null;
        }
        return [
            'waktu'    => (string) $data['waktu'],
            'berhasil' => $data['berhasil'] === true,
            'pesan'    => (string) ($data['pesan'] ?? ''),
        ];
    }

    /**
     * Backup database harian paling baru, atau null.
     *
     * @return array{nama:string, jenis:string, waktu:DateTimeImmutable, ukuran:int}|null
     */
    public static function harianTerakhir(): ?array
    {
        foreach (self::daftar() as $b) {
            if ($b['jenis'] === 'harian') {
                return $b;
            }
        }
        return null;
    }

    /**
     * Pesan peringatan untuk Beranda Admin, atau null bila backup harian sehat.
     */
    public static function peringatan(): ?string
    {
        if (!self::folderTerbaca()) {
            return 'Folder backup ' . self::folder() . ' tidak ditemukan atau tidak dapat dibaca aplikasi. '
                . 'Backup otomatis kemungkinan belum terpasang.';
        }
        $status = self::status();
        if ($status !== null && !$status['berhasil']) {
            return 'Backup otomatis terakhir (' . $status['waktu'] . ') GAGAL: ' . $status['pesan'];
        }
        $terakhir = self::harianTerakhir();
        if ($terakhir === null) {
            return 'Belum ada backup harian. Backup otomatis berjalan setiap hari pukul 01.30.';
        }
        $umurJam = (now()->getTimestamp() - $terakhir['waktu']->getTimestamp()) / 3600;
        if ($umurJam > self::BATAS_JAM) {
            return 'Backup harian terakhir sudah ' . (int) floor($umurJam / 24) . ' hari yang lalu ('
                . tanggal_indo($terakhir['waktu']->format('Y-m-d')) . '). Periksa jadwal backup di server.';
        }
        return null;
    }

    public static function ukuranTerbaca(int $byte): string
    {
        $satuan = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $n = (float) $byte;
        while ($n >= 1024 && $i < count($satuan) - 1) {
            $n /= 1024;
            $i++;
        }
        return ($i === 0 ? (string) $byte : number_format($n, 1, ',', '.')) . ' ' . $satuan[$i];
    }
}
