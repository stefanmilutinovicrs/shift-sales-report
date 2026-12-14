<?php

declare(strict_types=1);

namespace App\Integrations\FansApi\Exceptions;

final class PermanentFailure extends FansApiException
{
    private const array REJECTED_REQUEST_STATUSES = [400, 404, 410, 422];

    public function __construct(string $message, public readonly ?int $status = null)
    {
        parent::__construct($message);
    }

    public static function disabled(): self
    {
        return new self('Fans API is disabled. Set FANSAPI_ENABLED=true to allow paid requests.');
    }

    public static function unexpectedResponse(string $reason): self
    {
        return new self("Unexpected Fans API response: {$reason}");
    }

    public function rejectedRequest(): bool
    {
        return in_array($this->status, self::REJECTED_REQUEST_STATUSES, true);
    }
}
