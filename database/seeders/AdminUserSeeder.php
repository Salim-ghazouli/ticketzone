<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

final class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $now = CarbonImmutable::now('UTC');

        User::query()->updateOrCreate(
            ['phone' => (string) env('ADMIN_PHONE', '+963980000001')],
            [
                'name' => (string) env('ADMIN_NAME', 'System Admin'),
                'password_hash' => Hash::make((string) env('ADMIN_PASSWORD', 'Admin@123456')),
                'role' => UserRole::Admin,
                'status' => UserStatus::Active,
                'phone_verified_at' => $now,
            ],
        );
    }
}
