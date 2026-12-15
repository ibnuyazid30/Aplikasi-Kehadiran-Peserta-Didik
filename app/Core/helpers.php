<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

if (!function_exists('env')) {
    /**
     * Membaca variabel lingkungan dari .env (via phpdotenv) dengan nilai bawaan.
     */
    function env(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? null;
        if ($value === null || $value === '') {
            return $default;
        }
        return $value;
    }
}

if (!function_exists('env_bool')) {
    function env_bool(string $key, bool $default = false): bool
    {
        $value = env($key);
        if ($value === null) {
            return $default;
        }
        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }
}

if (!function_exists('base_path')) {
    function base_path(string $path = ''): string
    {
        return BASE_PATH . ($path !== '' ? '/' . ltrim($path, '/') : '');
    }
}

if (!function_exists('storage_path')) {
    function storage_path(string $path = ''): string
    {
        return base_path('storage' . ($path !== '' ? '/' . ltrim($path, '/') : ''));
    }
}

if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        return Config::get($key, $default);
    }
}

if (!function_exists('e')) {
    /**
     * Escape output HTML (mencegah XSS).
     */
    function e(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('base_url_path')) {
    /**
     * Prefix path aplikasi (kosong bila aplikasi berada di root domain).
     */
    function base_url_path(): string
    {
        return Request::basePath();
    }
}

if (!function_exists('url')) {
    /**
     * Membuat URL relatif terhadap root aplikasi, dengan query string opsional.
     */
    function url(string $path = '/', array $query = []): string
    {
        $url = base_url_path() . '/' . ltrim($path, '/');
        if ($url === '') {
            $url = '/';
        }
        $query = array_filter($query, static fn ($v) => $v !== null && $v !== '');
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }
        return $url;
    }
}

if (!function_exists('asset')) {
    /**
     * URL aset statis di public/assets dengan versi berbasis waktu modifikasi file.
     */
    function asset(string $path): string
    {
        $path = ltrim($path, '/');
        $file = base_path('public/assets/' . $path);
        $version = is_file($file) ? (string) filemtime($file) : '1';
        return url('assets/' . $path) . '?v=' . $version;
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Csrf::token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
    }
}

if (!function_exists('old')) {
    /**
     * Nilai input sebelumnya (setelah redirect karena validasi gagal).
     */
    function old(string $key, mixed $default = ''): mixed
    {
        $old = Session::getFlash('_old', []);
        return is_array($old) && array_key_exists($key, $old) ? $old[$key] : $default;
    }
}

if (!function_exists('auth')) {
    /**
     * Data pengguna yang sedang login (atau null).
     */
    function auth(): ?array
    {
        return Auth::user();
    }
}

if (!function_exists('view')) {
    function view(string $template, array $data = [], ?string $layout = 'layouts/app', int $status = 200): Response
    {
        return Response::html(View::render($template, $data, $layout), $status);
    }
}

if (!function_exists('redirect')) {
    function redirect(string $path, array $query = []): Response
    {
        return Response::redirect(url($path, $query));
    }
}

if (!function_exists('abort')) {
    /**
     * @return never
     */
    function abort(int $status, string $message = ''): never
    {
        throw new HttpException($status, $message);
    }
}

if (!function_exists('now')) {
    /**
     * Waktu saat ini dalam zona waktu aplikasi.
     */
    function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone(date_default_timezone_get()));
    }
}

if (!function_exists('today')) {
    function today(): string
    {
        return now()->format('Y-m-d');
    }
}

