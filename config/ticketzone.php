<?php
// config/ticketzone.php

declare(strict_types=1);

return [
    'otp' => [
        'length' => 6,
        'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 5),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
    ],
    'auth' => [
        'token_ttl_minutes' => (int) env('SANCTUM_TOKEN_TTL_MINUTES', 43200),
    ],
    'booking' => [
        'hold_ttl_minutes' => (int) env('BOOKING_HOLD_TTL_MINUTES', 10),
    ],
    'waitlist' => [
        'offer_ttl_minutes' => (int) env('WAITLIST_OFFER_TTL_MINUTES', 15),
    ],
];
