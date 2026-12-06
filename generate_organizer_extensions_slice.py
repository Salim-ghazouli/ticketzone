import os

files = {
    "app/DTOs/Organizer/ListOrganizerEventsData.php": r"""<?php

declare(strict_types=1);

namespace App\DTOs\Organizer;

use App\Enums\EventStatus;

final readonly class ListOrganizerEventsData
{
    public function __construct(
        public ?EventStatus $status,
        public ?string $search,
        public int $perPage,
    ) {
    }
}
""",

    "app/DTOs/Organizer/OrganizerEventsListResult.php": r"""<?php

declare(strict_types=1);

namespace App\DTOs\Organizer;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class OrganizerEventsListResult
{
    /**
     * @param LengthAwarePaginator<int, object> $events
     * @param array{all: int, published: int, draft: int, completed: int, cancelled: int, sold_out: int} $counts
     */
    public function __construct(
        public LengthAwarePaginator $events,
        public array $counts,
    ) {
    }
}
""",

    "app/DTOs/Venue/SeatDefinitionData.php": r"""<?php

declare(strict_types=1);

namespace App\DTOs\Venue;

final readonly class SeatDefinitionData
{
    public function __construct(
        public string $sectionCode,
        public string $rowLabel,
        public int $seatIndexInRow,
        public string $seatNumber,
        public float $xCoord,
        public float $yCoord,
        public string $qualityScore,
    ) {
    }
}
""",

    "app/DTOs/Venue/CreateVenueLayoutData.php": r"""<?php

declare(strict_types=1);

namespace App\DTOs\Venue;

final readonly class CreateVenueLayoutData
{
    /**
     * @param array<string, mixed> $layoutSchema
     * @param list<SeatDefinitionData> $seats
     */
    public function __construct(
        public int $venueId,
        public int $actorUserId,
        public int $schemaVersion,
        public array $layoutSchema,
        public bool $isActive,
        public array $seats,
        public ?string $ipAddress,
    ) {
    }
}
""",

    "app/DTOs/Organizer/UpdateEventSettingsData.php": r"""<?php

declare(strict_types=1);

namespace App\DTOs\Organizer;

final readonly class UpdateEventSettingsData
{
    public function __construct(
        public int $eventId,
        public ?bool $antiOrphanEnabled,
        public ?int $maxHoldsPerUser,
        public ?bool $resaleAllowed,
        public ?string $maxResaleMarkupRatio,
        public ?int $resaleCutoffMinutes,
        public ?string $ipAddress,
    ) {
    }
}
""",

    "app/DTOs/Organizer/OrganizerTicketsListResult.php": r"""<?php

declare(strict_types=1);

namespace App\DTOs\Organizer;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class OrganizerTicketsListResult
{
    /**
     * @param LengthAwarePaginator<int, object> $tickets
     * @param array{total_issued: int, inside_venue_used: int, listed_for_resale: int, active_held_seats: int} $summary
     */
    public function __construct(
        public LengthAwarePaginator $tickets,
        public array $summary,
    ) {
    }
}
""",

    "app/Http/Requests/Organizer/ListOrganizerEventsRequest.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Requests\Organizer;

use App\DTOs\Organizer\ListOrganizerEventsData;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListOrganizerEventsRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('create', Event::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', Rule::enum(EventStatus::class)],
            'search' => ['sometimes', 'string', 'min:1', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function toDto(): ListOrganizerEventsData
    {
        /** @var array{status?: string, search?: string, per_page?: int|string} $v */
        $v = $this->validated();

        return new ListOrganizerEventsData(
            status: isset($v['status']) ? EventStatus::from($v['status']) : null,
            search: isset($v['search']) ? trim($v['search']) : null,
            perPage: isset($v['per_page']) ? (int) $v['per_page'] : 15,
        );
    }
}
""",

    "app/Http/Requests/Venue/ListPublicVenuesRequest.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Requests\Venue;

use Illuminate\Foundation\Http\FormRequest;

final class ListPublicVenuesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'city' => ['sometimes', 'string', 'max:100'],
            'search' => ['sometimes', 'string', 'min:1', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function city(): ?string
    {
        /** @var array{city?: string} $v */
        $v = $this->validated();

        return isset($v['city']) ? trim($v['city']) : null;
    }

    public function search(): ?string
    {
        /** @var array{search?: string} $v */
        $v = $this->validated();

        return isset($v['search']) ? trim($v['search']) : null;
    }

    public function perPage(): int
    {
        /** @var array{per_page?: int|string} $v */
        $v = $this->validated();

        return isset($v['per_page']) ? (int) $v['per_page'] : 15;
    }
}
""",

    "app/Http/Requests/Venue/CreateVenueLayoutRequest.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Requests\Venue;

use App\DTOs\Venue\CreateVenueLayoutData;
use App\DTOs\Venue\SeatDefinitionData;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class CreateVenueLayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null
            && ! $user->isSuspended()
            && in_array($user->role, [UserRole::Organizer, UserRole::VenueOwner, UserRole::Admin], true);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'schema_version' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'layout_schema_json' => ['required', 'array'],
            'is_active' => ['sometimes', 'boolean'],
            'seats' => ['required', 'array', 'min:1', 'max:5000'],
            'seats.*.section_code' => ['required', 'string', 'min:1', 'max:40'],
            'seats.*.row_label' => ['required', 'string', 'min:1', 'max:20'],
            'seats.*.seat_index_in_row' => ['required', 'integer', 'min:0'],
            'seats.*.seat_number' => ['required', 'string', 'min:1', 'max:20'],
            'seats.*.x_coord' => ['required', 'numeric', 'min:0'],
            'seats.*.y_coord' => ['required', 'numeric', 'min:0'],
            'seats.*.quality_score' => ['sometimes', 'string', 'regex:/^\d{1,3}(\.\d{1,3})?$/'],
        ];
    }

    public function toDto(): CreateVenueLayoutData
    {
        /** @var array<string, mixed> $v */
        $v = $this->validated();
        /** @var User $user */
        $user = $this->user();

        $seats = [];
        /** @var list<array<string, mixed>> $rawSeats */
        $rawSeats = $v['seats'];
        foreach ($rawSeats as $s) {
            $seats[] = new SeatDefinitionData(
                sectionCode: trim((string) $s['section_code']),
                rowLabel: trim((string) $s['row_label']),
                seatIndexInRow: (int) $s['seat_index_in_row'],
                seatNumber: trim((string) $s['seat_number']),
                xCoord: (float) $s['x_coord'],
                yCoord: (float) $s['y_coord'],
                qualityScore: (string) ($s['quality_score'] ?? '50.000'),
            );
        }

        return new CreateVenueLayoutData(
            venueId: (int) $this->route('venueId'),
            actorUserId: (int) $user->id,
            schemaVersion: (int) ($v['schema_version'] ?? 1),
            layoutSchema: $v['layout_schema_json'],
            isActive: (bool) ($v['is_active'] ?? true),
            seats: $seats,
            ipAddress: $this->ip(),
        );
    }
}
""",

    "app/Http/Requests/Organizer/UpdateEventSettingsRequest.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Requests\Organizer;

use App\DTOs\Organizer\UpdateEventSettingsData;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateEventSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('create', Event::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'anti_orphan_enabled' => ['sometimes', 'boolean'],
            'max_holds_per_user' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'resale_allowed' => ['sometimes', 'boolean'],
            'max_resale_markup_ratio' => ['sometimes', 'string', 'regex:/^\d(\.\d{1,2})?$/'],
            'resale_cutoff_minutes' => ['sometimes', 'integer', 'min:0', 'max:10080'],
        ];
    }

    public function toDto(): UpdateEventSettingsData
    {
        /** @var array<string, mixed> $v */
        $v = $this->validated();

        return new UpdateEventSettingsData(
            eventId: (int) $this->route('eventId'),
            antiOrphanEnabled: isset($v['anti_orphan_enabled']) ? (bool) $v['anti_orphan_enabled'] : null,
            maxHoldsPerUser: isset($v['max_holds_per_user']) ? (int) $v['max_holds_per_user'] : null,
            resaleAllowed: isset($v['resale_allowed']) ? (bool) $v['resale_allowed'] : null,
            maxResaleMarkupRatio: isset($v['max_resale_markup_ratio']) ? (string) $v['max_resale_markup_ratio'] : null,
            resaleCutoffMinutes: isset($v['resale_cutoff_minutes']) ? (int) $v['resale_cutoff_minutes'] : null,
            ipAddress: $this->ip(),
        );
    }
}
""",

    "app/Http/Requests/Organizer/ListOrganizerEventTicketsRequest.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Requests\Organizer;

