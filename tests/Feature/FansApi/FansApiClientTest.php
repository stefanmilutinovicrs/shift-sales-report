<?php

declare(strict_types=1);

use App\Domain\Earnings\Data\EarningData;
use App\Domain\Earnings\Enums\EarningType;
use App\Integrations\FansApi\Exceptions\PermanentFailure;
use App\Integrations\FansApi\Exceptions\RequestLimitReached;
use App\Integrations\FansApi\Exceptions\TemporaryFailure;
use App\Integrations\FansApi\FansApiClient;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FansApiFake;

function fetchEarnings(?string $marker = null): array
{
    return app(FansApiClient::class)
        ->earnings('acct_a', CarbonImmutable::parse('2026-12-01 05:00:00', 'UTC'), $marker)
        ->earnings;
}

function caughtFrom(Closure $callback): Throwable
{
    try {
        $callback();
    } catch (Throwable $exception) {
        return $exception;
    }

    throw new RuntimeException('Nothing was thrown.');
}

it('asks for all sale types in one authenticated request', function () {
    Http::fake(['*' => Http::response(FansApiFake::transactions([]))]);

    fetchEarnings('1739155047');

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && str_starts_with($request->url(), 'https://api.fansapi.com/api/acct_a/transactions')
        && $request->hasHeader('Authorization', 'Bearer test-key')
        && $request->data() === ['limit' => 100, 'startDate' => '2026-12-01 05:00:00', 'marker' => '1739155047']);
});

it('reads a sale into exact cents and UTC time', function () {
    Http::fake(['*' => Http::response(FansApiFake::transactions([
        FansApiFake::transaction('tx', '2026-12-10', [
            'amount' => 1.15,
            'net' => 0.92,
            'fee' => 0.23,
            'createdAt' => '2026-12-10T02:00:00-05:00',
        ]),
    ]))]);

    $earning = fetchEarnings()[0];

    expect($earning)->toBeInstanceOf(EarningData::class)
        ->and($earning->grossCents)->toBe(115)
        ->and($earning->netCents)->toBe(92)
        ->and($earning->feeCents)->toBe(23)
        ->and($earning->occurredAt->toIso8601ZuluString())->toBe('2026-12-10T07:00:00Z');
});

it('keeps the status and the reason a sale was reversed', function () {
    Http::fake(['*' => Http::response(FansApiFake::transactions([
        FansApiFake::transaction('reversed', '2026-12-10', ['status' => 'undo', 'refundReason' => 'agent']),
        FansApiFake::transaction('pending', '2026-12-10', ['status' => 'loading']),
    ]))]);

    [$reversed, $pending] = fetchEarnings();

    expect($reversed->status)->toBe('undo')
        ->and($reversed->refundReason)->toBe('agent')
        ->and($pending->status)->toBe('loading')
        ->and($pending->refundReason)->toBeNull();
});

it('understands every documented sale type', function (string $apiType, EarningType $type) {
    Http::fake(['*' => Http::response(FansApiFake::transactions([
        FansApiFake::transaction('tx', '2026-12-10', ['type' => $apiType]),
    ]))]);

    expect(fetchEarnings()[0]->type)->toBe($type);
})->with([
    ['subs', EarningType::Subscription],
    ['subscribes', EarningType::Subscription],
    ['new_subscription', EarningType::Subscription],
    ['recurring_subscription', EarningType::Subscription],
    ['tip', EarningType::Tip],
    ['tips', EarningType::Tip],
    ['message', EarningType::PpvMessage],
    ['chat_messages', EarningType::PpvMessage],
    ['post', EarningType::Other],
    ['stream', EarningType::Other],
    ['other', EarningType::Other],
]);

it('reads a sale type whatever its letter case', function (string $apiType, EarningType $type) {
    Log::spy();
    Http::fake(['*' => Http::response(FansApiFake::transactions([
        FansApiFake::transaction('tx', '2026-12-10', ['type' => $apiType]),
    ]))]);

    $earning = fetchEarnings()[0];

    expect($earning->type)->toBe($type)
        ->and($earning->rawType)->toBe($apiType);

    Log::shouldNotHaveReceived('warning');
})->with([
    ['Tip', EarningType::Tip],
    ['TIPS', EarningType::Tip],
    ['Message', EarningType::PpvMessage],
    ['New_Subscription', EarningType::Subscription],
]);

it('skips a sale with a negative amount and logs it', function () {
    Log::spy();
    Http::fake(['*' => Http::response(FansApiFake::transactions([
        FansApiFake::transaction('refund', '2026-12-10', ['amount' => -19.99, 'net' => -15.99]),
        FansApiFake::transaction('sale', '2026-12-10'),
    ]))]);

    expect(array_column(fetchEarnings(), 'externalId'))->toBe(['sale']);

    Log::shouldHaveReceived('warning')->with('fansapi.negative_amount_skipped', ['id' => 'refund', 'type' => 'message', 'amount_cents' => -1999]);
});

it('keeps a sale in another currency and logs it', function () {
    Log::spy();
    Http::fake(['*' => Http::response(FansApiFake::transactions([
        FansApiFake::transaction('euro', '2026-12-10', ['currency' => 'EUR']),
    ]))]);

    expect(fetchEarnings()[0]->currency)->toBe('EUR');

    Log::shouldHaveReceived('warning')->with('fansapi.other_currency', ['id' => 'euro', 'currency' => 'EUR']);
});

