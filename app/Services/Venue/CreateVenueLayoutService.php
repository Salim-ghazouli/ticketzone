<?php

declare(strict_types=1);

namespace App\Services\Venue;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Venue\CreateVenueLayoutData;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Models\VenueLayout;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\VenueLayoutRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\DB;

final readonly class CreateVenueLayoutService
{
    public function __construct(
        private VenueLayoutRepositoryInterface $layouts,
        private AuditLogRepositoryInterface $auditLogs,
        private ConfigRepository $config,
    ) {
    }

    public function execute(CreateVenueLayoutData $data): VenueLayout
    {
        $venue = $this->layouts->findVenueById($data->venueId);

        if ($venue === null) {
            throw BusinessRuleViolationException::withCode('VENUE_NOT_FOUND', 'Venue not found.');
        }

        if (count($data->seats) > $venue->total_capacity) {
            throw BusinessRuleViolationException::withCode(
                'LAYOUT_EXCEEDS_VENUE_CAPACITY',
                sprintf('Seats count (%d) exceeds venue total capacity (%d).', count($data->seats), $venue->total_capacity),
            );
        }

        $seatRows = $this->buildValidatedSeatRows($data);

        return DB::transaction(fn (): VenueLayout => $this->persistLayout($data, $seatRows));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildValidatedSeatRows(CreateVenueLayoutData $data): array
    {
        $seenKeys = [];
        $rows = [];

        foreach ($data->seats as $seat) {
            $coordKey = $seat->sectionCode . '|' . $seat->rowLabel . '|' . $seat->seatNumber;
            if (isset($seenKeys[$coordKey])) {
                throw BusinessRuleViolationException::withCode(
                    'DUPLICATE_SEAT_COORDINATE',
                    sprintf('Duplicate seat coordinate detected: %s.', $coordKey),
                );
            }
            $seenKeys[$coordKey] = true;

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

    /**
     * @param list<array<string, mixed>> $seatRows
     */
    private function persistLayout(CreateVenueLayoutData $data, array $seatRows): VenueLayout
    {
        $now = CarbonImmutable::now('UTC');
        $nextVersion = $this->layouts->nextLayoutVersionForVenueForUpdate($data->venueId);

        if ($data->isActive) {
            $this->layouts->deactivateActiveLayoutsForVenue($data->venueId, $now);
        }

        $chunkSize = (int) $this->config->get('ticketzone.organizer.seat_insert_chunk_size', 500);
        $layout = $this->layouts->createLayoutWithSeats(
            venueId: $data->venueId,
            version: $nextVersion,
            schemaVersion: $data->schemaVersion,
            layoutSchema: $data->layoutSchema,
            isActive: $data->isActive,
            seatRows: $seatRows,
            chunkSize: $chunkSize,
        );

        $this->auditLogs->append(new AuditEntryData(
            actorUserId: $data->actorUserId,
            action: 'venue_layout_created',
            entityType: 'venue_layouts',
            entityId: (string) $layout->id,
            metadata: ['venue_id' => $data->venueId, 'version' => $nextVersion, 'seats_count' => count($seatRows)],
            ipAddress: $data->ipAddress,
        ));

        return $layout;
    }
}