use App\Enums\TicketStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListOrganizerEventTicketsRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('create', Event::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $max = (int) config('ticketzone.organizer.max_tickets_per_page', 100);

        return [
            'search' => ['sometimes', 'string', 'min:1', 'max:100'],
            'status' => ['sometimes', 'string', Rule::enum(TicketStatus::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . $max],
        ];
    }

    public function eventId(): int
    {
        return (int) $this->route('eventId');
    }

    public function search(): ?string
    {
        /** @var array{search?: string} $v */
        $v = $this->validated();

        return isset($v['search']) ? trim($v['search']) : null;
    }

    public function status(): ?TicketStatus
    {
        /** @var array{status?: string} $v */
        $v = $this->validated();

        return isset($v['status']) ? TicketStatus::from($v['status']) : null;
    }

    public function perPage(): int
    {
        /** @var array{per_page?: int|string} $v */
        $v = $this->validated();

        return isset($v['per_page'])
            ? (int) $v['per_page']
            : (int) config('ticketzone.organizer.default_tickets_per_page', 20);
    }
}
""",

    "app/Services/Organizer/ListOrganizerEventsService.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Organizer;

use App\DTOs\Organizer\ListOrganizerEventsData;
use App\DTOs\Organizer\OrganizerEventsListResult;
use App\Enums\UserRole;
use App\Models\User;
use App\Repositories\Contracts\OrganizerEventRepositoryInterface;

final readonly class ListOrganizerEventsService
{
    public function __construct(
        private OrganizerEventRepositoryInterface $events,
    ) {
    }

    public function execute(ListOrganizerEventsData $data, User $actor): OrganizerEventsListResult
    {
        $scopedOrganizerId = $actor->role === UserRole::Admin ? null : $actor->id;

        $paginator = $this->events->paginateOrganizerEvents(
            organizerUserId: $scopedOrganizerId,
            status: $data->status,
            search: $data->search,
            perPage: $data->perPage,
        );

        $counts = $this->events->countOrganizerEventsByStatus($scopedOrganizerId);

        return new OrganizerEventsListResult($paginator, $counts);
    }
}
""",

    "app/Services/Venue/ListPublicVenuesService.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Venue;

