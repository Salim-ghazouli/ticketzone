<?php

declare(strict_types=1);

namespace App\Services\Organizer;

use App\Enums\TicketStatus;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\User;
use App\Repositories\Contracts\OrganizerEventRepositoryInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class ExportOrganizerEventTicketsService
{
    public function __construct(
        private OrganizerEventRepositoryInterface $events,
    ) {
    }

    public function execute(int $eventId, ?TicketStatus $status, User $actor): StreamedResponse
    {
        $event = $this->events->findEventWithTiers($eventId);

        if ($event === null) {
            throw EventNotFoundException::forId($eventId);
        }

        if (! Gate::forUser($actor)->allows('manage', $event)) {
            throw new AuthorizationException('You do not own this event.');
        }

        $filename = sprintf('event_%d_tickets.csv', $event->id);

        return new StreamedResponse(function () use ($event, $status): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['ticket_id', 'owner_name', 'section', 'row', 'seat', 'tier', 'price', 'currency', 'version', 'gate', 'status', 'used_at']);

            $this->events->chunkIssuedTicketsForExport($event->id, $status, 500, function (Collection $rows) use ($handle): void {
                foreach ($rows as $r) {
                    fputcsv($handle, [
                        (string) $r->id,
                        $this->sanitizeCsvCell((string) $r->owner_name),
                        $this->sanitizeCsvCell((string) $r->section_code),
                        $this->sanitizeCsvCell((string) $r->row_label),
                        $this->sanitizeCsvCell((string) $r->seat_number),
                        $this->sanitizeCsvCell((string) $r->tier_name),
                        (string) $r->price,
                        (string) $r->currency,
                        'v' . (int) $r->version,
                        $this->sanitizeCsvCell((string) $r->assigned_gate),
                        (string) $r->status,
                        (string) ($r->used_at ?? ''),
                    ]);
                }
            });

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    private function sanitizeCsvCell(string $value): string
    {
        // Prevent CSV formula injection when opened in Excel/Sheets
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'" . $value;
        }

        return $value;
    }
}
