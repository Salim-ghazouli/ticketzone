<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_logs', static function (Blueprint $table): void {
            if (! Schema::hasColumn('notification_logs', 'type')) {
                $table->string('type', 40)->default('general')->after('waitlist_entry_id');
            }

            if (! Schema::hasColumn('notification_logs', 'payload_json')) {
                $table->json('payload_json')->nullable()->after('type');
            }

            if (! Schema::hasColumn('notification_logs', 'read_at')) {
                $table->timestamp('read_at')->nullable()->after('status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('notification_logs', static function (Blueprint $table): void {
            $cols = [];
            foreach (['type', 'payload_json', 'read_at'] as $col) {
                if (Schema::hasColumn('notification_logs', $col)) {
                    $cols[] = $col;
                }
            }

            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
