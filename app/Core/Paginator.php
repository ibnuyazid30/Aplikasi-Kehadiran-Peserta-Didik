<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Paginasi sederhana berbasis LIMIT/OFFSET.
 */
final class Paginator
{
    public readonly int $page;
    public readonly int $pages;

    public function __construct(
        public readonly int $total,
        public readonly int $perPage,
        int $page,
    ) {
        $this->pages = max(1, (int) ceil($total / max(1, $perPage)));
        $this->page = min(max(1, $page), $this->pages);
    }

    public static function dari(Request $request, int $total, int $perPage = 20): self
    {
        return new self($total, $perPage, $request->int('page', 1));
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    public function nomorAwal(): int
    {
        return $this->total === 0 ? 0 : $this->offset() + 1;
    }

    public function nomorAkhir(): int
    {
        return min($this->total, $this->offset() + $this->perPage);
    }
}
