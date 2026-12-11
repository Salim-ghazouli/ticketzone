<?php

declare(strict_types=1);

namespace App\Services\Venue;

use App\DTOs\Auth\AuditEntryData;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\LayoutInUseException;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\VenueLayoutRepositoryInterface;
use Illuminate\Support\Facades\DB;

final readonly class DeleteVenueLayoutService
{
    public function __construct(
        private VenueLayoutRepositoryInterface $layouts,
        private AuditLogRepositoryInterface $auditLogs,
    ) {
    }

    public function execute(int $layoutId, int $actorUserId, ?string $ipAddress): void
    {
        DB::transaction(function () use ($layoutId, $actorUserId, $ipAddress): void {
            $layout = $this->layouts->findLayoutByIdForUpdate($layoutId);

            if ($layout === null) {
                throw BusinessRuleViolationException::withCode('LAYOUT_NOT_FOUND', 'Venue layout not found.');
            }

            if ($this->layouts->isLayoutUsedByAnyEvent($layout->id)) {
                throw LayoutInUseException::forLayout($layout->id);
            }

            $this->layouts->deleteLayoutAndSeats($layout->id);

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $actorUserId,
                action: 'venue_layout_deleted',
                entityType: 'venue_layouts',
                entityId: (string) $layout->id,
                metadata: ['venue_id' => $layout->venue_id, 'version' => $layout->version],
                ipAddress: $ipAddress,
            ));
        });
    }
}
