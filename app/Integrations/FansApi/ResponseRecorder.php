<?php

declare(strict_types=1);

namespace App\Integrations\FansApi;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ResponseRecorder
{
    public function record(string $path, array $body): void
    {
        if (! config()->boolean('fansapi.record_responses')) {
            return;
        }

        $file = sprintf('fansapi/%s-%s.json', now()->format('Ymd-His-u'), Str::slug(str_replace('/', ' ', $path)));

        Storage::disk('local')->put($file, json_encode($this->withoutAccountDetails($body), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    private function withoutAccountDetails(array $body): array
    {
        return array_map(
            fn (mixed $item): mixed => is_array($item)
                ? Arr::except($item, ['onlyfans_user_data', 'onlyfans_email'])
                : $item,
            $body,
        );
    }
}
