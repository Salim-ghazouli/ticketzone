<?php
// app/Models/Seat.php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Seat extends Model
{
    public $timestamps = false;

    protected $table = 'seats';

    protected $fillable = [
        'venue_layout_id',
        'section_code',
        'row_label',
        'seat_index_in_row',
        'seat_number',
        'x_coord',
        'y_coord',
        'quality_score',
    ];

    /**
     * @return BelongsTo<VenueLayout, $this>
     */
    public function layout(): BelongsTo
    {
        return $this->belongsTo(VenueLayout::class, 'venue_layout_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seat_index_in_row' => 'integer',
            'x_coord' => 'float',
            'y_coord' => 'float',
            'quality_score' => 'decimal:3',
        ];
    }
}
