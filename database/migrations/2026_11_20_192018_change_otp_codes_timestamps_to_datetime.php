<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('otp_codes', function (Blueprint $table): void {
            $table->dateTime('expires_at')->change();
            $table->dateTime('verified_at')->nullable()->change();
            $table->dateTime('created_at')->change();
        });
    }

    public function down(): void
    {
        Schema::table('otp_codes', function (Blueprint $table): void {
            $table->timestamp('expires_at')->change();
            $table->timestamp('verified_at')->nullable()->change();
            $table->timestamp('created_at')->change();
        });
    }
};