use App\Models\Venue;
use App\Repositories\Contracts\VenueLayoutRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ListPublicVenuesService
{
    public function __construct(
        private VenueLayoutRepositoryInterface $venues,
    ) {
    }

    /**
     * @return LengthAwarePaginator<int, Venue>
     */
    public function execute(?string $city, ?string $search, int $perPage): LengthAwarePaginator
    {
        return $this->venues->paginatePublicVenues($city, $search, $perPage);
    }
}
""",

    "app/Services/Venue/ListVenueLayoutsService.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Venue;

use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Repositories\Contracts\VenueLayoutRepositoryInterface;
use Illuminate\Support\Collection;

final readonly class ListVenueLayoutsService
{
    public function __construct(
        private VenueLayoutRepositoryInterface $layouts,
    ) {
    }

    /**
     * @return Collection<int, object>
     */
    public function execute(int $venueId): Collection
    {
        if ($this->layouts->findVenueById($venueId) === null) {
            throw BusinessRuleViolationException::withCode('VENUE_NOT_FOUND', 'Venue not found.');
        }

        return $this->layouts->listLayoutsWithSummaryForVenue($venueId);
    }
}
""",

    "app/Services/Venue/CreateVenueLayoutService.php": r"""<?php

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
""",

    "app/Services/Organizer/UpdateEventSettingsService.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Organizer;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Organizer\UpdateEventSettingsData;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\Event;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\OrganizerEventRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class UpdateEventSettingsService
{
    public function __construct(
        private OrganizerEventRepositoryInterface $events,
        private AuditLogRepositoryInterface $auditLogs,
    ) {
    }

    public function execute(UpdateEventSettingsData $data, User $actor): Event
    {
        $event = $this->events->findEventWithTiers($data->eventId);

        if ($event === null) {
            throw EventNotFoundException::forId($data->eventId);
        }

        if (! Gate::forUser($actor)->allows('manage', $event)) {
            throw new AuthorizationException('You do not own this event.');
        }

        $markup = $data->maxResaleMarkupRatio ?? (string) $event->max_resale_markup_ratio;
        /** @var numeric-string $markupStr */
        $markupStr = $markup;
        if (bccomp($markupStr, '1.00', 2) < 0 || bccomp($markupStr, '5.00', 2) > 0) {
            throw BusinessRuleViolationException::withCode(
                'INVALID_RESALE_MARKUP',
                'Resale markup ratio must be between 1.00 and 5.00.',
            );
        }

        $targetAntiOrphan = $data->antiOrphanEnabled ?? (bool) $event->anti_orphan_enabled;
        $targetMaxHolds = $data->maxHoldsPerUser ?? $event->max_holds_per_user;
        $targetResale = $data->resaleAllowed ?? $event->resale_allowed;
        $targetCutoff = $data->resaleCutoffMinutes ?? $event->resale_cutoff_minutes;

        return DB::transaction(function () use (
            $event,
            $actor,
            $data,
            $targetAntiOrphan,
            $targetMaxHolds,
            $targetResale,
            $markupStr,
            $targetCutoff
        ): Event {
            $this->events->updateEventSettingsAtomically(
                eventId: $event->id,
                antiOrphanEnabled: $targetAntiOrphan,
                maxHoldsPerUser: $targetMaxHolds,
                resaleAllowed: $targetResale,
                maxResaleMarkupRatio: $markupStr,
                resaleCutoffMinutes: $targetCutoff,
                now: CarbonImmutable::now('UTC'),
            );

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $actor->id,
                action: 'event_settings_updated',
                entityType: 'events',
                entityId: (string) $event->id,
                metadata: [
                    'anti_orphan_enabled' => $targetAntiOrphan,
                    'max_holds_per_user' => $targetMaxHolds,
                    'resale_allowed' => $targetResale,
                ],
                ipAddress: $data->ipAddress,
            ));

            /** @var Event $refreshed */
            $refreshed = $this->events->findEventWithTiers($event->id);

            return $refreshed;
        });
    }
}
""",

    "app/Services/Organizer/ListOrganizerEventTicketsService.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Organizer;

use App\DTOs\Organizer\OrganizerTicketsListResult;
use App\Enums\TicketStatus;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\User;
use App\Repositories\Contracts\OrganizerEventRepositoryInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

final readonly class ListOrganizerEventTicketsService
{
    public function __construct(
        private OrganizerEventRepositoryInterface $events,
    ) {
    }

    public function execute(
        int $eventId,
        ?string $search,
        ?TicketStatus $status,
        int $perPage,
        User $actor,
    ): OrganizerTicketsListResult {
        $event = $this->events->findEventWithTiers($eventId);

        if ($event === null) {
            throw EventNotFoundException::forId($eventId);
        }

        if (! Gate::forUser($actor)->allows('manage', $event)) {
            throw new AuthorizationException('You do not own this event.');
        }

        return new OrganizerTicketsListResult(
            tickets: $this->events->paginateIssuedTicketsFiltered($event->id, $search, $status, $perPage),
            summary: $this->events->getIssuedTicketsSummary($event->id),
        );
    }
}
""",

    "app/Services/Organizer/ExportOrganizerEventTicketsService.php": r"""<?php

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
""",

    "app/Http/Resources/Organizer/OrganizerEventListItemResource.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Resources\Organizer;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class OrganizerEventListItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var object $r */
        $r = $this->resource;
        $total = (int) $r->total_seats;
        $sold = (int) $r->sold_seats;
        $percent = $total > 0 ? bcdiv(bcmul((string) $sold, '100', 2), (string) $total, 2) : '0.00';

        return [
            'id' => (int) $r->id,
            'title' => (string) $r->title,
            'status' => (string) $r->status,
            'starts_at' => (string) $r->starts_at,
            'doors_open_at' => (string) $r->doors_open_at,
            'venue_id' => (int) $r->venue_id,
            'venue_layout_id' => $r->venue_layout_id !== null ? (int) $r->venue_layout_id : null,
            'anti_orphan_enabled' => (bool) $r->anti_orphan_enabled,
            'venue' => ['name' => (string) $r->venue_name, 'city' => (string) $r->venue_city],
            'category' => ['id' => (int) $r->category_id, 'name' => (string) $r->category_name],
            'occupancy' => ['total_seats' => $total, 'sold_seats' => $sold, 'occupancy_percent' => $percent],
        ];
    }
}
""",

    "app/Http/Resources/Venue/PublicVenueResource.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Resources\Venue;

use App\Models\Venue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Venue
 */
final class PublicVenueResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'city' => $this->city,
            'address' => $this->address,
            'total_capacity' => $this->total_capacity,
        ];
    }
}
""",

    "app/Http/Resources/Venue/VenueLayoutSummaryResource.php": r"""<?php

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
""",

    "app/Http/Controllers/Organizer/ListOrganizerEventsController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organizer;

