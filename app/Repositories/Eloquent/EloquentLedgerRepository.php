<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\DTOs\Payment\LedgerLineData;
use App\Enums\LedgerAccountType;
use App\Enums\LedgerOwnerType;
use App\Enums\LedgerTransactionType;
use App\Repositories\Contracts\LedgerRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class EloquentLedgerRepository implements LedgerRepositoryInterface
{
    public function firstOrCreateAccountId(
        LedgerOwnerType $ownerType,
        ?int $ownerUserId,
        LedgerAccountType $accountType,
        string $currency,
    ): int {
        $existing = DB::table('ledger_accounts')
            ->select(['id'])
            ->where('owner_type', $ownerType->value)
            ->where('account_type', $accountType->value)
            ->where('currency', $currency)
            ->when(
                $ownerUserId === null,
                static fn ($q) => $q->whereNull('owner_user_id'),
                static fn ($q) => $q->where('owner_user_id', $ownerUserId),
            )
            ->first();

        if ($existing !== null) {
            return (int) $existing->id;
        }

        $now = CarbonImmutable::now('UTC');

        return DB::table('ledger_accounts')->insertGetId([
            'owner_user_id' => $ownerUserId,
            'owner_type' => $ownerType->value,
            'account_type' => $accountType->value,
            'currency' => $currency,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function transactionExistsByIdempotencyKey(string $idempotencyKey): bool
    {
        return DB::table('ledger_transactions')
            ->where('idempotency_key', $idempotencyKey)
            ->exists();
    }

    /**
     * @param list<LedgerLineData> $lines
     */
    public function appendBalancedTransaction(
        int $orderId,
        ?int $paymentId,
        ?int $refundId,
        LedgerTransactionType $txType,
        string $idempotencyKey,
        array $lines,
    ): int {
        $now = CarbonImmutable::now('UTC');

        $txId = DB::table('ledger_transactions')->insertGetId([
            'order_id' => $orderId,
            'payment_id' => $paymentId,
            'refund_id' => $refundId,
            'tx_type' => $txType->value,
            'idempotency_key' => $idempotencyKey,
            'created_at' => $now,
        ]);

        $rows = [];
        foreach ($lines as $line) {
            $rows[] = [
                'ledger_transaction_id' => $txId,
                'account_id' => $line->accountId,
                'direction' => $line->direction->value,
                'amount' => $line->amount,
                'created_at' => $now,
            ];
        }

        DB::table('ledger_entries')->insert($rows);

        return $txId;
    }
}
