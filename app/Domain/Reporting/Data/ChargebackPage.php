<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

final readonly class ChargebackPage
{
    public const int SIZE = 10;

    public int $total;

    public int $pageCount;

    public int $page;

    public function __construct(
        public string $search,
        public ChargebackSummary $summary,
        int $requestedPage,
        public array $lines = [],
    ) {
        $this->total = $summary->total;
        $this->pageCount = max(1, (int) ceil($this->total / self::SIZE));
        $this->page = min(max(1, $requestedPage), $this->pageCount);
    }

    public function withLines(array $lines): self
    {
        return new self($this->search, $this->summary, $this->page, $lines);
    }
}
