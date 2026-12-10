<?php

declare(strict_types=1);

namespace Tests\Support;

use Carbon\CarbonImmutable;

final class FansApiFake
{
    public static function account(string $id, string $name = 'Anna', bool $connected = true): array
    {
        return [
            'id' => $id,
            'onlyfans_username' => strtolower($name),
            'onlyfans_email' => 'private@example.com',
            'is_authenticated' => $connected,
            'display_name' => $name,
            'onlyfans_user_data' => ['ip' => '127.0.0.1'],
        ];
    }

    public static function transaction(string $id, string $createdAt, array $overrides = []): array
    {
        return [
            'id' => $id,
            'type' => 'message',
            'amount' => 19.99,
            'net' => 15.99,
            'fee' => 4,
            'vatAmount' => 0,
            'taxAmount' => 0,
            'currency' => 'USD',
            'status' => 'loading',
            'createdAt' => CarbonImmutable::parse($createdAt, 'UTC')->toIso8601String(),
            'description' => 'Payment for message from Fan',
            'user' => ['id' => 123, 'name' => 'Fan', 'username' => 'fan'],
            ...$overrides,
        ];
    }

    public static function transactions(array $transactions, ?int $nextMarker = null): array
    {
        return [
            'data' => [
                'list' => $transactions,
                'marker' => 1,
                'hasMore' => $nextMarker !== null,
                'nextMarker' => $nextMarker,
            ],
        ];
    }

    public static function chargeback(string $saleId, array $overrides = []): array
    {
        return [
            'id' => 0,
            'createdAt' => '2026-12-10T12:00:00+00:00',
            'paymentType' => 'tips',
            'payment' => self::transaction($saleId, '2026-12-09 02:00:00', ['status' => 'undo']),
            ...$overrides,
        ];
    }

    public static function chargebacks(array $chargebacks): array
    {
        return ['data' => ['list' => $chargebacks, 'marker' => 1]];
    }
}
