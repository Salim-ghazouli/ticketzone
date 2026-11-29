<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GateDeviceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class GateDevice extends Model
{
    protected $table = 'gate_devices';

    protected $fillable = [
        'event_id',
        'staff_user_id',
        'assigned_gate',
        'device_token_hash',
        'clock_drift_ms',
        'last_manifest_version',
        'status',
    ];

    protected $hidden = [
        'device_token_hash',
    ];

    public function isActive(): bool
    {
        return $this->status === GateDeviceStatus::Active;
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function staffUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_user_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'clock_drift_ms' => 'integer',
            'last_manifest_version' => 'integer',
            'status' => GateDeviceStatus::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
