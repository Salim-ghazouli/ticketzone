<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentGatewayAdapter;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class Payment extends Model
{
    protected $table = 'payments';

    protected $fillable = [
        'order_id',
        'gateway_adapter',
        'currency',
        'amount',
        'status',
        'idempotency_key',
        'provider_ref',
        'confirmed_at',
        'reconciled_at',
    ];

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    /**
     * @return HasOne<PaymentVoucher, $this>
     */
    public function voucher(): HasOne
    {
        return $this->hasOne(PaymentVoucher::class, 'payment_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gateway_adapter' => PaymentGatewayAdapter::class,
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'confirmed_at' => 'immutable_datetime',
            'reconciled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
