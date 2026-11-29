<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class GateManifest extends Model
{
    public $timestamps = false;

    protected $table = 'gate_manifests';

    protected $fillable = [
        'event_id',
        'kid',
        'manifest_version',
        'storage_path',
        'file_size_bytes',
        'payload_hash',
        'server_signature',
        'generated_at',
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
            'manifest_version' => 'integer',
            'file_size_bytes' => 'integer',
            'generated_at' => 'immutable_datetime',
        ];
    }
}
