<?php
// app/Models/EventSeat.php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EventSeatStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class EventSeat extends Model
{
    protected $table = 'event_seats';

    protected $fillable = [
        'event_id',
        'seat_id',
        'tier_id',
        'row_label',
        'seat_index_in_row',
        'price',
        'status',
        'held_by_user_id',
        'hold_token',
        'hold_expires_at',
        'version',
    ];

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    /**
     * @return BelongsTo<EventTicketTier, $this>
     */
    public function tier(): BelongsTo
    {
        return $this->belongsTo(EventTicketTier::class, 'tier_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seat_index_in_row' => 'integer',
            'price' => 'decimal:2',
            'status' => EventSeatStatus::class,
            'hold_expires_at' => 'immutable_datetime',
            'version' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
