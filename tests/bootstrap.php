<?php

/**
 * Bootstrap tes otomatis.
 *
 * Database uji diambil dari variabel lingkungan TEST_DB_* (bila tidak ada: DB_HOST, DB_PORT,
 * DB_USERNAME, DB_PASSWORD dari .env, dan nama database "kehadiran_test").
 * Nama database WAJIB berakhiran "_test": database ini dihapus isinya lalu dibuat ulang dari
 * database/schema.sql + database/seed.sql setiap kali tes dijalankan.
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

use App\Core\App;
use Tests\Support\SqlLoader;

// Nilai .env tanpa menimpa variabel lingkungan yang sudah ada.
if (is_file(BASE_PATH . '/.env')) {
    Dotenv\Dotenv::createImmutable(BASE_PATH)->safeLoad();
}
$baca = static fn (string $kunci, string $bawaan = ''): string
    => (string) ($_SERVER[$kunci] ?? $_ENV[$kunci] ?? (getenv($kunci) !== false ? getenv($kunci) : $bawaan));

$db = [
    'DB_HOST'     => $baca('TEST_DB_HOST', $baca('DB_HOST', '127.0.0.1')),
    'DB_PORT'     => $baca('TEST_DB_PORT', $baca('DB_PORT', '3306')),
    'DB_DATABASE' => $baca('TEST_DB_DATABASE', 'kehadiran_test'),
    'DB_USERNAME' => $baca('TEST_DB_USERNAME', $baca('DB_USERNAME', 'root')),
    'DB_PASSWORD' => $baca('TEST_DB_PASSWORD', $baca('DB_PASSWORD')),
];
if (!preg_match('/^[A-Za-z0-9_]{1,59}_test$/', $db['DB_DATABASE'])) {
    fwrite(STDERR, "Tes DIBATALKAN: nama database uji \"{$db['DB_DATABASE']}\" harus berakhiran _test "
        . "(database ini dihapus isinya setiap kali tes dijalankan).\n");
    exit(1);
}

// Lingkungan aplikasi selama tes (juga diteruskan ke server HTTP uji).
$lingkungan = $db + [
    'APP_ENV'               => 'testing',
    'APP_DEBUG'             => 'false',
    'APP_URL'               => '',
    'SESSION_SECURE_COOKIE' => 'false',
    'LOGIN_MAX_ATTEMPTS'    => '5',
    'LOGIN_LOCK_MINUTES'    => '15',
    'BACKUP_DIR'            => sys_get_temp_dir() . '/kehadiran-tes-backup-' . getmypid(),
    'HARI_LIBUR_ICS_URL'    => '',
];
foreach ($lingkungan as $kunci => $nilai) {
    $_ENV[$kunci] = $nilai;
    $_SERVER[$kunci] = $nilai;
    putenv($kunci . '=' . $nilai);
}
$GLOBALS['TES_LINGKUNGAN'] = $lingkungan;

App::boot();

// Database uji dibuat ulang (schema.sql menghapus tabel & trigger lama terlebih dahulu).
try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $db['DB_HOST'], (int) $db['DB_PORT']),
        $db['DB_USERNAME'],
        $db['DB_PASSWORD'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . $db['DB_DATABASE'] . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('USE `' . $db['DB_DATABASE'] . '`');
    SqlLoader::jalankan($pdo, BASE_PATH . '/database/schema.sql');
    SqlLoader::jalankan($pdo, BASE_PATH . '/database/seed.sql');
    $pdo = null;
} catch (PDOException $e) {
    fwrite(STDERR, 'Tes DIBATALKAN: database uji tidak dapat disiapkan: ' . $e->getMessage() . "\n"
        . "Atur TEST_DB_HOST/TEST_DB_PORT/TEST_DB_USERNAME/TEST_DB_PASSWORD/TEST_DB_DATABASE (lihat docs/TEKNIS.md).\n");
    exit(1);
}

register_shutdown_function(static function () use ($lingkungan): void {
    \Tests\Support\HttpTestCase::hentikanServer();
    $dir = $lingkungan['BACKUP_DIR'];
    if (is_dir($dir)) {
        foreach (glob($dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
});
