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
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')
                ->constrained('orders')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->enum('gateway_adapter', ['mock', 'voucher', 'sandbox']);
            $table->char('currency', 3)->default('SYP');
            $table->decimal('amount', 12, 2);
            $table->enum('status', ['initiated', 'succeeded', 'failed', 'refunded'])->default('initiated');
            $table->string('idempotency_key', 100)->unique('uq_payments_idempotency');
            $table->string('provider_ref', 120)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->timestamps();

            // Webhook deduplication constraint (F-04 closure)
            $table->unique(['gateway_adapter', 'provider_ref'], 'uq_payments_provider');
            $table->index(['status', 'reconciled_at'], 'idx_payments_reconcile');
        });

        DB::statement('ALTER TABLE payments ADD CONSTRAINT chk_payments_amount CHECK (amount >= 0)');

        Schema::create('payment_vouchers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')
                ->unique('uq_vouchers_payment')
                ->constrained('payments')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->string('voucher_code', 40)->unique('uq_vouchers_code');
            $table->foreignId('confirmed_by_agent_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->timestamp('expires_at');
            $table->timestamp('redeemed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')
                ->constrained('payments')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->char('currency', 3)->default('SYP');
            $table->decimal('amount', 12, 2);
            $table->enum('reason', ['hold_expired', 'transfer_failed', 'event_cancelled']);
            $table->enum('status', ['pending', 'succeeded', 'failed'])->default('pending');
            $table->string('idempotency_key', 100)->unique('uq_refunds_idempotency');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE refunds ADD CONSTRAINT chk_refunds_amount CHECK (amount > 0)');

        Schema::create('ledger_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->enum('owner_type', ['system', 'organizer', 'user', 'gateway']);
            $table->enum('account_type', ['gateway', 'escrow', 'organizer', 'seller', 'revenue']);
            $table->char('currency', 3)->default('SYP');
            $table->timestamps();

            $table->index(['owner_type', 'owner_user_id', 'account_type', 'currency'], 'idx_ledger_accounts_lookup');
        });

        Schema::create('ledger_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')
                ->constrained('orders')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('payment_id')
                ->nullable()
                ->constrained('payments')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('refund_id')
                ->nullable()
                ->constrained('refunds')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->enum('tx_type', ['primary_sale', 'escrow_hold', 'resale_settle', 'refund']);
            $table->string('idempotency_key', 100)->unique('uq_ledger_tx_idempotency');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ledger_transaction_id')
                ->constrained('ledger_transactions')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreignId('account_id')
                ->constrained('ledger_accounts')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->enum('direction', ['debit', 'credit']);
            $table->decimal('amount', 12, 2);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['account_id', 'direction'], 'idx_ledger_entries_account');
        });

        DB::statement('ALTER TABLE ledger_entries ADD CONSTRAINT chk_ledger_amt CHECK (amount > 0)');

        // Enforce strict Append-Only immutability on financial ledger entries
        DB::unprepared("
            CREATE TRIGGER trg_ledger_entries_no_update BEFORE UPDATE ON ledger_entries
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ledger_entries is append-only: UPDATE forbidden';
        ");
        DB::unprepared("
            CREATE TRIGGER trg_ledger_entries_no_delete BEFORE DELETE ON ledger_entries
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ledger_entries is append-only: DELETE forbidden';
        ");
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_ledger_entries_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_ledger_entries_no_update');
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('ledger_transactions');
        Schema::dropIfExists('ledger_accounts');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payment_vouchers');
        Schema::dropIfExists('payments');
    }
};