if (!function_exists('nama_hari')) {
    /**
     * Nama hari Indonesia. 1 = Senin ... 7 = Minggu.
     */
    function nama_hari(int $hari): string
    {
        return [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'][$hari] ?? '-';
    }
}

if (!function_exists('nama_bulan')) {
    function nama_bulan(int $bulan): string
    {
        return [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
            7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ][$bulan] ?? '-';
    }
}

if (!function_exists('tanggal_indo')) {
    /**
     * Format tanggal "15 Desember 2026" (opsional dengan nama hari).
     */
    function tanggal_indo(?string $tanggal, bool $denganHari = false): string
    {
        if ($tanggal === null || $tanggal === '') {
            return '-';
        }
        $d = new DateTimeImmutable($tanggal);
        $teks = (int) $d->format('j') . ' ' . nama_bulan((int) $d->format('n')) . ' ' . $d->format('Y');
        if ($denganHari) {
            $teks = nama_hari((int) $d->format('N')) . ', ' . $teks;
        }
        return $teks;
    }
}

if (!function_exists('waktu_indo')) {
    /**
     * Format tanggal + jam "15 Desember 2026 07:20".
     */
    function waktu_indo(?string $datetime): string
    {
        if ($datetime === null || $datetime === '') {
            return '-';
        }
        $d = new DateTimeImmutable($datetime);
        return tanggal_indo($d->format('Y-m-d')) . ' ' . $d->format('H:i');
    }
}

if (!function_exists('romawi')) {
    /**
     * Tingkat kelas 7-12 ditampilkan sebagai angka Romawi (VII-XII).
     */
    function romawi(int $angka): string
    {
        $peta = [10 => 'X', 9 => 'IX', 5 => 'V', 4 => 'IV', 1 => 'I'];
        $hasil = '';
        foreach ($peta as $nilai => $huruf) {
            while ($angka >= $nilai) {
                $hasil .= $huruf;
                $angka -= $nilai;
            }
        }
        return $hasil;
    }
}

if (!function_exists('label_peran')) {
    function label_peran(string $peran): string
    {
        return [
            'admin'      => 'Admin',
            'wali_kelas' => 'Wali Kelas',
            'guru_mapel' => 'Guru Mapel',
            'sekretaris' => 'Sekretaris Kelas',
        ][$peran] ?? $peran;
    }
}

if (!function_exists('form_errors')) {
    /**
     * Pesan error validasi dari request sebelumnya (key = nama field).
     */
    function form_errors(): array
    {
        $errors = Session::getFlash('_errors', []);
        return is_array($errors) ? $errors : [];
    }
}

if (!function_exists('invalid')) {
    /**
     * Kelas CSS " is-invalid" bila field memiliki error.
     */
    function invalid(array $errors, string $key): string
    {
        return isset($errors[$key]) ? ' is-invalid' : '';
    }
}

if (!function_exists('feedback')) {
    /**
     * Elemen pesan error Bootstrap untuk field.
     */
    function feedback(array $errors, string $key): string
    {
        return isset($errors[$key])
            ? '<div class="invalid-feedback d-block">' . e($errors[$key]) . '</div>'
            : '';
    }
}

if (!function_exists('selected')) {
    function selected(mixed $a, mixed $b): string
    {
        return (string) $a === (string) $b ? ' selected' : '';
    }
}

if (!function_exists('checked')) {
    function checked(bool $kondisi): string
    {
        return $kondisi ? ' checked' : '';
    }
}

if (!function_exists('angka')) {
    /**
     * Format angka Indonesia (1.234,5).
     */
    function angka(float|int|null $nilai, int $desimal = 0): string
    {
        return number_format((float) $nilai, $desimal, ',', '.');
    }
}

if (!function_exists('persen')) {
    /**
     * Format persentase, "-" bila tidak ada data.
     */
    function persen(?float $nilai, int $desimal = 1): string
    {
        return $nilai === null ? '-' : number_format($nilai, $desimal, ',', '.') . '%';
    }
}

if (!function_exists('label_status_siswa')) {
    function label_status_siswa(string $status): string
    {
        return ['aktif' => 'Aktif', 'pindah' => 'Pindah', 'lulus' => 'Lulus', 'keluar' => 'Keluar'][$status] ?? $status;
    }
}
