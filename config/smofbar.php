<?php

return [
    'onboarding' => env('AUTH_ONBOARDING', 'temp_password'),
    'absolute_hours' => (int) env('SESSION_ABSOLUTE_HOURS', 8),
    'max_failed' => (int) env('AUTH_MAX_FAILED', 5),
    'lock_minutes' => (int) env('AUTH_LOCK_MINUTES', 15),
    'frontend_url' => env('FRONTEND_URL', env('APP_URL', 'http://localhost:5173')),
];
