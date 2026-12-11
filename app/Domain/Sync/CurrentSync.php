<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

final class CurrentSync
{
    private const string CONTEXT_KEY = 'sync_id';

    public function start(): void
    {
        Context::add(self::CONTEXT_KEY, (string) Str::uuid7());
    }

    public function id(): ?string
    {
        $id = Context::get(self::CONTEXT_KEY);

        return is_string($id) ? $id : null;
    }
}
