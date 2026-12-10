<?php

declare(strict_types=1);

namespace App\Integrations\FansApi\Exceptions;

final class RequestLimitReached extends FansApiException
{
    public static function afterRequests(int $limit): self
    {
        return new self("The limit of {$limit} API requests was reached.");
    }

    public static function forToday(int $limit): self
    {
        return new self("The daily limit of {$limit} API requests was reached.");
    }
}
