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

        $bagian[] = [
            'judul' => 'Akun',
            'items' => [
                ['label' => 'Ganti Password', 'url' => '/ganti-password', 'aktif' => '/ganti-password'],
            ],
        ];

        return array_values(array_filter($bagian, static fn (array $b) => $b['items'] !== []));
    }

    public static function aktif(string $prefix, string $path): bool
    {
        if ($prefix === '/') {
            return $path === '/';
        }
        return $path === $prefix || str_starts_with($path, rtrim($prefix, '/') . '/');
    }
}