use App\Http\Requests\Organizer\ListOrganizerEventsRequest;
use App\Http\Resources\Organizer\OrganizerEventListItemResource;
use App\Models\User;
use App\Services\Organizer\ListOrganizerEventsService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListOrganizerEventsController
{
    public function __invoke(
        ListOrganizerEventsRequest $request,
        ListOrganizerEventsService $service,
    ): AnonymousResourceCollection {
        /** @var User $actor */
        $actor = $request->user();
        $result = $service->execute($request->toDto(), $actor);

        return OrganizerEventListItemResource::collection($result->events)
            ->additional(['counts' => $result->counts]);
    }
}
""",

    "app/Http/Controllers/Venue/ListPublicVenuesController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Venue;

use App\Http\Requests\Venue\ListPublicVenuesRequest;
use App\Http\Resources\Venue\PublicVenueResource;
use App\Services\Venue\ListPublicVenuesService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListPublicVenuesController
{
    public function __invoke(
        ListPublicVenuesRequest $request,
        ListPublicVenuesService $service,
    ): AnonymousResourceCollection {
        return PublicVenueResource::collection(
            $service->execute($request->city(), $request->search(), $request->perPage()),
        );
    }
}
""",

    "app/Http/Controllers/Venue/ListVenueLayoutsController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Venue;

