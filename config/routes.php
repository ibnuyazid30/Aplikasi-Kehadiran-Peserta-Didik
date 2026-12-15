<?php

/**
 * Daftar route aplikasi.
 *
 * @var \App\Core\Router $router
 */

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\PasswordController;

// ---------------------------------------------------------------------
// Tamu
// ---------------------------------------------------------------------
$router->group(['middleware' => ['guest']], function ($r) {
    $r->get('/login', [AuthController::class, 'showLogin']);
    $r->post('/login', [AuthController::class, 'login']);
});

// ---------------------------------------------------------------------
// Semua pengguna yang sudah login
// ('auth' juga memaksa ke halaman Ganti Password bila wajib_ganti_password = 1)
// ---------------------------------------------------------------------
$router->group(['middleware' => ['auth']], function ($r) {
    $r->post('/logout', [AuthController::class, 'logout']);
    $r->get('/ganti-password', [PasswordController::class, 'edit']);
    $r->post('/ganti-password', [PasswordController::class, 'update']);

    $r->get('/', [DashboardController::class, 'index']);
});
