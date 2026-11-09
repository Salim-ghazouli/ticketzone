<?php
// app/Services/Catalog/GetPublicEventDetailService.php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\DTOs\Catalog\EventDetailData;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\User;
use App\Repositories\Contracts\EventRepositoryInterface;
use Illuminate\Support\Facades\Gate;

final readonly class GetPublicEventDetailService
{
    public function __construct(
        private EventRepositoryInterface $events,
    ) {}

    public function execute(int $eventId, ?User $viewer): EventDetailData
    {
        $event = $this->events->findPublicDetailById($eventId);

        if ($event === null || ! Gate::forUser($viewer)->allows('view', $event)) {
            throw EventNotFoundException::forId($eventId);
        }

        $availableByTier = $this->events->countAvailableSeatsByTier($event->id);

        return new EventDetailData($event, $availableByTier);
    }
}
