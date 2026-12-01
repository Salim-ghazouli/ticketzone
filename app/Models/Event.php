<?php
// app/Models/Event.php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EventStatus;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    protected $table = 'events';

    protected $fillable = [
        'organizer_user_id',
        'venue_id',
        'venue_layout_id',
        'category_id',
        'title',
        'description',
        'starts_at',
        'doors_open_at',
        'status',
        'resale_allowed',
        'max_resale_markup_ratio',
        'resale_cutoff_minutes',
        'max_holds_per_user',
        'snapshot_schema_version',
        'layout_snapshot_json',
        'anti_orphan_enabled',
    ];

    /**
     * @param Builder<Event> $query
     * @return Builder<Event>
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->whereIn('events.status', EventStatus::publiclyVisibleValues());
    }

    public function isPubliclyVisible(): bool
    {
        return in_array($this->status->value, EventStatus::publiclyVisibleValues(), true);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /**
     * @return BelongsTo<Venue, $this>
     */
    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class, 'venue_id');
    }

    /**
     * @return HasMany<EventTicketTier, $this>
     */
    public function ticketTiers(): HasMany
    {
        return $this->hasMany(EventTicketTier::class, 'event_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'doors_open_at' => 'immutable_datetime',
            'status' => EventStatus::class,
            'resale_allowed' => 'boolean',
            'max_resale_markup_ratio' => 'decimal:2',
            'resale_cutoff_minutes' => 'integer',
            'max_holds_per_user' => 'integer',
            'snapshot_schema_version' => 'integer',
            'layout_snapshot_json' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'anti_orphan_enabled' => 'boolean',
        ];
    }
}
