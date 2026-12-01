<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ResaleListingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ResaleListing extends Model
{
    protected $table = 'resale_listings';

    protected $fillable = [
        'ticket_id',
        'ticket_version_snapshot',
        'seller_user_id',
        'currency',
        'asking_price',
        'status',
        'locked_by_buyer_user_id',
        'lock_expires_at',
    ];

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ticket_version_snapshot' => 'integer',
            'asking_price' => 'decimal:2',
            'status' => ResaleListingStatus::class,
            'lock_expires_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
