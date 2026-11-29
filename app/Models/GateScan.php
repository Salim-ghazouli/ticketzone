<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GateScanResult;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class GateScan extends Model
{
    public $timestamps = false;

    protected $table = 'gate_scans';

    protected $fillable = [
        'scan_uuid',
        'ticket_id',
        'scanned_version',
        'gate_device_id',
        'local_result',
        'is_duplicate_conflict',
        'scanned_at',
        'synced_at',
    ];

    /**
     * @return BelongsTo<GateDevice, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(GateDevice::class, 'gate_device_id');
    }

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
            'scanned_version' => 'integer',
            'local_result' => GateScanResult::class,
            'is_duplicate_conflict' => 'boolean',
            'scanned_at' => 'immutable_datetime',
            'synced_at' => 'immutable_datetime',
        ];
    }
}
