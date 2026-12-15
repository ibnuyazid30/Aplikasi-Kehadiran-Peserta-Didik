<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Database;

/**
 * Tabel audit_log: mencatat perubahan data penting beserta versi lama/baru.
 */
final class AuditLog
{
    /** Kolom yang tidak boleh ikut tercatat. */
    private const RAHASIA = ['password_hash', 'password', '_token'];

    public static function catat(
        string $aksi,
        string $tabel,
        int|string|null $recordId = null,
        ?array $dataLama = null,
        ?array $dataBaru = null,
        ?int $userId = null,
    ): void {
        Database::execute(
            'INSERT INTO audit_log (user_id, aksi, tabel, record_id, data_lama, data_baru, ip, user_agent)
             VALUES (:u, :a, :t, :r, :lama, :baru, :ip, :ua)',
            [
                'u'    => $userId ?? Auth::id(),
                'a'    => $aksi,
                't'    => $tabel,
                'r'    => $recordId === null ? null : (string) $recordId,
                'lama' => self::json($dataLama),
                'baru' => self::json($dataBaru),
                'ip'   => $_SERVER['REMOTE_ADDR'] ?? null,
                'ua'   => isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            ]
        );
    }

    private static function json(?array $data): ?string
    {
        if ($data === null) {
            return null;
        }
        foreach (self::RAHASIA as $key) {
            unset($data[$key]);
        }
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
