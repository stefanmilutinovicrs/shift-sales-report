<?php

declare(strict_types=1);

namespace App\Integrations\FansApi\Exceptions;

use RuntimeException;

abstract class FansApiException extends RuntimeException
{
    private array $details = [];

    public function withDetails(array $details): static
    {
        $this->details = $details;

        return $this;
    }

    public function details(): array
    {
        return $this->details;
    }
}
