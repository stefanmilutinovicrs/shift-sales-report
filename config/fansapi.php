<?php

declare(strict_types=1);

return [
    'enabled' => (bool) env('FANSAPI_ENABLED', false),
    'base_url' => env('FANSAPI_BASE_URL', 'https://api.fansapi.com/api'),
    'key' => (string) env('FANSAPI_KEY', ''),
    'record_responses' => (bool) env('FANSAPI_RECORD_RESPONSES', false),
    'timeout_seconds' => (int) env('FANSAPI_TIMEOUT_SECONDS', 30),
    'jobs_per_minute' => (int) env('FANSAPI_JOBS_PER_MINUTE', 60),
    'page_size' => (int) env('FANSAPI_PAGE_SIZE', 100),
    'max_pages_per_run' => (int) env('FANSAPI_MAX_PAGES_PER_RUN', 50),
    'history_days' => (int) env('FANSAPI_HISTORY_DAYS', 30),
    'overlap_minutes' => (int) env('FANSAPI_OVERLAP_MINUTES', 60),
    'creators_refresh_hours' => (int) env('FANSAPI_CREATORS_REFRESH_HOURS', 6),
    'daily_request_limit' => is_numeric(env('FANSAPI_DAILY_REQUEST_LIMIT')) ? (int) env('FANSAPI_DAILY_REQUEST_LIMIT') : null,
    'chargebacks_refresh_hours' => (int) env('FANSAPI_CHARGEBACKS_REFRESH_HOURS', 24),
];
