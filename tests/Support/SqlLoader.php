<?php

declare(strict_types=1);

namespace Tests\Support;

use PDO;

/**
 * Menjalankan file .sql lewat PDO, termasuk blok DELIMITER (trigger) seperti klien mysql.
 * Pernyataan dipisah pada pembatas di AKHIR baris, sesuai gaya penulisan schema.sql & seed.sql.
 */
final class SqlLoader
{
    public static function jalankan(PDO $pdo, string $file): void
    {
        $pembatas = ';';
        $buffer = '';
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $baris) {
            if (preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', $baris, $m)) {
                $pembatas = $m[1];
                continue;
            }
            if ($buffer === '' && (trim($baris) === '' || str_starts_with(ltrim($baris), '--'))) {
                continue;
            }
            $buffer .= $baris . "\n";
            $akhir = rtrim($baris);
            if (str_ends_with($akhir, $pembatas)) {
                $sql = trim(substr(rtrim($buffer), 0, -strlen($pembatas)));
                if ($sql !== '') {
                    $pdo->exec($sql);
                }
                $buffer = '';
            }
        }
        if (trim($buffer) !== '') {
            $pdo->exec(trim($buffer));
        }
    }
}
