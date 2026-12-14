<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Reporting\Queries\ReportVersion;
use Illuminate\Http\JsonResponse;

final class ReportVersionController
{
    public function __invoke(ReportVersion $reportVersion): JsonResponse
    {
        return response()
            ->json(['version' => $reportVersion->current()])
            ->header('Cache-Control', 'no-store');
    }
}