use App\Http\Resources\Venue\VenueLayoutSummaryResource;
use App\Services\Venue\ListVenueLayoutsService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListVenueLayoutsController
{
    public function __invoke(
        int $venueId,
        ListVenueLayoutsService $service,
    ): AnonymousResourceCollection {
        return VenueLayoutSummaryResource::collection($service->execute($venueId));
    }
}
""",

    "app/Http/Controllers/Venue/CreateVenueLayoutController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Venue;

use App\Http\Requests\Venue\CreateVenueLayoutRequest;
use App\Http\Resources\Venue\VenueLayoutSummaryResource;
use App\Services\Venue\CreateVenueLayoutService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class CreateVenueLayoutController
{
    public function __invoke(
        CreateVenueLayoutRequest $request,
        CreateVenueLayoutService $service,
    ): JsonResponse {
        $dto = $request->toDto();
        $layout = $service->execute($dto);
        $sections = array_values(array_unique(array_map(static fn ($s): string => $s->sectionCode, $dto->seats)));

        $summaryObject = (object) [
            'id' => $layout->id,
            'venue_id' => $layout->venue_id,
            'version' => $layout->version,
            'schema_version' => $layout->schema_version,
            'is_active' => $layout->is_active,
            'seats_count' => count($dto->seats),
            'section_codes' => implode(',', $sections),
            'layout_schema_json' => $layout->layout_schema_json,
            'created_at' => $layout->created_at?->toIso8601String(),
        ];

        return (new VenueLayoutSummaryResource($summaryObject))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
""",

    "app/Http/Controllers/Organizer/UpdateEventSettingsController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organizer;

use App\Http\Requests\Organizer\UpdateEventSettingsRequest;
use App\Http\Resources\Organizer\OrganizerEventResource;
use App\Models\User;
use App\Services\Organizer\UpdateEventSettingsService;

