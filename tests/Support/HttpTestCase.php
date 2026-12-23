<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Dasar tes HTTP: menjalankan server bawaan PHP (php -S) dengan database uji,
 * lalu mengirim request sungguhan (cookie sesi, token CSRF) seperti browser.
 * Server dinyalakan sekali untuk seluruh tes dan dimatikan saat PHPUnit selesai.
 */
abstract class HttpTestCase extends TestCase
{
    /** @var resource|null */
    private static $proses = null;
    private static string $alamat = '';

    /** Cookie per "pengguna" (nama bebas) => [nama_cookie => nilai]. */
    private array $cookie = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::nyalakanServer();
    }

    protected function tearDown(): void
    {
        $this->cookie = [];
        parent::tearDown();
    }

    // -----------------------------------------------------------------
    // Server
    // -----------------------------------------------------------------

    private static function nyalakanServer(): void
    {
        if (self::$proses !== null) {
            return;
        }
        $soket = stream_socket_server('tcp://127.0.0.1:0');
        if ($soket === false) {
            throw new RuntimeException('Tidak bisa mencari port kosong untuk server uji.');
        }
        $nama = (string) stream_socket_get_name($soket, false);
        fclose($soket);
        self::$alamat = 'http://' . $nama;

        $env = array_merge(getenv(), $GLOBALS['TES_LINGKUNGAN']);
        $log = BASE_PATH . '/storage/logs/server-uji.log';
        self::$proses = proc_open(
            [PHP_BINARY, '-S', $nama, '-t', BASE_PATH . '/public', __DIR__ . '/router.php'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
            $pipa,
            BASE_PATH,
            $env
        ) ?: null;
        if (self::$proses === null) {
            throw new RuntimeException('Server uji (php -S) gagal dijalankan.');
        }
        for ($i = 0; $i < 100; $i++) {
            $c = @fsockopen('127.0.0.1', (int) substr($nama, strrpos($nama, ':') + 1), $no, $pesan, 0.1);
            if ($c !== false) {
                fclose($c);
                return;
            }
            usleep(50_000);
        }
        throw new RuntimeException('Server uji tidak merespons. Lihat storage/logs/server-uji.log.');
    }

    public static function hentikanServer(): void
    {
        if (self::$proses !== null) {
            proc_terminate(self::$proses);
            proc_close(self::$proses);
            self::$proses = null;
        }
    }

    // -----------------------------------------------------------------
    // Request
    // -----------------------------------------------------------------

    /**
     * @return array{status:int, header:array<string,string>, body:string}
     */
    protected function request(string $siapa, string $method, string $path, array $data = []): array
    {
        $header = [];
        if (($this->cookie[$siapa] ?? []) !== []) {
            $pasangan = [];
            foreach ($this->cookie[$siapa] as $k => $v) {
                $pasangan[] = $k . '=' . $v;
            }
            $header[] = 'Cookie: ' . implode('; ', $pasangan);
        }
        $opsi = ['method' => $method, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30];
        if ($method === 'POST') {
            $header[] = 'Content-Type: application/x-www-form-urlencoded';
            $opsi['content'] = http_build_query($data);
        }
        $opsi['header'] = implode("\r\n", $header);
        $body = (string) @file_get_contents(self::$alamat . $path, false, stream_context_create(['http' => $opsi]));
        $hasil = ['status' => 0, 'header' => [], 'body' => $body];
        foreach ($http_response_header ?? [] as $baris) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $baris, $m)) {
                $hasil['status'] = (int) $m[1];
            } elseif (str_contains($baris, ':')) {
                [$k, $v] = array_map('trim', explode(':', $baris, 2));
                if (strcasecmp($k, 'Set-Cookie') === 0) {
                    [$pair] = explode(';', $v, 2);
                    [$ck, $cv] = array_pad(explode('=', $pair, 2), 2, '');
                    $this->cookie[$siapa][$ck] = $cv;
                }
                $hasil['header'][strtolower($k)] = $v;
            }
        }
        return $hasil;
    }

    protected function get(string $siapa, string $path): array
    {
        return $this->request($siapa, 'GET', $path);
    }

    /**
     * POST dengan token CSRF yang diambil dari halaman $halamanForm (bawaan: halaman yang sama).
     */
    protected function post(string $siapa, string $path, array $data = [], ?string $halamanForm = null): array
    {
        $data['_token'] ??= $this->token($siapa, $halamanForm ?? $path);
        return $this->request($siapa, 'POST', $path, $data);
    }

    protected function token(string $siapa, string $halaman): string
    {
        $r = $this->get($siapa, $halaman);
        if (preg_match('/name="csrf-token" content="([^"]+)"/', $r['body'], $m)
            || preg_match('/name="_token" value="([^"]+)"/', $r['body'], $m)) {
            return html_entity_decode($m[1]);
        }
        self::fail("Token CSRF tidak ditemukan di $halaman (status {$r['status']}).");
    }

    protected function login(string $siapa, string $username, string $password): array
    {
        return $this->post($siapa, '/login', ['username' => $username, 'password' => $password]);
    }

    protected function cookie(string $siapa, string $nama): ?string
    {
        return $this->cookie[$siapa][$nama] ?? null;
    }

    protected function alamatRedirect(array $r): string
    {
        $lokasi = $r['header']['location'] ?? '';
        return (string) preg_replace('#^https?://[^/]+#', '', $lokasi);
    }

    /** Teks pesan alert (flash) di halaman. */
    protected function alert(array $r): string
    {
        preg_match_all('#<div class="alert[^"]*"[^>]*>(.*?)</div>#s', $r['body'], $m);
        return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(implode(' ', $m[1])))));
    }
}
