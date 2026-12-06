<?php

declare(strict_types=1);

namespace App\Http\Resources\Venue;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class VenueLayoutSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var object $r */
        $r = $this->resource;
        $sectionsRaw = isset($r->section_codes) && is_string($r->section_codes) && $r->section_codes !== ''
            ? explode(',', $r->section_codes)
            : [];

        $schema = is_string($r->layout_schema_json)
            ? json_decode($r->layout_schema_json, true)
            : $r->layout_schema_json;

        return [
            'id' => (int) $r->id,
            'venue_id' => (int) $r->venue_id,
            'version' => (int) $r->version,
            'schema_version' => (int) $r->schema_version,
            'is_active' => (bool) $r->is_active,
            'seats_count' => (int) ($r->seats_count ?? 0),
            'section_codes' => $sectionsRaw,
            'layout_schema_json' => $schema,
            'created_at' => (string) $r->created_at,
        ];
    }
}
