<?php

declare(strict_types=1);

namespace App\Core;

use App\Middleware\AksesMiddleware;
use App\Middleware\ArsipMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\Middleware;
use App\Middleware\RoleMiddleware;
use App\Middleware\WajibGantiPasswordMiddleware;
use Closure;
use RuntimeException;

/**
 * Router sederhana: GET/POST, parameter {nama} atau {nama:regex}, grup prefix + middleware.
 *
 * Alias middleware:
 *   auth              -> wajib login + diblokir bila wajib ganti password
 *   guest             -> hanya untuk yang belum login
 *   role:a,b          -> pengguna harus memiliki salah satu peran
 *   akses:jenis       -> cek kepemilikan data (lihat AksesMiddleware)
 *   bukan_arsip       -> aksi tulis ditolak pada data semester arsip
 * CsrfMiddleware selalu dijalankan untuk semua route.
 */
final class Router
{
    private const ALIASES = [
        'auth'        => [AuthMiddleware::class, WajibGantiPasswordMiddleware::class],
        'guest'       => [GuestMiddleware::class],
        'role'        => [RoleMiddleware::class],
        'akses'       => [AksesMiddleware::class],
        'bukan_arsip' => [ArsipMiddleware::class],
    ];

    private const GLOBAL_MIDDLEWARE = [CsrfMiddleware::class];

    /** @var array<int, array{method:string, path:string, regex:string, handler:mixed, middleware:array}> */
    private array $routes = [];

    /** @var array<int, array{prefix:string, middleware:array}> */
    private array $groups = [];

    public function get(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    public function post(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    /**
     * @param array{prefix?:string, middleware?:array} $attributes
     */
    public function group(array $attributes, Closure $callback): void
    {
        $this->groups[] = [
            'prefix'     => '/' . trim((string) ($attributes['prefix'] ?? ''), '/'),
            'middleware' => $attributes['middleware'] ?? [],
        ];
        $callback($this);
        array_pop($this->groups);
    }

    private function add(string $method, string $path, callable|array $handler, array $middleware): void
    {
        $prefix = '';
        $groupMiddleware = [];
        foreach ($this->groups as $group) {
            $prefix .= $group['prefix'] === '/' ? '' : $group['prefix'];
            $groupMiddleware = array_merge($groupMiddleware, $group['middleware']);
        }
        $full = '/' . trim($prefix . '/' . trim($path, '/'), '/');

        $this->routes[] = [
            'method'     => $method,
            'path'       => $full,
            'regex'      => $this->compile($full),
            'handler'    => $handler,
            'middleware' => array_merge($groupMiddleware, $middleware),
        ];
    }

    private function compile(string $path): string
    {
        $regex = preg_replace_callback(
            '#\{([a-zA-Z_][a-zA-Z0-9_]*)(?::([^}]+))?\}#',
            static fn (array $m) => '(?P<' . $m[1] . '>' . ($m[2] ?? '[^/]+') . ')',
            $path
        );
        return '#^' . $regex . '$#u';
    }

    public function dispatch(Request $request): Response
    {
        $method = $request->method === 'HEAD' ? 'GET' : $request->method;
        $allowed = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $request->path, $matches)) {
                continue;
            }
            if ($route['method'] !== $method) {
                $allowed[] = $route['method'];
                continue;
            }
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            $request->setParams($params);

            $pipeline = $this->buildPipeline(
                $route['middleware'],
                fn (Request $req) => $this->callHandler($route['handler'], $req, $params)
            );
            return $pipeline($request);
        }

        if ($allowed !== []) {
            throw new HttpException(405);
        }
        throw new HttpException(404);
    }

    private function buildPipeline(array $middleware, Closure $destination): Closure
    {
        $stack = [];
        foreach (self::GLOBAL_MIDDLEWARE as $class) {
            $stack[] = [$class, []];
        }
        foreach ($middleware as $definition) {
            [$name, $argString] = array_pad(explode(':', $definition, 2), 2, '');
            $args = $argString === '' ? [] : array_map('trim', explode(',', $argString));
            $classes = self::ALIASES[$name] ?? null;
            if ($classes === null) {
                throw new RuntimeException('Middleware tidak dikenal: ' . $name);
            }
            foreach ($classes as $class) {
                $stack[] = [$class, $args];
            }
        }

        $next = $destination;
        foreach (array_reverse($stack) as [$class, $args]) {
            $next = static function (Request $request) use ($class, $args, $next): Response {
                /** @var Middleware $instance */
                $instance = new $class();
                return $instance->handle($request, $next, ...$args);
            };
        }
        return $next;
    }

    private function callHandler(callable|array $handler, Request $request, array $params): Response
    {
        if (is_array($handler) && is_string($handler[0])) {
            [$class, $method] = $handler;
            $handler = [new $class(), $method];
        }
        $result = $handler($request, ...array_values($params));

        if ($result instanceof Response) {
            return $result;
        }
        if (is_array($result)) {
            return Response::json($result);
        }
        return Response::html((string) $result);
    }
}
