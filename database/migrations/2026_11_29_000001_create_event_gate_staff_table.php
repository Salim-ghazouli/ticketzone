<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('event_gate_staff', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('staff_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('assigned_gate', 40);
            $table->timestamps();

            $table->unique(['event_id', 'staff_user_id'], 'uq_event_gate_staff_event_user');
            $table->index(['staff_user_id', 'event_id'], 'idx_event_gate_staff_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_gate_staff');
    }
};
