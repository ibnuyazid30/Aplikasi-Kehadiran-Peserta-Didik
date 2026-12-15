<?php

/**
 * Membuat akun Admin pertama, atau me-reset password akun Admin yang sudah ada.
 *
 * Pemakaian (dari folder aplikasi):
 *   sudo -u www-data php bin/buat-admin.php
 *
 * Skrip menanyakan username dan password (password tidak tampil saat diketik).
 * Admin yang dibuat di sini tidak diwajibkan ganti password saat login pertama,
 * karena password dipilih sendiri oleh pembuatnya.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_PATH', dirname(__DIR__));

if (!is_file(BASE_PATH . '/vendor/autoload.php')) {
    fwrite(STDERR, "Folder vendor/ belum ada. Jalankan dulu: composer install --no-dev\n");
    exit(1);
}

require BASE_PATH . '/vendor/autoload.php';

use App\Core\App;
use App\Core\Database;

const ADMIN_MIN_PASSWORD = 8;
const ADMIN_MAX_BYTE = 72;

$interaktif = stream_isatty(STDIN);

/** Membaca satu baris dari STDIN (opsional tanpa menampilkan ketikan). */
function tanya(string $label, bool $rahasia = false): string
{
    global $interaktif;
    fwrite(STDOUT, $label);
    $sembunyi = $rahasia && $interaktif && DIRECTORY_SEPARATOR === '/';
    if ($sembunyi) {
        shell_exec('stty -echo');
    }
    $baris = fgets(STDIN);
    if ($sembunyi) {
        shell_exec('stty echo');
        fwrite(STDOUT, "\n");
    }
    if ($baris === false) {
        fwrite(STDERR, "\nInput berakhir, dibatalkan.\n");
        exit(1);
    }
    return trim($baris);
}

function gagal(string $pesan): never
{
    fwrite(STDERR, $pesan . "\n");
    exit(1);
}

try {
    App::boot();
    Database::connection();
} catch (Throwable $e) {
    gagal('Tidak dapat terhubung ke database. Periksa pengaturan DB_* di file .env. (' . $e->getMessage() . ')');
}

fwrite(STDOUT, "=== Sistem Kehadiran Siswa: akun Admin ===\n");

$username = tanya('Username admin: ');
if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
    gagal('Username harus 3-50 karakter: huruf, angka, titik, garis bawah, atau tanda minus.');
}

$ada = Database::fetch('SELECT id, tipe FROM users WHERE username = :u', ['u' => $username]);
if ($ada !== null && $ada['tipe'] !== 'admin') {
    gagal('Username itu sudah dipakai akun ' . $ada['tipe'] . '. Pilih username lain.');
}
if ($ada !== null) {
    $jawab = strtolower(tanya("Akun admin '$username' sudah ada. Reset password-nya? (y/T): "));
    if ($jawab !== 'y' && $jawab !== 'ya') {
        fwrite(STDOUT, "Dibatalkan, tidak ada perubahan.\n");
        exit(0);
    }
}

$password = tanya('Password (min. ' . ADMIN_MIN_PASSWORD . ' karakter): ', true);
$ulang = tanya('Ulangi password: ', true);
if ($password !== $ulang) {
    gagal('Kedua password tidak sama.');
}
if (mb_strlen($password) < ADMIN_MIN_PASSWORD) {
    gagal('Password minimal ' . ADMIN_MIN_PASSWORD . ' karakter.');
}
if (strlen($password) > ADMIN_MAX_BYTE) {
    gagal('Password terlalu panjang (maksimal ' . ADMIN_MAX_BYTE . ' byte).');
}
if (in_array(strtolower($password), ['admin123', 'guru123', 'siswa123', 'password', '12345678'], true)
    || strcasecmp($password, $username) === 0) {
    gagal('Password terlalu mudah ditebak. Pilih password lain.');
}

$hash = password_hash($password, PASSWORD_DEFAULT);

if ($ada === null) {
    Database::execute(
        "INSERT INTO users (username, password_hash, tipe, wajib_ganti_password, aktif, password_changed_at)
         VALUES (:u, :h, 'admin', 0, 1, NOW())",
        ['u' => $username, 'h' => $hash]
    );
    fwrite(STDOUT, "Akun admin '$username' berhasil dibuat. Silakan login lewat browser.\n");
} else {
    Database::execute(
        'UPDATE users SET password_hash = :h, wajib_ganti_password = 0, aktif = 1, password_changed_at = NOW() WHERE id = :id',
        ['h' => $hash, 'id' => (int) $ada['id']]
    );
    // Kunci percobaan login disimpan per username + IP; IP tidak diketahui di sini,
    // jadi semua kunci yang sedang berlaku dibuka supaya admin bisa langsung masuk.
    foreach (glob(storage_path('cache/login') . '/*') ?: [] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
    fwrite(STDOUT, "Password admin '$username' berhasil di-reset dan akunnya aktif.\n");
    fwrite(STDOUT, "Semua penguncian login yang sedang berlaku juga sudah dibuka.\n");
}
exit(0);
