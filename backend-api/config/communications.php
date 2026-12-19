<?php

return [
    'email_enabled' => env('COMMUNICATIONS_EMAIL_ENABLED', false),
    'restricted_smtp' => env('COMMUNICATIONS_RESTRICT_SMTP', env('RENDER', false)),
    'frontend_url' => rtrim(env('COMMUNICATIONS_FRONTEND_URL', ''), '/'),
    'verification_days' => (int) env('COMMUNICATIONS_VERIFICATION_DAYS', 365),
    'pickup_hours' => (int) env('COMMUNICATIONS_PICKUP_HOURS', 24),
    'return_hours' => (int) env('COMMUNICATIONS_RETURN_HOURS', 24),
    'overdue_hours' => (int) env('COMMUNICATIONS_OVERDUE_HOURS', 24),
    'max_overdue_reminders' => (int) env('COMMUNICATIONS_MAX_OVERDUE_REMINDERS', 3),
    'disk' => 'customer_communications',
];
