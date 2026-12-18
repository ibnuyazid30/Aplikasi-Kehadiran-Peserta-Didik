<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Core\LoginThrottle;
use Tests\Support\HttpTestCase;

/**
 * Login, logout, wajib ganti password, CSRF, dan sesi (bagian 14; KAM-01, KAM-09).
 */
final class AutentikasiTest extends HttpTestCase
{
    public function testTamuDiarahkanKeLogin(): void
    {
        $r = $this->get('tamu', '/');
        self::assertSame(302, $r['status']);
        self::assertSame('/login', $this->alamatRedirect($r));

        $login = $this->get('tamu', '/login');
        self::assertSame(200, $login['status']);
        self::assertStringContainsString('name="password"', $login['body']);
    }

    public function testCookieSesiHttpOnlyDanSameSite(): void
    {
        $this->get('tamu', '/login');
        $r = $this->request('tamu2', 'GET', '/login');
        $cookie = $r['header']['set-cookie'] ?? '';
        self::assertStringContainsStringIgnoringCase('HttpOnly', $cookie);
        self::assertStringContainsStringIgnoringCase('SameSite=Lax', $cookie);
    }

    public function testPasswordSalahMenampilkanSisaPercobaan(): void
    {
        $username = 'tidak-ada-' . bin2hex(random_bytes(3));
        try {
            $r = $this->login('tamu', $username, 'salah');
            self::assertSame(302, $r['status']);
            self::assertSame('/login', $this->alamatRedirect($r));
            self::assertStringContainsString('Username atau password salah. Sisa percobaan: 4.', $this->alert($this->get('tamu', '/login')));
        } finally {
            $t = LoginThrottle::fromConfig();
            $t->clear($t->key($username, '127.0.0.1'));
        }
    }

    public function testLoginAdminBerhasilDanIdSesiBerganti(): void
    {
        $this->get('admin', '/login');
        $sebelum = $this->cookie('admin', 'kehadiran_sess');
        self::assertNotNull($sebelum);

        $r = $this->login('admin', 'admin', 'admin123');

        self::assertSame(302, $r['status']);
        self::assertSame('/', $this->alamatRedirect($r));
        self::assertNotSame($sebelum, $this->cookie('admin', 'kehadiran_sess'), 'session_regenerate_id saat login');
        $beranda = $this->get('admin', '/');
        self::assertSame(200, $beranda['status']);
        self::assertStringContainsString('Beranda Admin', $beranda['body']);
    }

    public function testWajibGantiPasswordMemblokirHalamanLain(): void
    {
        $r = $this->login('dewi', 'dewilestari', 'guru123');
        self::assertSame('/ganti-password', $this->alamatRedirect($r));

        $beranda = $this->get('dewi', '/');
        self::assertSame(302, $beranda['status']);
        self::assertSame('/ganti-password', $this->alamatRedirect($beranda));
        self::assertSame(200, $this->get('dewi', '/ganti-password')['status']);
    }

    public function testLogout(): void
    {
        $this->login('admin', 'admin', 'admin123');
        $r = $this->post('admin', '/logout', [], '/');
        self::assertSame(302, $r['status']);
        self::assertSame('/login', $this->alamatRedirect($this->get('admin', '/')));
    }

    public function testPostTanpaTokenCsrfDitolak419(): void
    {
        $this->login('admin', 'admin', 'admin123');
        self::assertSame(419, $this->request('admin', 'POST', '/logout', [])['status']);
        self::assertSame(419, $this->request('admin', 'POST', '/logout', ['_token' => 'palsu'])['status']);
        self::assertSame(200, $this->get('admin', '/')['status'], 'masih login');
    }
}
