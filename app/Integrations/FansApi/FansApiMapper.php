<?php

declare(strict_types=1);

namespace App\Integrations\FansApi;

use App\Domain\Earnings\Data\ChargebackData;
use App\Domain\Earnings\Data\EarningData;
use App\Domain\Earnings\Enums\EarningType;
use App\Integrations\FansApi\Data\AccountData;
use App\Integrations\FansApi\Data\EarningPage;
use App\Integrations\FansApi\Exceptions\PermanentFailure;
use Illuminate\Support\Facades\Log;

final class FansApiMapper
{
    public function account(Payload $account): AccountData
    {
        return new AccountData(
            id: $account->string('id'),
            name: $account->optionalString('display_name')
                ?? $account->optionalString('onlyfans_username')
                ?? $account->string('id'),
            isConnected: $account->boolean('is_authenticated'),
        );
    }

    public function earningPage(Payload $response): EarningPage
    {
        $data = $response->object('data');
        $hasMore = $data->boolean('hasMore');
        $nextMarker = $data->optionalString('nextMarker');

        if ($hasMore && $nextMarker === null) {
            throw PermanentFailure::unexpectedResponse('more pages announced without a marker');
        }

        return new EarningPage(
            earnings: array_map($this->earning(...), $data->list('list')),
            nextMarker: $hasMore ? $nextMarker : null,
        );
    }

    public function chargeback(Payload $chargeback): ChargebackData
    {
        $payment = $chargeback->object('payment');
        $rawType = $chargeback->string('paymentType');

        return new ChargebackData(
            externalId: $chargeback->string('id'),
            saleExternalId: $payment->string('id'),
            type: $this->earningType($rawType),
            rawType: $rawType,
            grossCents: $payment->cents('amount'),
            netCents: $payment->cents('net'),
            feeCents: $payment->cents('fee'),
            currency: $payment->string('currency'),
            status: $payment->optionalString('status'),
            saleOccurredAt: $payment->time('createdAt'),
            chargedBackAt: $chargeback->time('createdAt'),
        );
    }

    private function earning(Payload $transaction): EarningData
    {
        $rawType = $transaction->string('type');

        return new EarningData(
            externalId: $transaction->string('id'),
            type: $this->earningType($rawType),
            rawType: $rawType,
            grossCents: $transaction->cents('amount'),
            netCents: $transaction->cents('net'),
            feeCents: $transaction->cents('fee'),
            currency: $transaction->string('currency'),
            occurredAt: $transaction->time('createdAt'),
            status: $transaction->optionalString('status'),
            refundReason: $transaction->optionalString('refundReason'),
        );
    }

    private function earningType(string $rawType): EarningType
    {
        return match ($rawType) {
            'subs', 'subscribes', 'subscription', 'new_subscription', 'recurring_subscription' => EarningType::Subscription,
            'tip', 'tips' => EarningType::Tip,
            'message', 'messages', 'chat_messages' => EarningType::PpvMessage,
            'post', 'posts', 'stream', 'streams', 'other' => EarningType::Other,
            default => $this->unknownType($rawType),
        };
    }

    private function unknownType(string $rawType): EarningType
    {
        Log::warning('fansapi.unknown_earning_type', ['type' => $rawType]);

        return EarningType::Other;
    }
}
