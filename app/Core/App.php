<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\Pengaturan;
use DateTimeZone;
use Dotenv\Dotenv;
use ErrorException;
use Throwable;

/**
 * Inisialisasi aplikasi dan penanganan request + error.
 */
final class App
{
    public static function boot(): void
    {
        if (is_file(BASE_PATH . '/.env')) {
            Dotenv::createImmutable(BASE_PATH)->safeLoad();
        }
        Config::load(BASE_PATH . '/config');

        $debug = (bool) Config::get('app.debug', false);
        error_reporting(E_ALL);
        ini_set('display_errors', $debug ? '1' : '0');
        ini_set('log_errors', '1');
        ini_set('error_log', storage_path('logs/php-error.log'));

        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Jakarta'));
    }

    /**
     * Menerapkan zona waktu dari Pengaturan Sekolah (bila valid).
     */
    public static function terapkanZonaWaktu(): void
    {
        $zona = Pengaturan::get('zona_waktu');
        if ($zona !== null && $zona !== date_default_timezone_get()
            && in_array($zona, DateTimeZone::listIdentifiers(), true)) {
            date_default_timezone_set($zona);
            Database::syncTimezone();
        }
    }

    public static function handle(Router $router, Request $request): Response
    {
        try {
            Session::start();
            self::terapkanZonaWaktu();
            return $router->dispatch($request);
        } catch (HttpException $e) {
            return self::errorResponse($request, $e->status, $e->getMessage());
        } catch (Throwable $e) {
            Logger::exception($e);
            $message = Config::get('app.debug')
                ? get_class($e) . ': ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ")\n" . $e->getTraceAsString()
                : HttpException::defaultMessage(500);
            return self::errorResponse($request, 500, $message);
        }
    }

    public static function errorResponse(Request $request, int $status, string $message): Response
    {
        if ($request->wantsJson()) {
            return Response::json(['error' => $message], $status);
        }
        try {
            $layout = (session_status() === PHP_SESSION_ACTIVE && $status !== 500 && Auth::check())
                ? 'layouts/app' : 'layouts/guest';
            return view('errors/error', [
                'title'   => HttpException::title($status),
                'status'  => $status,
                'message' => $message,
                'request' => $request,
            ], $layout, $status);
        } catch (Throwable $e) {
            Logger::exception($e);
            return new Response(
                '<!doctype html><meta charset="utf-8"><title>Kesalahan</title><p>' . e($message) . '</p>',
                $status,
                ['Content-Type' => 'text/html; charset=UTF-8']
            );
        }
    }
}
