<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

final readonly class ChargebackPage
{
    public const int SIZE = 10;

    public int $pageCount;

    public int $page;

    public function __construct(
        public string $search,
        public int $total,
        int $requestedPage,
        public array $lines = [],
    ) {
        $this->pageCount = max(1, (int) ceil($total / self::SIZE));
        $this->page = min(max(1, $requestedPage), $this->pageCount);
    }

    public function withLines(array $lines): self
    {
        return new self($this->search, $this->total, $this->page, $lines);
    }
}
