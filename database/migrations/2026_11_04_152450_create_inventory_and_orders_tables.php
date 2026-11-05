<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_seats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')
                ->constrained('events')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('seat_id')
                ->constrained('seats')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('tier_id')
                ->constrained('event_ticket_tiers')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->string('row_label', 20);
            $table->integer('seat_index_in_row');
            $table->decimal('price', 12, 2);
            $table->enum('status', ['available', 'held', 'sold', 'blocked'])->default('available');
            $table->foreignId('held_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->string('hold_token', 64)->nullable();
            $table->timestamp('hold_expires_at')->nullable();
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['event_id', 'seat_id'], 'uq_event_seats_pair');
            $table->index(['event_id', 'status', 'hold_expires_at'], 'idx_event_seats_expiry');
            $table->index(['event_id', 'row_label', 'seat_index_in_row'], 'idx_event_seats_row');
        });

        DB::statement("
            ALTER TABLE event_seats
            ADD CONSTRAINT chk_event_seats_price_idx CHECK (price >= 0 AND seat_index_in_row >= 0),
            ADD CONSTRAINT chk_event_seats_hold_fields CHECK (
                (status = 'held' AND hold_token IS NOT NULL AND hold_expires_at IS NOT NULL)
                OR (status IN ('available', 'sold', 'blocked') AND hold_token IS NULL AND hold_expires_at IS NULL)
            )
        ");

        DB::unprepared("
            CREATE TRIGGER trg_event_seats_bi_holder BEFORE INSERT ON event_seats
            FOR EACH ROW BEGIN
                IF (NEW.status = 'held' AND NEW.held_by_user_id IS NULL)
                   OR (NEW.status != 'held' AND NEW.held_by_user_id IS NOT NULL) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'held_by_user_id must match held status';
                END IF;
            END;
        ");
        DB::unprepared("
            CREATE TRIGGER trg_event_seats_bu_holder BEFORE UPDATE ON event_seats
            FOR EACH ROW BEGIN
                IF (NEW.status = 'held' AND NEW.held_by_user_id IS NULL)
                   OR (NEW.status != 'held' AND NEW.held_by_user_id IS NOT NULL) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'held_by_user_id must match held status';
                END IF;
            END;
        ");

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('buyer_user_id')
                ->constrained('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('event_id')
                ->constrained('events')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->enum('order_type', ['primary', 'resale']);
            $table->enum('status', [
                'pending',
                'awaiting_voucher',
                'paid',
                'expired',
                'cancelled',
                'failed',
                'refunded',
            ])->default('pending');
            $table->char('currency', 3)->default('SYP');
            $table->decimal('total_amount', 12, 2);
            $table->decimal('platform_fee', 12, 2)->default('0.00');
            $table->string('idempotency_key', 100)->unique('uq_orders_idempotency');
            $table->string('hold_token', 64)->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['buyer_user_id', 'created_at'], 'idx_orders_buyer');
            $table->index(['status', 'expires_at'], 'idx_orders_expiry');
        });

        DB::statement('
            ALTER TABLE orders
            ADD CONSTRAINT chk_orders_totals CHECK (total_amount >= 0 AND platform_fee >= 0 AND platform_fee <= total_amount)
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_event_seats_bu_holder');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_event_seats_bi_holder');
        Schema::dropIfExists('event_seats');
    }
};
