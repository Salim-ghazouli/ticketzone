<?php

declare(strict_types=1);

namespace App\Http\Resources\Booking;

use App\DTOs\Booking\EventSeatMapData;
use App\Services\Booking\LayoutZoneMetadataResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property EventSeatMapData $resource
 */
final class EventSeatMapResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $resolver = new LayoutZoneMetadataResolver();

        $rawSnapshot = $this->resource->event->layout_snapshot_json;
        $decodedSnapshot = is_string($rawSnapshot)
            ? json_decode($rawSnapshot, true)
            : $rawSnapshot;

        /** @var array<string, mixed>|null $layoutSnapshot */
        $layoutSnapshot = is_array($decodedSnapshot) ? $decodedSnapshot : null;
        $zoneIndex = $resolver->indexZones($layoutSnapshot);

        $seats = collect($this->resource->seats)
            ->map(static function (mixed $seat) use ($resolver, $zoneIndex): array {
                /** @var array<string, mixed> $seatArray */
                $seatArray = is_array($seat) ? $seat : (array) $seat;

                $meta = $resolver->resolveForSeat(
                    $zoneIndex,
                    (string) ($seatArray['section_code'] ?? ''),
                    (string) ($seatArray['row_label'] ?? ''),
                );

                return [
                    ...$seatArray,
                    'floor' => $meta['floor'],
                    'table_code' => $meta['table_code'],
                    'sale_mode' => $meta['sale_mode'],
                ];
            })
            ->values()
            ->all();

        return [
            'event_id' => $this->resource->event->id,
            'title' => $this->resource->event->title,
            'status' => $this->resource->event->status->value,
            'max_holds_per_user' => $this->resource->event->max_holds_per_user,
            'snapshot_schema_version' => $this->resource->event->snapshot_schema_version,
            'layout_snapshot' => $layoutSnapshot,
            'seats' => $seats,
        ];
    }
}
