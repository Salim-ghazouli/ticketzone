<?php

declare(strict_types=1);

namespace App\Services\Booking;

use App\DTOs\Booking\EventSeatMapData;
use App\Enums\EventSeatStatus;
use App\Exceptions\Domain\EventNotFoundException;
use App\Repositories\Contracts\SeatHoldRepositoryInterface;
use Carbon\CarbonImmutable;

final readonly class GetEventSeatMapService
{
    public function __construct(
        private SeatHoldRepositoryInterface $seatHolds,
    ) {
    }

    public function execute(int $eventId, ?int $viewerUserId): EventSeatMapData
    {
        $event = $this->seatHolds->findBookableEventById($eventId);

        if ($event === null) {
            throw EventNotFoundException::forId($eventId);
        }

        $now = CarbonImmutable::now('UTC');
        $rows = $this->seatHolds->getSeatMapForEvent($event->id);
        $mapped = [];

        foreach ($rows as $row) {
            $mapped[] = $this->mapSeatRow($row, $viewerUserId, $now);
        }

        return new EventSeatMapData($event, $mapped);
    }

    /**
     * @return array<string, mixed>
     */
    private function mapSeatRow(object $row, ?int $viewerUserId, CarbonImmutable $now): array
    {
        $rawStatus = (string) $row->status;
        $expiresAt = $row->hold_expires_at !== null
            ? CarbonImmutable::parse((string) $row->hold_expires_at, 'UTC')
            : null;

        $isExpiredHold = $rawStatus === EventSeatStatus::Held->value
            && ($expiresAt === null || $expiresAt->lessThan($now));

        $effectiveStatus = $isExpiredHold ? EventSeatStatus::Available->value : $rawStatus;
        $isHeldByMe = $effectiveStatus === EventSeatStatus::Held->value
            && $viewerUserId !== null
            && (int) $row->held_by_user_id === $viewerUserId;

        return [
            'event_seat_id' => (int) $row->event_seat_id,
            'tier_id' => (int) $row->tier_id,
            'tier_name' => (string) $row->tier_name,
            'currency' => (string) $row->currency,
            'price' => (string) $row->price,
            'section_code' => (string) $row->section_code,
            'row_label' => (string) $row->row_label,
            'seat_index_in_row' => (int) $row->seat_index_in_row,
            'seat_number' => (string) $row->seat_number,
            'x_coord' => (float) $row->x_coord,
            'y_coord' => (float) $row->y_coord,
            'status' => $effectiveStatus,
            'is_held_by_me' => $isHeldByMe,
            'hold_expires_at' => $isHeldByMe && $expiresAt !== null ? $expiresAt->toIso8601String() : null,
            'version' => (int) $row->version,
        ];
    }
}