final readonly class UpdateEventSettingsController
{
    public function __invoke(
        UpdateEventSettingsRequest $request,
        UpdateEventSettingsService $service,
    ): OrganizerEventResource {
        /** @var User $actor */
        $actor = $request->user();

        return new OrganizerEventResource($service->execute($request->toDto(), $actor));
    }
}
""",

    "app/Http/Controllers/Organizer/ListEventTicketsController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organizer;

use App\Http\Requests\Organizer\ListOrganizerEventTicketsRequest;
use App\Http\Resources\Organizer\OrganizerTicketItemResource;
use App\Models\User;
use App\Services\Organizer\ListOrganizerEventTicketsService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListEventTicketsController
{
    public function __invoke(
        ListOrganizerEventTicketsRequest $request,
        ListOrganizerEventTicketsService $service,
    ): AnonymousResourceCollection {
        /** @var User $actor */
        $actor = $request->user();
        $result = $service->execute(
            eventId: $request->eventId(),
            search: $request->search(),
            status: $request->status(),
            perPage: $request->perPage(),
            actor: $actor,
        );

        return OrganizerTicketItemResource::collection($result->tickets)
            ->additional(['summary' => $result->summary]);
    }
}
""",

    "app/Http/Controllers/Organizer/ExportEventTicketsController.php": r"""<?php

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
""",

    "tests/Feature/Organizer/OrganizerExtensionsFlowTest.php": r"""<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use Laravel\Sanctum\Sanctum;

it('lists organizer events with status counts, builds versioned venue layouts, updates full settings, and exports CSV safely', function (): void {
    $organizerA = User::factory()->create(['role' => UserRole::Organizer]);
    $organizerB = User::factory()->create(['role' => UserRole::Organizer]);
    $venue = Venue::factory()->create(['city' => 'Damascus', 'total_capacity' => 50]);

    $published = Event::factory()->create(['organizer_user_id' => $organizerA->id, 'venue_id' => $venue->id, 'title' => 'Damascus Jazz']);
    Event::factory()->draft()->create(['organizer_user_id' => $organizerA->id, 'venue_id' => $venue->id, 'title' => 'Spring Draft']);
    Event::factory()->create(['organizer_user_id' => $organizerB->id, 'venue_id' => $venue->id, 'title' => 'Other Org Event']);

    // 1. Public venues list
    $this->getJson('/api/v1/venues?city=Damascus')->assertOk()->assertJsonCount(1, 'data');

    // 2. Organizer A creates versioned layout (v1) with restaurant table seats (T1)
    Sanctum::actingAs($organizerA);
    $layoutRes = $this->postJson("/api/v1/organizer/venues/{$venue->id}/layouts", [
        'layout_schema_json' => ['type' => 'restaurant', 'tables' => [['id' => 'T1', 'x' => 100, 'y' => 100]]],
        'seats' => [
            ['section_code' => 'VIP', 'row_label' => 'T1', 'seat_index_in_row' => 1, 'seat_number' => 'T1-1', 'x_coord' => 90, 'y_coord' => 90, 'quality_score' => '95.000'],
            ['section_code' => 'VIP', 'row_label' => 'T1', 'seat_index_in_row' => 2, 'seat_number' => 'T1-2', 'x_coord' => 110, 'y_coord' => 90, 'quality_score' => '95.000'],
        ],
    ]);

    $layoutRes->assertCreated()
        ->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.seats_count', 2)
        ->assertJsonPath('data.section_codes.0', 'VIP');

    // Rejects duplicate seat coordinates
    $this->postJson("/api/v1/organizer/venues/{$venue->id}/layouts", [
        'layout_schema_json' => ['stage' => 'north'],
        'seats' => [
            ['section_code' => 'VIP', 'row_label' => 'A', 'seat_index_in_row' => 1, 'seat_number' => 'A1', 'x_coord' => 10, 'y_coord' => 10],
            ['section_code' => 'VIP', 'row_label' => 'A', 'seat_index_in_row' => 1, 'seat_number' => 'A1', 'x_coord' => 20, 'y_coord' => 10],
        ],
    ])->assertStatus(422)->assertJsonPath('error.code', 'DUPLICATE_SEAT_COORDINATE');

    // 3. Organizer A sees ONLY their 2 events (1 published, 1 draft) — IDOR scoped
    $this->getJson('/api/v1/organizer/events')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('counts.all', 2)
        ->assertJsonPath('counts.published', 1)
        ->assertJsonPath('counts.draft', 1);

    // 4. Update all 5 settings atomically
    $this->patchJson("/api/v1/organizer/events/{$published->id}/settings", [
        'anti_orphan_enabled' => false,
        'max_holds_per_user' => 8,
        'resale_allowed' => true,
        'max_resale_markup_ratio' => '1.50',
        'resale_cutoff_minutes' => 90,
    ])->assertOk()
        ->assertJsonPath('data.max_holds_per_user', 8)
        ->assertJsonPath('data.max_resale_markup_ratio', '1.50')
        ->assertJsonPath('data.resale_cutoff_minutes', 90);

    // 5. Filtered tickets list includes summary + CSV export returns text/csv
    $this->getJson("/api/v1/organizer/events/{$published->id}/tickets")
        ->assertOk()
        ->assertJsonStructure(['data', 'summary' => ['total_issued', 'inside_venue_used', 'listed_for_resale', 'active_held_seats']]);

    $this->get("/api/v1/organizer/events/{$published->id}/tickets/export")
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
});
""",

}

for path, content in files.items():
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path, "w", encoding="utf-8", newline="\n") as f:
        f.write(content)
    print(f"Created/Updated: {path}")

print(f"\nDone! Processed {len(files)} files successfully.")
