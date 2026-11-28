<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Ticket extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'tickets';

    protected $fillable = [
        'id',
        'event_id',
        'event_seat_id',
        'owner_user_id',
        'current_order_id',
        'version',
        'status',
        'assigned_gate',
        'kid',
        'qr_signature',
        'used_at',
    ];

    public function canonicalQrPayload(): string
    {
        return sprintf('%s|%d|%d|%s', $this->id, $this->version, $this->event_id, $this->kid);
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    /**
     * @return BelongsTo<EventSeat, $this>
     */
    public function eventSeat(): BelongsTo
    {
        return $this->belongsTo(EventSeat::class, 'event_seat_id');
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function currentOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'current_order_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'status' => TicketStatus::class,
            'used_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
