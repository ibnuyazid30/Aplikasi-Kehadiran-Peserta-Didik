<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Exception untuk menghentikan request dengan kode status HTTP tertentu (403, 404, 419, ...).
 */
final class HttpException extends RuntimeException
{
    public function __construct(public readonly int $status, string $message = '')
    {
        parent::__construct($message !== '' ? $message : self::defaultMessage($status), $status);
    }

    public static function defaultMessage(int $status): string
    {
        return match ($status) {
            400 => 'Permintaan tidak valid.',
            403 => 'Anda tidak memiliki akses ke halaman atau data ini.',
            404 => 'Halaman tidak ditemukan.',
            405 => 'Metode permintaan tidak diizinkan.',
            413 => 'Ukuran data yang dikirim terlalu besar.',
            419 => 'Sesi formulir sudah kedaluwarsa. Muat ulang halaman lalu coba lagi.',
            422 => 'Data yang dikirim tidak valid.',
            default => 'Terjadi kesalahan pada server.',
        };
    }

    public static function title(int $status): string
    {
        return match ($status) {
            400 => 'Permintaan Tidak Valid',
            403 => 'Akses Ditolak',
            404 => 'Tidak Ditemukan',
            405 => 'Metode Tidak Diizinkan',
            413 => 'Data Terlalu Besar',
            419 => 'Sesi Kedaluwarsa',
            422 => 'Data Tidak Valid',
            default => 'Kesalahan Server',
        };
    }
}
