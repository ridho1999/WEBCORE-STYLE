<?php

namespace CoreBank\Master\Pagination;

final readonly class CursorPage
{
    public function __construct(
        private array $items,
        private ?int $nextCursor,
        private bool $hasMore,
    ) {}

    public function items(): array
    {
        return $this->items;
    }

    public function nextCursor(): ?int
    {
        return $this->nextCursor;
    }

    public function hasMore(): bool
    {
        return $this->hasMore;
    }
}
