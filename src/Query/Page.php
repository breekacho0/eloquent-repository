<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Query;

use InvalidArgumentException;

final readonly class Page
{
    private function __construct(public int $page, public int $perPage) {}

    public static function of(int $page, int $perPage): self
    {
        if ($page < 1) {
            throw new InvalidArgumentException(sprintf('Page number must be >= 1, %d given.', $page));
        }

        if ($perPage < 1) {
            throw new InvalidArgumentException(sprintf('Per-page size must be >= 1, %d given.', $perPage));
        }

        return new self($page, $perPage);
    }

    public function limit(): int
    {
        return $this->perPage;
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }
}
