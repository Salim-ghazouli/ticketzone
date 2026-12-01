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

    'payment' => [
        'voucher_ttl_minutes' => (int) env('PAYMENT_VOUCHER_TTL_MINUTES', 120),
        'reconciliation_chunk_size' => 100,
        'default_orders_per_page' => 15,
        'max_orders_per_page' => 50,
    ],
    'signing' => [
        'active_kid' => (string) env('TICKET_SIGNING_ACTIVE_KID', 'tz-key-2026-v1'),
        'private_key_base64' => (string) env('TICKET_SIGNING_PRIVATE_KEY_BASE64', ''),
        'public_key_base64' => (string) env('TICKET_SIGNING_PUBLIC_KEY_BASE64', ''),
    ],
    'stripe' => [
        'base_url' => (string) env('STRIPE_BASE_URL', 'https://api.stripe.com/v1'),
        'secret_key' => (string) env('STRIPE_SECRET_KEY', ''),
        'webhook_secret' => (string) env('STRIPE_WEBHOOK_SECRET', ''),
        'sandbox_currency' => strtolower((string) env('STRIPE_SANDBOX_CURRENCY', 'usd')),
        'syp_to_usd_rate' => (string) env('STRIPE_SYP_TO_USD_RATE', '15000'),
        'webhook_tolerance_seconds' => (int) env('STRIPE_WEBHOOK_TOLERANCE_SECONDS', 300),
    ],

    'gate' => [
        'max_clock_drift_ms' => (int) env('GATE_MAX_CLOCK_DRIFT_MS', 300000), // 5 minutes
        'max_sync_batch_size' => 500,
        'manifest_disk' => (string) env('GATE_MANIFEST_DISK', 'local'),
        'manifest_directory' => 'manifests',
    ],

    'booking' => [
        'hold_ttl_minutes' => (int) env('BOOKING_HOLD_TTL_MINUTES', 10),
        'platform_fee_rate' => (string) env('PLATFORM_FEE_RATE', '0.10'),
        'expired_release_chunk_size' => 200,
        'anti_orphan_enabled' => (bool) env('BOOKING_ANTI_ORPHAN_ENABLED', true),
        'max_suggest_seats' => 10,
    ],

    // config/ticketzone.php (أضف القسمين resale و notifications داخل المصفوفة المعادة)

    'resale' => [
        'platform_fee_rate' => (string) env('RESALE_PLATFORM_FEE_RATE', '0.05'),
        'default_per_page' => 15,
        'max_per_page' => 50,
    ],
    'waitlist' => [
        'offer_ttl_minutes' => (int) env('WAITLIST_OFFER_TTL_MINUTES', 15),
        'expire_batch_size' => 100,
    ],
    'notifications' => [
        'outbox_batch_size' => 100,
        'max_retries' => 3,
    ],
];
