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
        Schema::create('signing_keys', function (Blueprint $table): void {
            $table->string('kid', 64)->primary();
            // Stores Ed25519 public key only; private key resides strictly in ENV/KMS
            $table->string('public_key', 128);
            $table->enum('status', ['active', 'grace', 'revoked'])->default('active');
            $table->timestamps();
        });

        Schema::create('tickets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('event_id')
                ->constrained('events')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('event_seat_id')
                ->constrained('event_seats')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('owner_user_id')
                ->constrained('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('current_order_id')
                ->constrained('orders')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->unsignedInteger('version')->default(1);
            $table->enum('status', ['valid', 'listed', 'pending_sale', 'used', 'revoked'])->default('valid');
            $table->tinyInteger('active_seat_lock')
                ->virtualAs("IF(status != 'revoked', 1, NULL)")
                ->nullable();
            $table->string('assigned_gate', 40);
            $table->string('kid', 64);
            $table->string('qr_signature', 255);
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->foreign('kid', 'fk_tickets_signing_key')
                ->references('kid')
                ->on('signing_keys')
                ->restrictOnDelete()
                ->restrictOnUpdate();

            $table->unique(['event_seat_id', 'active_seat_lock'], 'uq_tickets_active_seat');
            $table->index(['owner_user_id', 'status'], 'idx_tickets_owner');
            $table->index(['event_id', 'version'], 'idx_tickets_manifest');
        });

        DB::statement("
            ALTER TABLE tickets
            ADD CONSTRAINT chk_tickets_version CHECK (version >= 1),
            ADD CONSTRAINT chk_tickets_used_timestamp CHECK (
                (status = 'used' AND used_at IS NOT NULL)
                OR (status != 'used' AND used_at IS NULL)
            )
        ");

        Schema::create('ticket_ownership_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('ticket_id')
                ->constrained('tickets')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('from_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('to_user_id')
                ->constrained('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('order_id')
                ->constrained('orders')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->unsignedInteger('new_version');
            $table->timestamp('transferred_at')->useCurrent();

            $table->unique(['ticket_id', 'new_version'], 'uq_ticket_history_version');
        });

        DB::unprepared("
            CREATE TRIGGER trg_ticket_history_bi_rules BEFORE INSERT ON ticket_ownership_history
            FOR EACH ROW BEGIN
                IF (NEW.new_version = 1 AND NEW.from_user_id IS NOT NULL)
                   OR (NEW.new_version > 1 AND NEW.from_user_id IS NULL) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'from_user_id must be NULL only on initial version 1';
                END IF;
            END;
        ");
        DB::unprepared("
            CREATE TRIGGER trg_ticket_history_no_update BEFORE UPDATE ON ticket_ownership_history
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ticket_ownership_history is immutable';
        ");
        DB::unprepared("
            CREATE TRIGGER trg_ticket_history_no_delete BEFORE DELETE ON ticket_ownership_history
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ticket_ownership_history is immutable';
        ");

        Schema::create('gate_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')
                ->constrained('events')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('staff_user_id')
                ->constrained('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->string('assigned_gate', 40);
            $table->char('device_token_hash', 64);
            $table->integer('clock_drift_ms')->default(0);
            $table->unsignedInteger('last_manifest_version')->default(0);
            $table->enum('status', ['active', 'revoked'])->default('active');
            $table->timestamps();

            $table->unique(['event_id', 'device_token_hash'], 'uq_gate_devices_token');
        });

        Schema::create('gate_manifests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')
                ->constrained('events')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->string('kid', 64);
            $table->unsignedInteger('manifest_version');
            $table->string('storage_path', 255);
            $table->unsignedBigInteger('file_size_bytes');
            $table->char('payload_hash', 64);
            $table->string('server_signature', 255);
            $table->timestamp('generated_at')->useCurrent();

            $table->foreign('kid', 'fk_manifests_signing_key')
                ->references('kid')
                ->on('signing_keys')
                ->restrictOnDelete()
                ->restrictOnUpdate();

            $table->unique(['event_id', 'manifest_version'], 'uq_gate_manifests_version');
        });

        DB::statement('ALTER TABLE gate_manifests ADD CONSTRAINT chk_manifests_ver CHECK (manifest_version >= 1)');

        Schema::create('gate_scans', function (Blueprint $table): void {
            $table->id();
            $table->uuid('scan_uuid')->unique('uq_gate_scans_uuid');
            $table->foreignUuid('ticket_id')
                ->constrained('tickets')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->unsignedInteger('scanned_version');
            $table->foreignId('gate_device_id')
                ->constrained('gate_devices')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->enum('local_result', ['accepted', 'rejected']);
            $table->boolean('is_duplicate_conflict')->default(false);
            $table->timestamp('scanned_at');
            $table->timestamp('synced_at')->useCurrent();

            $table->index(['ticket_id', 'scanned_version'], 'idx_gate_scans_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gate_scans');
        Schema::dropIfExists('gate_manifests');
        Schema::dropIfExists('gate_devices');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_ticket_history_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_ticket_history_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_ticket_history_bi_rules');
        Schema::dropIfExists('ticket_ownership_history');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('signing_keys');
    }
};
