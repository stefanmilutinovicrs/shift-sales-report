<?php

declare(strict_types=1);

namespace App\Integrations\FansApi;

use App\Domain\Earnings\Services\ShiftResolver;
use App\Integrations\FansApi\Exceptions\RequestLimitReached;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;

final readonly class DailyRequestBudget
{
    private const string KEY_PREFIX = 'fansapi:requests:';

    public function __construct(private Repository $cache) {}

    public function spend(): void
    {
        $limit = $this->limit();

        if ($limit === null) {
            return;
        }

        $key = $this->key();
        $this->cache->add($key, 0, now()->addDays(2));

        if ($this->cache->increment($key) > $limit) {
            throw RequestLimitReached::forToday($limit);
        }
    }

    public function isSpent(): bool
    {
        $limit = $this->limit();

        $spent = $this->cache->get($this->key());

        return $limit !== null && is_numeric($spent) && (int) $spent >= $limit;
    }

    private function limit(): ?int
    {
        $limit = config('fansapi.daily_request_limit');

        return is_int($limit) ? $limit : null;
    }

    private function key(): string
    {
        return self::KEY_PREFIX.CarbonImmutable::now(ShiftResolver::TIMEZONE)->toDateString();
    }
}
