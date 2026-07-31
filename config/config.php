<?php

declare(strict_types=1);

return [
    'base_url' => env('FILAMENT_TEST_BASE_URL', env('APP_URL', 'http://localhost')),
    'timeout_ms' => (int) env('FILAMENT_TEST_TIMEOUT_MS', 60000),
    'navigation_timeout_ms' => (int) env('FILAMENT_TEST_NAVIGATION_TIMEOUT_MS', 20000),
    'ignore_https_errors' => (bool) env('FILAMENT_TEST_IGNORE_HTTPS_ERRORS', true),
    'authenticated_selector' => env('FILAMENT_TEST_AUTHENTICATED_SELECTOR', '.fi-user-menu-trigger'),
];
