<?php

declare(strict_types=1);

return [
    'name'  => env('APP_NAME', 'Sistem Kehadiran Siswa'),
    'env'   => env('APP_ENV', 'production'),
    'debug' => env_bool('APP_DEBUG', false),
    'url'   => rtrim((string) env('APP_URL', ''), '/'),

    // Zona waktu awal sebelum pengaturan sekolah dibaca dari database.
    'timezone' => 'Asia/Jakarta',

    'session' => [
        'name'   => env('SESSION_NAME', 'kehadiran_sess'),
        'secure' => env_bool('SESSION_SECURE_COOKIE', true),
    ],

    'login' => [
        'max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 5),
        'lock_minutes' => (int) env('LOGIN_LOCK_MINUTES', 15),
    ],

    // Kalender libur nasional (iCal) untuk tombol "Ambil Libur Nasional"; kosong = Google Kalender Indonesia.
    'hari_libur_ics' => env('HARI_LIBUR_ICS_URL'),

    // Folder backup (ditulis deploy/backup.sh dan update.sh, dibaca halaman Backup Admin).
    'backup_dir' => rtrim((string) env('BACKUP_DIR', '/var/backups/kehadiran'), '/'),

    'password' => [
        'min_length' => 5,
        // bcrypt hanya memakai 72 byte pertama, jadi password lebih panjang ditolak.
        'max_bytes'  => 72,
    ],
];
