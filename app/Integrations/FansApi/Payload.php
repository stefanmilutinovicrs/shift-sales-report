<?php

declare(strict_types=1);

namespace App\Integrations\FansApi;

use App\Integrations\FansApi\Exceptions\PermanentFailure;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

final readonly class Payload
{
    public function __construct(private array $values) {}

    public function string(string $key): string
    {
        return $this->optionalString($key) ?? throw $this->invalid($key);
    }

    public function optionalString(string $key): ?string
    {
        $value = $this->values[$key] ?? null;

        return is_scalar($value) && $value !== '' ? (string) $value : null;
    }

    public function boolean(string $key): bool
    {
        return (bool) ($this->values[$key] ?? false);
    }

    public function cents(string $key): int
    {
        $value = $this->values[$key] ?? null;

        if (! is_numeric($value)) {
            throw $this->invalid($key);
        }

        return (int) round((float) $value * 100);
    }

    public function time(string $key): CarbonImmutable
    {
        try {
            return CarbonImmutable::parse($this->string($key), 'UTC')->utc();
        } catch (InvalidFormatException) {
            throw $this->invalid($key);
        }
    }

    public function object(string $key): self
    {
        $value = $this->values[$key] ?? null;

        return is_array($value) ? new self($value) : throw $this->invalid($key);
    }

    public function list(string $key): array
    {
        return self::collection($this->values[$key] ?? null);
    }

    public static function collection(mixed $values): array
    {
        if (! is_array($values) || ! array_is_list($values)) {
            throw PermanentFailure::unexpectedResponse('expected a list');
        }

        return array_map(
            fn (mixed $value): self => is_array($value)
                ? new self($value)
                : throw PermanentFailure::unexpectedResponse('expected a list of objects'),
            $values,
        );
    }

    private function invalid(string $key): PermanentFailure
    {
        return PermanentFailure::unexpectedResponse("missing or invalid \"{$key}\"");
    }
}
