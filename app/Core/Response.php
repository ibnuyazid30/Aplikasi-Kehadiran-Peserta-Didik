<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Respons HTTP yang dikirim ke browser.
 */
final class Response
{
    /** @var callable|null */
    private $streamer = null;

    public function __construct(
        private string $body = '',
        private int $status = 200,
        private array $headers = [],
    ) {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, [
            'Content-Type'  => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma'        => 'no-cache',
        ]);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self(
            (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            $status,
            ['Content-Type' => 'application/json; charset=UTF-8', 'Cache-Control' => 'no-store']
        );
    }

    public static function redirect(string $url, int $status = 302): self
    {
        return new self('', $status, ['Location' => $url]);
    }

    /**
     * Respons unduhan file (isi dari string).
     */
    public static function download(string $content, string $filename, string $contentType): self
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename) ?: 'unduhan';
        return new self($content, 200, [
            'Content-Type'        => $contentType,
            'Content-Disposition' => 'attachment; filename="' . $safe . '"',
            'Cache-Control'       => 'no-store',
            'Content-Length'      => (string) strlen($content),
        ]);
    }

    /**
     * Respons unduhan langsung dari file di disk (dialirkan, tidak dimuat ke memori),
     * untuk file besar seperti backup database.
     */
    public static function berkas(string $path, string $filename, string $contentType): self
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename) ?: 'unduhan';
        $response = new self('', 200, [
            'Content-Type'           => $contentType,
            'Content-Disposition'    => 'attachment; filename="' . $safe . '"',
            'Cache-Control'          => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Length'         => (string) filesize($path),
        ]);
        $response->streamer = static function () use ($path): void {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            readfile($path);
        };
        return $response;
    }

    /**
     * Respons file inline (mis. PDF ditampilkan di browser).
     */
    public static function inline(string $content, string $filename, string $contentType): self
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename) ?: 'berkas';
        return new self($content, 200, [
            'Content-Type'        => $contentType,
            'Content-Disposition' => 'inline; filename="' . $safe . '"',
            'Cache-Control'       => 'no-store',
            'Content-Length'      => (string) strlen($content),
        ]);
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function header(string $name): ?string
    {
        return $this->headers[$name] ?? null;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }
        if ($this->streamer !== null) {
            ($this->streamer)();
            return;
        }
        echo $this->body;
    }
}
