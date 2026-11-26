<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (class_exists(AdminUserSeeder::class)) {
            $this->call(AdminUserSeeder::class);
        }

        if (! app()->isProduction()) {
            $this->call(DemoTestDataSeeder::class);
        }
    }
}