it('keeps a sale of an unknown type and logs it', function () {
    Log::spy();
    Http::fake(['*' => Http::response(FansApiFake::transactions([
        FansApiFake::transaction('tx', '2026-12-10', ['type' => 'brand_new']),
    ]))]);

    $earning = fetchEarnings()[0];

    expect($earning->type)->toBe(EarningType::Other)
        ->and($earning->rawType)->toBe('brand_new');

    Log::shouldHaveReceived('warning')->with('fansapi.unknown_earning_type', ['type' => 'brand_new']);
});

it('treats outages as temporary', function (int $status) {
    Http::fake(['*' => Http::response(['error' => 'Try later'], $status)]);

    expect(caughtFrom(fetchEarnings(...)))->toBeInstanceOf(TemporaryFailure::class);
})->with([408, 429, 500, 502, 503, 504]);

it('treats a lost connection as temporary', function () {
    Http::fake(['*' => Http::failedConnection()]);

    expect(caughtFrom(fetchEarnings(...)))->toBeInstanceOf(TemporaryFailure::class);
});

it('treats a page that is not JSON as temporary', function () {
    Http::fake(['*' => Http::response('<html>Maintenance</html>')]);

    expect(caughtFrom(fetchEarnings(...)))->toBeInstanceOf(TemporaryFailure::class);
});

it('keeps the whole error response so a failure can be explained', function () {
    $error = ['error' => 'VALIDATION_ERROR', 'message' => 'The end date field is required.'];
    Http::fake(['*' => Http::response($error, 422)]);

    expect(caughtFrom(fetchEarnings(...))->details())->toBe([
        'path' => 'acct_a/transactions',
        'query' => ['limit' => 100, 'startDate' => '2026-12-01 05:00:00'],
        'status' => 422,
        'body' => $error,
    ]);
});

it('keeps a shortened error page that is not JSON', function () {
    Http::fake(['*' => Http::response(str_repeat('x', 5000), 502)]);

    $body = caughtFrom(fetchEarnings(...))->details()['body'];

    expect($body)->toStartWith('xxx')
        ->and(strlen($body))->toBeLessThan(2100);
});

it('keeps which request could not reach the API', function () {
    Http::fake(['*' => Http::failedConnection()]);

    expect(caughtFrom(fetchEarnings(...))->details())->toBe([
        'path' => 'acct_a/transactions',
        'query' => ['limit' => 100, 'startDate' => '2026-12-01 05:00:00'],
    ]);
});

it('remembers how long a rate limit asks to wait', function () {
    Http::fake(['*' => Http::response(['error' => 'Too many'], 429, ['Retry-After' => '90'])]);

    expect(caughtFrom(fetchEarnings(...))->retryAfterSeconds)->toBe(90);
});

it('treats rejected requests as permanent', function (int $status) {
    Http::fake(['*' => Http::response(['error' => 'No'], $status)]);

    expect(caughtFrom(fetchEarnings(...)))->toBeInstanceOf(PermanentFailure::class);
})->with([400, 401, 402, 403, 404, 422]);

it('refuses a sale without an id instead of losing it silently', function () {
    Http::fake(['*' => Http::response(FansApiFake::transactions([
        FansApiFake::transaction('', '2026-12-10'),
    ]))]);

    expect(caughtFrom(fetchEarnings(...)))->toBeInstanceOf(PermanentFailure::class);
});

it('sends nothing while the API is disabled', function () {
    config(['fansapi.enabled' => false]);
    Http::fake();

    expect(caughtFrom(fetchEarnings(...)))->toBeInstanceOf(PermanentFailure::class);
    Http::assertNothingSent();
});

it('stops at the request limit', function () {
    Http::fake(['*' => Http::response(FansApiFake::transactions([]))]);
    app(FansApiClient::class)->limitRequests(1);

    fetchEarnings();

    expect(caughtFrom(fetchEarnings(...)))->toBeInstanceOf(RequestLimitReached::class);
    Http::assertSentCount(1);
});

it('shares the daily request limit between workers', function () {
    config(['fansapi.daily_request_limit' => 2]);
    Http::fake(['*' => Http::response(FansApiFake::transactions([]))]);

    foreach (range(1, 2) as $worker) {
        fetchEarnings();
        app()->forgetInstance(FansApiClient::class);
    }

    expect(caughtFrom(fetchEarnings(...)))->toBeInstanceOf(RequestLimitReached::class);
    Http::assertSentCount(2);
});

it('starts a new daily request limit at midnight in New York', function () {
    config(['fansapi.daily_request_limit' => 1]);
    Http::fake(['*' => Http::response(FansApiFake::transactions([]))]);

    $this->travelTo('2026-12-11 04:59:59');
    fetchEarnings();
    $this->travelTo('2026-12-11 05:00:00');
    fetchEarnings();

    Http::assertSentCount(2);
});

it('records raw responses without private account details', function () {
    Storage::fake('local');
    config(['fansapi.record_responses' => true]);
    Http::fake(['*' => Http::response([FansApiFake::account('acct_a')])]);

    app(FansApiClient::class)->accounts();

    $recorded = Storage::disk('local')->get(Storage::disk('local')->allFiles('fansapi')[0]);

    expect($recorded)->toContain('acct_a')
        ->not->toContain('private@example.com')
        ->not->toContain('127.0.0.1');
});
