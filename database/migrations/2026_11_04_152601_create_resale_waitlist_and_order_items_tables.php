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
        Schema::create('resale_listings', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('ticket_id')
                ->constrained('tickets')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->unsignedInteger('ticket_version_snapshot');
            $table->foreignId('seller_user_id')
                ->constrained('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->char('currency', 3)->default('SYP');
            $table->decimal('asking_price', 12, 2);
            $table->enum('status', [
                'active',
                'reserved_waitlist',
                'pending_sale',
                'sold',
                'cancelled',
            ])->default('active');
            $table->tinyInteger('active_listing_lock')
                ->virtualAs("IF(status IN ('active', 'reserved_waitlist', 'pending_sale'), 1, NULL)")
                ->nullable();
            $table->foreignId('locked_by_buyer_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->timestamp('lock_expires_at')->nullable();
            $table->timestamps();

            $table->unique(['ticket_id', 'active_listing_lock'], 'uq_resale_active_ticket');
            $table->index(['status', 'lock_expires_at'], 'idx_resale_expiry');
        });

        DB::statement('ALTER TABLE resale_listings ADD CONSTRAINT chk_resale_asking_price CHECK (asking_price > 0)');

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')
                ->constrained('orders')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('event_seat_id')
                ->constrained('event_seats')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('resale_listing_id')
                ->nullable()
                ->constrained('resale_listings')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('recipient_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->decimal('unit_price', 12, 2);
            $table->timestamps();

            $table->unique(['order_id', 'event_seat_id'], 'uq_order_items_seat');
        });

        DB::statement('ALTER TABLE order_items ADD CONSTRAINT chk_order_items_price CHECK (unit_price >= 0)');

        Schema::create('waitlist_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')
                ->constrained('events')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('tier_id')
                ->constrained('event_ticket_tiers')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->enum('status', ['waiting', 'offered', 'fulfilled', 'expired'])->default('waiting');
            $table->tinyInteger('active_wait_lock')
                ->virtualAs("IF(status IN ('waiting', 'offered'), 1, NULL)")
                ->nullable();
            $table->foreignId('offered_listing_id')
                ->nullable()
                ->constrained('resale_listings')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->timestamp('offer_expires_at')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'tier_id', 'user_id', 'active_wait_lock'], 'uq_waitlist_active_user');
            $table->index(['event_id', 'tier_id', 'status', 'created_at'], 'idx_waitlist_fifo');
        });

        Schema::create('notification_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('waitlist_entry_id')
                ->nullable()
                ->constrained('waitlist_entries')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->enum('channel', ['push', 'sms']);
            $table->enum('status', ['pending', 'sent', 'failed'])->default('pending');
            $table->unsignedTinyInteger('retry_count')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'retry_count', 'created_at'], 'idx_notifications_outbox');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('waitlist_entries');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('resale_listings');
    }
};
