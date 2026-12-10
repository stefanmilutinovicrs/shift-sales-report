<?php

declare(strict_types=1);

namespace App\Integrations\FansApi\Exceptions;

use Throwable;

final class TemporaryFailure extends FansApiException
{
    public function __construct(
        string $message,
        public readonly ?int $retryAfterSeconds = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }
}
