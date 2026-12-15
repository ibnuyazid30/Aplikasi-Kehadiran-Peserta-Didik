<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Pembatas percobaan login berbasis file di storage/cache/login/.
 * Kunci = username + alamat IP. Gagal MAX kali -> dikunci LOCK menit.
 */
final class LoginThrottle
{
    private string $dir;

    public function __construct(
        private readonly int $maxAttempts,
        private readonly int $lockSeconds,
    ) {
        $this->dir = storage_path('cache/login');
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0775, true);
        }
    }

    public static function fromConfig(): self
    {
        return new self(
            max(1, (int) Config::get('app.login.max_attempts', 5)),
            max(1, (int) Config::get('app.login.lock_minutes', 15)) * 60
        );
    }

    public function key(string $username, string $ip): string
    {
        return hash('sha256', mb_strtolower(trim($username)) . '|' . $ip);
    }

    /**
     * Sisa detik penguncian (0 bila tidak terkunci).
     */
    public function lockedSeconds(string $key): int
    {
        $data = $this->read($key);
        return max(0, (int) ($data['locked_until'] ?? 0) - time());
    }

    /**
     * Mencatat satu kegagalan. Mengembalikan sisa percobaan (0 = sekarang terkunci).
     */
    public function hit(string $key): int
    {
        return $this->update($key, function (array $data): array {
            $now = time();
            // Percobaan lama (di luar jendela waktu) atau kunci yang sudah habis tidak dihitung lagi.
            if (($data['locked_until'] ?? 0) > 0 && $data['locked_until'] <= $now) {
                $data = [];
            }
            if (($data['first_at'] ?? 0) < $now - $this->lockSeconds) {
                $data = [];
            }
            $data['first_at'] = $data['first_at'] ?? $now;
            $data['attempts'] = (int) ($data['attempts'] ?? 0) + 1;
            if ($data['attempts'] >= $this->maxAttempts) {
                $data['locked_until'] = $now + $this->lockSeconds;
            }
            return $data;
        });
    }

    public function clear(string $key): void
    {
        @unlink($this->path($key));
        $this->cleanup();
    }

    private function path(string $key): string
    {
        return $this->dir . '/' . preg_replace('/[^a-f0-9]/', '', $key) . '.json';
    }

    private function read(string $key): array
    {
        $file = $this->path($key);
        if (!is_file($file)) {
            return [];
        }
        $data = json_decode((string) @file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    private function update(string $key, callable $mutator): int
    {
        $handle = fopen($this->path($key), 'c+');
        if ($handle === false) {
            return $this->maxAttempts;
        }
        try {
            flock($handle, LOCK_EX);
            $data = json_decode((string) stream_get_contents($handle), true);
            $data = $mutator(is_array($data) ? $data : []);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($data));
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
        return max(0, $this->maxAttempts - (int) $data['attempts']);
    }

    /**
     * Sesekali menghapus file percobaan yang sudah kedaluwarsa.
     */
    private function cleanup(): void
    {
        if (random_int(1, 50) !== 1) {
            return;
        }
        foreach (glob($this->dir . '/*.json') ?: [] as $file) {
            if (filemtime($file) < time() - 86400) {
                @unlink($file);
            }
        }
    }
}
