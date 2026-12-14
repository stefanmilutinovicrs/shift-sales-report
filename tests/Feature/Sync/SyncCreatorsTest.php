<?php

declare(strict_types=1);

use App\Domain\Earnings\Models\Creator;
use App\Domain\Sync\Actions\SyncCreators;
use Database\Factories\CreatorFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Support\FansApiFake;

it('mirrors the connected accounts', function () {
    CreatorFactory::new()->createOne(['external_id' => 'acct_a', 'name' => 'Old name']);
    CreatorFactory::new()->createOne(['external_id' => 'acct_removed', 'name' => 'Cleo']);
    Http::fake(['*' => Http::response([
        FansApiFake::account('acct_a', 'Anna'),
        FansApiFake::account('acct_b', 'Bella', connected: false),
    ])]);

    app(SyncCreators::class)->handle();

    expect(Creator::orderBy('external_id')->get(['external_id', 'name', 'is_connected'])->toArray())->toBe([
        ['external_id' => 'acct_a', 'name' => 'Anna', 'is_connected' => true],
        ['external_id' => 'acct_b', 'name' => 'Bella', 'is_connected' => false],
        ['external_id' => 'acct_removed', 'name' => 'Cleo', 'is_connected' => false],
    ]);
});

it('disconnects nobody when the account list comes back empty', function () {
    Log::spy();
    CreatorFactory::new()->createOne(['external_id' => 'acct_a']);
    Http::fake(['*' => Http::response([])]);

    app(SyncCreators::class)->handle();

    expect(Creator::sole()->is_connected)->toBeTrue();
    Log::shouldHaveReceived('warning')->with('fansapi.empty_account_list');
});
