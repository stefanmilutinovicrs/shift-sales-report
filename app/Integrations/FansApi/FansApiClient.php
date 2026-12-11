<?php

declare(strict_types=1);

namespace App\Integrations\FansApi;

use App\Integrations\FansApi\Data\EarningPage;
use App\Integrations\FansApi\Exceptions\FansApiException;
use App\Integrations\FansApi\Exceptions\PermanentFailure;
use App\Integrations\FansApi\Exceptions\RequestLimitReached;
use App\Integrations\FansApi\Exceptions\TemporaryFailure;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class FansApiClient
{
    public const int CHARGEBACKS_PAGE_SIZE = 100;

    private const array TEMPORARY_STATUSES = [408, 425, 429];

    private const int MAX_ERROR_BODY_LENGTH = 2000;

    private int $requestsSent = 0;

    private int $creditsUsed = 0;

    private ?int $requestLimit = null;

    public function __construct(
        private readonly FansApiMapper $mapper,
        private readonly ResponseRecorder $recorder,
        private readonly DailyRequestBudget $dailyBudget,
    ) {}

    public function accounts(): array
    {
        return array_map(
            $this->mapper->account(...),
            Payload::collection($this->get('accounts')),
        );
    }

    public function earnings(string $accountId, CarbonImmutable $since, ?string $marker = null): EarningPage
    {
        return $this->mapper->earningPage(new Payload($this->get("{$accountId}/transactions", array_filter([
            'limit' => config()->integer('fansapi.page_size'),
            'startDate' => $since->utc()->toDateTimeString(),
            'marker' => $marker,
        ], fn (mixed $value): bool => $value !== null))));
    }

    public function chargebacks(string $accountId, CarbonImmutable $since, CarbonImmutable $until, int $offset = 0): array
    {
        $response = new Payload($this->get("{$accountId}/chargebacks", [
            'start_date' => $since->utc()->toDateTimeString(),
            'end_date' => $until->utc()->toDateTimeString(),
            'limit' => self::CHARGEBACKS_PAGE_SIZE,
            'offset' => $offset,
        ]));

        return array_map($this->mapper->chargeback(...), $response->object('data')->list('list'));
    }

    public function requestsSent(): int
    {
        return $this->requestsSent;
    }

    public function creditsUsed(): int
    {
        return $this->creditsUsed;
    }

    public function limitRequests(int $limit): void
    {
        $this->requestLimit = $this->requestsSent + $limit;
    }

    private function get(string $path, array $query = []): array
    {
        $this->ensureRequestIsAllowed();
        $this->requestsSent++;

        try {
            $response = Http::baseUrl(config()->string('fansapi.base_url'))
                ->withToken(config()->string('fansapi.key'))
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(10)
                ->timeout(config()->integer('fansapi.timeout_seconds'))
                ->get($path, $query);
        } catch (ConnectionException $exception) {
            throw (new TemporaryFailure("Could not reach Fans API: {$exception->getMessage()}", previous: $exception))
                ->withDetails(['path' => $path, 'query' => $query]);
        }

        $this->creditsUsed += (int) $response->header('x-ofapi-credits-used');

        try {
            $body = $this->bodyOf($response);
        } catch (FansApiException $failure) {
            throw $failure->withDetails([
                'path' => $path,
                'query' => $query,
                'status' => $response->status(),
                'body' => $response->json() ?? Str::limit($response->body(), self::MAX_ERROR_BODY_LENGTH),
            ]);
        }

        $this->recorder->record($path, $body);

        return $body;
    }

    private function ensureRequestIsAllowed(): void
    {
        if (! config()->boolean('fansapi.enabled')) {
            throw PermanentFailure::disabled();
        }

        if ($this->requestLimit !== null && $this->requestsSent >= $this->requestLimit) {
            throw RequestLimitReached::afterRequests($this->requestLimit);
        }

        $this->dailyBudget->spend();
    }

    private function bodyOf(Response $response): array
    {
        if ($response->serverError() || in_array($response->status(), self::TEMPORARY_STATUSES, true)) {
            throw new TemporaryFailure($this->describe($response), $this->retryAfterSeconds($response));
        }

        if (! $response->successful()) {
            throw new PermanentFailure($this->describe($response), $response->status());
        }

        $body = $response->json();

        return is_array($body) ? $body : throw new TemporaryFailure('Fans API returned a response that is not JSON.');
    }

    private function retryAfterSeconds(Response $response): ?int
    {
        $retryAfter = $response->header('Retry-After');

        return is_numeric($retryAfter) ? max(1, (int) $retryAfter) : null;
    }

    private function describe(Response $response): string
    {
        $error = $response->json('error');
        $reason = is_string($error) ? Str::limit($error, 200) : 'no details';

        return "Fans API responded with {$response->status()}: {$reason}";
    }
}
