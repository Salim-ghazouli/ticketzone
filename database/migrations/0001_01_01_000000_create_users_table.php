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
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('phone', 25)->unique('uq_users_phone');
            $table->timestamp('phone_verified_at')->nullable();
            $table->string('password_hash', 255);
            $table->enum('role', [
                'customer',
                'organizer',
                'venue_owner',
                'gate_staff',
                'payment_agent',
                'admin',
            ])->default('customer');
            $table->unsignedSmallInteger('preferences_schema_version')->default(1);
            $table->json('preferences_json')->nullable();
            $table->enum('status', ['active', 'suspended'])->default('active');
            $table->timestamps();

            $table->index(['role', 'status'], 'idx_users_role_status');
        });

        Schema::create('otp_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->string('phone', 25);
            $table->char('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['phone', 'expires_at'], 'idx_otp_phone_expires');
        });

        DB::statement('ALTER TABLE otp_codes ADD CONSTRAINT chk_otp_attempts CHECK (attempts BETWEEN 0 AND 5)');

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->string('action', 80);
            $table->string('entity_type', 80);
            $table->string('entity_id', 64);
            $table->unsignedSmallInteger('metadata_schema_version')->default(1);
            $table->json('metadata_json')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['entity_type', 'entity_id', 'created_at'], 'idx_audit_entity');
            $table->index(['actor_user_id', 'created_at'], 'idx_audit_actor');
        });

        // Enforce strict Append-Only immutability at the database engine level
        DB::unprepared("
            CREATE TRIGGER trg_audit_logs_no_update BEFORE UPDATE ON audit_logs
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only: UPDATE forbidden';
        ");
        DB::unprepared("
            CREATE TRIGGER trg_audit_logs_no_delete BEFORE DELETE ON audit_logs
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only: DELETE forbidden';
        ");
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_audit_logs_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_audit_logs_no_update');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('otp_codes');
        Schema::dropIfExists('users');
    }
};
