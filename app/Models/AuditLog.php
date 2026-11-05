<?php
// app/Models/AuditLog.php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class AuditLog extends Model
{
    public $timestamps = false;

    protected $table = 'audit_logs';

    protected $fillable = [
        'actor_user_id',
        'action',
        'entity_type',
        'entity_id',
        'metadata_schema_version',
        'metadata_json',
        'ip_address',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata_schema_version' => 'integer',
            'metadata_json' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
