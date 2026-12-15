<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Statistik kehadiran (menu Statistik dilengkapi di Tahap 7).
 *
 * Cache statistik disimpan di storage/cache dengan nama statistik_{semester_id}_*.json.
 * Setiap input/ubah kehadiran memanggil hapusCache() untuk semester terkait.
 */
final class StatistikService
{
    public static function folderCache(): string
    {
        $dir = storage_path('cache');
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        return $dir;
    }

    /**
     * Menghapus semua cache statistik satu semester.
     */
    public static function hapusCache(int $semesterId): void
    {
        foreach (glob(self::folderCache() . '/statistik_' . $semesterId . '_*') ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }
}
