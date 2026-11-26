<?php
// config/ticketzone.php (تحديث ملف الإعدادات بإضافة قسم catalog)

declare(strict_types=1);

return [
    'organizer' => [
        'seat_insert_chunk_size' => 500,
        'default_tickets_per_page' => 20,
        'max_tickets_per_page' => 100,
    ],
    'otp' => [
        'length' => 6,
        'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 5),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
    ],
    'auth' => [
        'token_ttl_minutes' => (int) env('SANCTUM_TOKEN_TTL_MINUTES', 43200),
    ],
    'catalog' => [
        'default_per_page' => 15,
        'max_per_page' => 50,
        'preferences_schema_version' => 1,
        'ranking_weights' => [
            'category_match' => 40,
            'city_match' => 30,
            'budget_match' => 20,
        ],
    ],
    'booking' => [
        'hold_ttl_minutes' => (int) env('BOOKING_HOLD_TTL_MINUTES', 10),
        'platform_fee_rate' => (string) env('PLATFORM_FEE_RATE', '0.10'),
        'expired_release_chunk_size' => 200,
    ],
    'waitlist' => [
        'offer_ttl_minutes' => (int) env('WAITLIST_OFFER_TTL_MINUTES', 15),
    ],
];
