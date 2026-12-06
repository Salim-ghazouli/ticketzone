<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organizer;

use App\Http\Requests\Organizer\ListOrganizerEventTicketsRequest;
use App\Models\User;
use App\Services\Organizer\ExportOrganizerEventTicketsService;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class ExportEventTicketsController
{
    public function __invoke(
        ListOrganizerEventTicketsRequest $request,
        ExportOrganizerEventTicketsService $service,
    ): StreamedResponse {
        /** @var User $actor */
        $actor = $request->user();

        return $service->execute($request->eventId(), $request->status(), $actor);
    }
}
