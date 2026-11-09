<?php
// app/Models/EventTicketTier.php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\EventTicketTierFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class EventTicketTier extends Model
{
    /** @use HasFactory<EventTicketTierFactory> */
    use HasFactory;

    protected $table = 'event_ticket_tiers';

    protected $fillable = [
        'event_id',
        'name',
        'currency',
        'price',
        'max_resale_price',
        'assigned_gate',
    ];

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'max_resale_price' => 'decimal:2',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
