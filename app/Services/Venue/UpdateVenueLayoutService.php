<?php

declare(strict_types=1);

namespace App\Services\Venue;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Venue\UpdateVenueLayoutData;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\LayoutInUseException;
use App\Models\VenueLayout;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\VenueLayoutRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\DB;

final readonly class UpdateVenueLayoutService
{
    public function __construct(
        private VenueLayoutRepositoryInterface $layouts,
        private AuditLogRepositoryInterface $auditLogs,
        private ConfigRepository $config,
    ) {
    }

    public function execute(UpdateVenueLayoutData $data): VenueLayout
    {
        return DB::transaction(fn (): VenueLayout => $this->updateUnusedLayout($data));
    }

    private function updateUnusedLayout(UpdateVenueLayoutData $data): VenueLayout
    {
        $layout = $this->layouts->findLayoutByIdForUpdate($data->layoutId);

        if ($layout === null) {
            throw BusinessRuleViolationException::withCode('LAYOUT_NOT_FOUND', 'Venue layout not found.');
        }

        if ($this->layouts->isLayoutUsedByAnyEvent($layout->id)) {
            throw LayoutInUseException::forLayout($layout->id);
        }

        $venue = $this->layouts->findVenueById($layout->venue_id);
        if ($venue !== null && count($data->seats) > $venue->total_capacity) {
            throw BusinessRuleViolationException::withCode(
                'LAYOUT_EXCEEDS_VENUE_CAPACITY',
                sprintf('Seats count (%d) exceeds venue capacity (%d).', count($data->seats), $venue->total_capacity),
            );
        }

        $seatRows = $this->buildValidatedSeatRows($data);
        $now = CarbonImmutable::now('UTC');

        if ($data->isActive) {
            $this->layouts->deactivateActiveLayoutsForVenue($layout->venue_id, $now);
        }

        $chunkSize = (int) $this->config->get('ticketzone.organizer.seat_insert_chunk_size', 500);
        $updated = $this->layouts->replaceLayoutAndSeats(
            layoutId: $layout->id,
            schemaVersion: $data->schemaVersion,
            layoutSchema: $data->layoutSchema,
            isActive: $data->isActive,
            seatRows: $seatRows,
            chunkSize: $chunkSize,
            now: $now,
        );

        $this->auditLogs->append(new AuditEntryData(
            actorUserId: $data->actorUserId,
            action: 'venue_layout_updated',
            entityType: 'venue_layouts',
            entityId: (string) $layout->id,
            metadata: ['venue_id' => $layout->venue_id, 'seats_count' => count($seatRows)],
            ipAddress: $data->ipAddress,
        ));

        return $updated;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildValidatedSeatRows(UpdateVenueLayoutData $data): array
    {
        $seen = [];
        $rows = [];
        foreach ($data->seats as $seat) {
            $key = $seat->sectionCode . '|' . $seat->rowLabel . '|' . $seat->seatNumber;
            if (isset($seen[$key])) {
                throw BusinessRuleViolationException::withCode('DUPLICATE_SEAT_COORDINATE', sprintf('Duplicate seat: %s.', $key));
            }
            $seen[$key] = true;
            $rows[] = [
                'section_code' => $seat->sectionCode,
                'row_label' => $seat->rowLabel,
                'seat_index_in_row' => $seat->seatIndexInRow,
                'seat_number' => $seat->seatNumber,
                'x_coord' => $seat->xCoord,
                'y_coord' => $seat->yCoord,
                'quality_score' => $seat->qualityScore,
            ];
        }

        return $rows;
    }
}
