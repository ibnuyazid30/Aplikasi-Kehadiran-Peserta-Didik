<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\LoginThrottle;
use PHPUnit\Framework\TestCase;

/**
 * Pembatas percobaan login (bagian 14): gagal 5 kali -> dikunci 15 menit.
 */
final class LoginThrottleTest extends TestCase
{
    private LoginThrottle $throttle;
    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->throttle = new LoginThrottle(5, 900);
        $this->key = $this->throttle->key('uji-throttle-' . bin2hex(random_bytes(4)), '10.0.0.1');
    }

    protected function tearDown(): void
    {
        $this->throttle->clear($this->key);
        parent::tearDown();
    }

    public function testKunciBerbedaPerUsernameDanIpTanpaBedaHurufBesar(): void
    {
        self::assertSame($this->throttle->key('Admin', '1.1.1.1'), $this->throttle->key(' admin ', '1.1.1.1'));
        self::assertNotSame($this->throttle->key('admin', '1.1.1.1'), $this->throttle->key('admin', '1.1.1.2'));
    }

    public function testTerkunciSetelahLimaKaliGagal(): void
    {
        self::assertSame(0, $this->throttle->lockedSeconds($this->key));
        self::assertSame(4, $this->throttle->hit($this->key));
        $this->throttle->hit($this->key);
        $this->throttle->hit($this->key);
        self::assertSame(1, $this->throttle->hit($this->key));
        self::assertSame(0, $this->throttle->lockedSeconds($this->key));

        self::assertSame(0, $this->throttle->hit($this->key));
        $sisa = $this->throttle->lockedSeconds($this->key);
        self::assertGreaterThan(890, $sisa);
        self::assertLessThanOrEqual(900, $sisa);
    }

    public function testBerhasilLoginMenghapusHitungan(): void
    {
        $this->throttle->hit($this->key);
        $this->throttle->hit($this->key);
        $this->throttle->clear($this->key);
        self::assertSame(4, $this->throttle->hit($this->key));
    }
}
