<?php

declare(strict_types=1);

namespace App\Jobs\Payment;

use App\Enums\OrderStatus;
use App\Exceptions\Domain\HoldExpiredException;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\PaymentRepositoryInterface;
use App\Services\Payment\SettleOrderPaymentService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

final class PaymentReconciliationJob implements ShouldQueue
{
    use Queueable;

    public function handle(
        PaymentRepositoryInterface $payments,
        OrderRepositoryInterface $orders,
        SettleOrderPaymentService $settlement,
        ConfigRepository $config,
    ): void {
        $limit = (int) $config->get('ticketzone.payment.reconciliation_chunk_size', 100);
        $unreconciled = $payments->findUnreconciledSucceededPayments($limit);
        $now = CarbonImmutable::now('UTC');

        foreach ($unreconciled as $payment) {
            DB::transaction(static function () use ($payment, $orders, $payments, $settlement, $now): void {
                $order = $orders->findByIdWithItemsForUpdate($payment->order_id);

                if ($order === null || $order->status === OrderStatus::Paid) {
                    $payments->markReconciledAtomically($payment->id, $now);

                    return;
                }

                try {
                    $settlement->settlePaidOrder($order, $payment, null, null, $now);
                } catch (HoldExpiredException) {
                    $settlement->autoRefundExpiredPayment($order, $payment, $now);
                }
            });
        }
    }
}
