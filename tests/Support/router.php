<?php

/**
 * Router untuk server bawaan PHP pada tes HTTP: file statis di public/ dilayani langsung,
 * selain itu diteruskan ke public/index.php (sama seperti aturan Nginx/Apache).
 */

// Server bawaan PHP tidak mengisi $_ENV/$_SERVER dari variabel lingkungan (variables_order),
// padahal aplikasi membaca konfigurasi dari sana: salin supaya database uji yang dipakai, bukan .env.
foreach (getenv() as $kunci => $nilai) {
    $_ENV[$kunci] ??= $nilai;
    $_SERVER[$kunci] ??= $nilai;
}

$publik = dirname(__DIR__, 2) . '/public';
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path !== '/' && is_file($publik . $path)) {
    return false;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $publik . '/index.php';
