import os

files = {
    "app/Exceptions/Domain/LayoutInUseException.php": r"""<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use Symfony\Component\HttpFoundation\Response;

final class LayoutInUseException extends DomainException
{
    public static function forLayout(int $layoutId): self
    {
        return new self(
            message: 'This venue layout is already linked to one or more events and cannot be modified or deleted.',
            errorCode: 'LAYOUT_IN_USE',
            httpStatus: Response::HTTP_CONFLICT,
            details: ['layout_id' => $layoutId],
        );
    }
}
""",

    "app/Services/Booking/LayoutZoneMetadataResolver.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Booking;

final readonly class LayoutZoneMetadataResolver
{
    /**
     * Indexes zones by their code (matching seats.section_code) from layout_snapshot_json.
     *
     * @param array<string, mixed>|null $layoutSnapshot
     * @return array<string, array{floor: int, sale_mode: string}>
     */
    public function indexZones(?array $layoutSnapshot): array
    {
        if ($layoutSnapshot === null || ! isset($layoutSnapshot['zones']) || ! is_array($layoutSnapshot['zones'])) {
            return [];
        }

        $indexed = [];
        foreach ($layoutSnapshot['zones'] as $zone) {
            if (! is_array($zone) || ! isset($zone['code'])) {
                continue;
            }
            $code = (string) $zone['code'];
            $indexed[$code] = [
                'floor' => isset($zone['floor']) ? (int) $zone['floor'] : 0,
                'sale_mode' => isset($zone['sale_mode']) ? (string) $zone['sale_mode'] : 'chair',
            ];
        }

        return $indexed;
    }

    /**
     * @param array<string, array{floor: int, sale_mode: string}> $zoneIndex
     * @return array{floor: int, table_code: ?string, sale_mode: string}
     */
    public function resolveForSeat(array $zoneIndex, string $sectionCode, string $rowLabel): array
    {
        $zone = $zoneIndex[$sectionCode] ?? ['floor' => 0, 'sale_mode' => 'chair'];
        $saleMode = $zone['sale_mode'];
        $tableCode = in_array($saleMode, ['table', 'both'], true) ? $rowLabel : null;

        return [
            'floor' => $zone['floor'],
            'table_code' => $tableCode,
            'sale_mode' => $saleMode,
        ];
    }
}
""",

    "app/Http/Requests/Admin/ListAdminUsersRequest.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListAdminUsersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Enforced by role:admin middleware
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'string', 'min:1', 'max:100'],
            'role' => ['sometimes', 'string', Rule::enum(UserRole::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function search(): ?string
    {
        /** @var array{q?: string} $v */
        $v = $this->validated();

        return isset($v['q']) ? trim($v['q']) : null;
    }

    public function roleFilter(): ?UserRole
    {
        /** @var array{role?: string} $v */
        $v = $this->validated();

        return isset($v['role']) ? UserRole::from($v['role']) : null;
    }

    public function perPage(): int
    {
        /** @var array{per_page?: int|string} $v */
        $v = $this->validated();

        return isset($v['per_page']) ? (int) $v['per_page'] : 15;
    }
}
""",

    "app/Services/Admin/ListAdminUsersService.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\UserRole;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ListAdminUsersService
{
    public function __construct(
        private UserRepositoryInterface $users,
    ) {
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function execute(?string $search, ?UserRole $role, int $perPage): LengthAwarePaginator
    {
        return $this->users->paginateForAdmin($search, $role, $perPage);
    }
}
""",

    "app/Http/Controllers/Admin/ListAdminUsersController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ListAdminUsersRequest;
use App\Http\Resources\Auth\AuthUserResource;
use App\Services\Admin\ListAdminUsersService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListAdminUsersController
{
    public function __invoke(
        ListAdminUsersRequest $request,
        ListAdminUsersService $service,
    ): AnonymousResourceCollection {
        return AuthUserResource::collection(
            $service->execute($request->search(), $request->roleFilter(), $request->perPage()),
        );
    }
}
""",

    "app/Services/Gate/ListGateStaffEventsService.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Gate;

use App\Enums\UserRole;
use App\Models\User;
use App\Repositories\Contracts\EventGateStaffRepositoryInterface;
use Illuminate\Support\Collection;

final readonly class ListGateStaffEventsService
{
    public function __construct(
        private EventGateStaffRepositoryInterface $assignments,
    ) {
    }

    /**
     * @return Collection<int, object>
     */
    public function execute(User $actor): Collection
    {
        return $this->assignments->listAssignedEventsForStaff(
            staffUserId: $actor->id,
            isAdmin: $actor->role === UserRole::Admin,
        );
    }
}
""",

    "app/Http/Resources/Gate/GateAssignedEventResource.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Resources\Gate;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class GateAssignedEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var object $r */
        $r = $this->resource;

        return [
            'event_id' => (int) $r->event_id,
            'title' => (string) $r->title,
            'status' => (string) $r->status,
            'starts_at' => (string) $r->starts_at,
            'doors_open_at' => (string) $r->doors_open_at,
            'venue_name' => (string) $r->venue_name,
            'venue_city' => (string) $r->venue_city,
            'assigned_gate' => (string) $r->assigned_gate,
        ];
    }
}
""",

    "app/Http/Controllers/Gate/ListGateStaffEventsController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gate;

use App\Http\Resources\Gate\GateAssignedEventResource;
use App\Models\User;
use App\Services\Gate\ListGateStaffEventsService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListGateStaffEventsController
{
    public function __invoke(
        Request $request,
        ListGateStaffEventsService $service,
    ): AnonymousResourceCollection {
        /** @var User $actor */
        $actor = $request->user();

        return GateAssignedEventResource::collection($service->execute($actor));
    }
}
""",

    "app/Services/Waitlist/ListMyWaitlistService.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Waitlist;

use App\Repositories\Contracts\WaitlistRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ListMyWaitlistService
{
    public function __construct(
        private WaitlistRepositoryInterface $waitlist,
    ) {
    }

    /**
     * @return LengthAwarePaginator<int, object>
     */
    public function execute(int $userId, int $perPage): LengthAwarePaginator
    {
        return $this->waitlist->paginateForUser($userId, $perPage);
    }
}
""",

    "app/Http/Resources/Waitlist/MyWaitlistEntryResource.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Resources\Waitlist;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class MyWaitlistEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var object $r */
        $r = $this->resource;

        return [
            'waitlist_entry_id' => (int) $r->waitlist_entry_id,
            'status' => (string) $r->status,
            'event' => [
                'id' => (int) $r->event_id,
                'title' => (string) $r->event_title,
                'starts_at' => (string) $r->event_starts_at,
            ],
            'tier' => [
                'id' => (int) $r->tier_id,
                'name' => (string) $r->tier_name,
                'currency' => (string) $r->currency,
                'price' => (string) $r->tier_price,
            ],
            'offered_listing_id' => $r->offered_listing_id !== null ? (int) $r->offered_listing_id : null,
            'offered_asking_price' => $r->offered_asking_price !== null ? (string) $r->offered_asking_price : null,
            'offer_expires_at' => $r->offer_expires_at !== null ? (string) $r->offer_expires_at : null,
            'created_at' => (string) $r->created_at,
        ];
    }
}
""",

    "app/Http/Controllers/Waitlist/ListMyWaitlistController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Waitlist;

use App\Http\Resources\Waitlist\MyWaitlistEntryResource;
use App\Models\User;
use App\Services\Waitlist\ListMyWaitlistService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListMyWaitlistController
{
    public function __invoke(
        Request $request,
        ListMyWaitlistService $service,
    ): AnonymousResourceCollection {
        /** @var User $user */
        $user = $request->user();
        $perPage = min(50, max(1, (int) $request->query('per_page', '15')));

        return MyWaitlistEntryResource::collection($service->execute($user->id, $perPage));
    }
}
""",

    "app/Services/Resale/ListMyResaleListingsService.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Resale;

use App\Repositories\Contracts\ResaleListingRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ListMyResaleListingsService
{
    public function __construct(
        private ResaleListingRepositoryInterface $listings,
    ) {
    }

    /**
     * @return LengthAwarePaginator<int, object>
     */
    public function execute(int $sellerUserId, int $perPage): LengthAwarePaginator
    {
        return $this->listings->paginateForSeller($sellerUserId, $perPage);
    }
}
""",

    "app/Http/Resources/Resale/MyResaleListingResource.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Resources\Resale;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class MyResaleListingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var object $r */
        $r = $this->resource;

        return [
            'listing_id' => (int) $r->listing_id,
            'ticket_id' => (string) $r->ticket_id,
            'currency' => (string) $r->currency,
            'asking_price' => (string) $r->asking_price,
            'original_price' => (string) $r->original_price,
            'status' => (string) $r->status,
            'lock_expires_at' => $r->lock_expires_at !== null ? (string) $r->lock_expires_at : null,
            'event' => [
                'id' => (int) $r->event_id,
                'title' => (string) $r->event_title,
                'starts_at' => (string) $r->event_starts_at,
            ],
            'seat' => [
                'tier_name' => (string) $r->tier_name,
                'section_code' => (string) $r->section_code,
                'row_label' => (string) $r->row_label,
                'seat_number' => (string) $r->seat_number,
            ],
            'created_at' => (string) $r->created_at,
        ];
    }
}
""",

    "app/Http/Controllers/Resale/ListMyResaleListingsController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Resale;

use App\Http\Resources\Resale\MyResaleListingResource;
use App\Models\User;
use App\Services\Resale\ListMyResaleListingsService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListMyResaleListingsController
{
    public function __invoke(
        Request $request,
        ListMyResaleListingsService $service,
    ): AnonymousResourceCollection {
        /** @var User $user */
        $user = $request->user();
        $perPage = min(50, max(1, (int) $request->query('per_page', '15')));

        return MyResaleListingResource::collection($service->execute($user->id, $perPage));
    }
}
""",

    "app/DTOs/Venue/UpdateVenueLayoutData.php": r"""<?php

declare(strict_types=1);

namespace App\DTOs\Venue;

final readonly class UpdateVenueLayoutData
{
    /**
     * @param array<string, mixed> $layoutSchema
     * @param list<SeatDefinitionData> $seats
     */
    public function __construct(
        public int $layoutId,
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

    "app/Http/Requests/Venue/UpdateVenueLayoutRequest.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Requests\Venue;

use App\DTOs\Venue\SeatDefinitionData;
use App\DTOs\Venue\UpdateVenueLayoutData;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateVenueLayoutRequest extends FormRequest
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

    public function toDto(): UpdateVenueLayoutData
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

        return new UpdateVenueLayoutData(
            layoutId: (int) $this->route('layoutId'),
            actorUserId: (int) $user->id,
            schemaVersion: (int) ($v['schema_version'] ?? 2),
            layoutSchema: $v['layout_schema_json'],
            isActive: (bool) ($v['is_active'] ?? true),
            seats: $seats,
            ipAddress: $this->ip(),
        );
    }
}
""",

    "app/Services/Venue/UpdateVenueLayoutService.php": r"""<?php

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
""",

    "app/Services/Venue/DeleteVenueLayoutService.php": r"""<?php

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
""",

    "app/Http/Controllers/Venue/UpdateVenueLayoutController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Venue;

use App\Http\Requests\Venue\UpdateVenueLayoutRequest;
use App\Http\Resources\Venue\VenueLayoutSummaryResource;
use App\Services\Venue\UpdateVenueLayoutService;

final readonly class UpdateVenueLayoutController
{
    public function __invoke(
        UpdateVenueLayoutRequest $request,
        UpdateVenueLayoutService $service,
    ): VenueLayoutSummaryResource {
        $dto = $request->toDto();
        $layout = $service->execute($dto);
        $sections = array_values(array_unique(array_map(static fn ($s): string => $s->sectionCode, $dto->seats)));

        $summary = (object) [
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

        return new VenueLayoutSummaryResource($summary);
    }
}
""",

    "app/Http/Controllers/Venue/DeleteVenueLayoutController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Venue;

use App\Http\Resources\Common\MessageResource;
use App\Models\User;
use App\Services\Venue\DeleteVenueLayoutService;
use Illuminate\Http\Request;

final readonly class DeleteVenueLayoutController
{
    public function __invoke(
        Request $request,
        int $layoutId,
        DeleteVenueLayoutService $service,
    ): MessageResource {
        /** @var User $actor */
        $actor = $request->user();
        $service->execute($layoutId, $actor->id, $request->ip());

        return new MessageResource('Venue layout deleted successfully.');
    }
}
""",

    "tests/Feature/Integration/FrontendAlignmentExtensionsTest.php": r"""<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Event;
use App\Models\EventGateStaff;
use App\Models\EventTicketTier;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

it('covers admin users list, categories events_count, gate assigned events, my waitlist/resale, layout update/delete, and whole-table booking rule', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'name' => 'Root Admin']);
    $organizer = User::factory()->create(['role' => UserRole::Organizer]);
    $staff = User::factory()->create(['role' => UserRole::GateStaff, 'name' => 'Khaled Diab']);
    $customer = User::factory()->create(['role' => UserRole::Customer, 'name' => 'Samer Halabi']);

    // 1. Admin Users List + Search + Role Filter
    Sanctum::actingAs($admin);
    $this->getJson('/api/v1/admin/users?q=Khaled&role=gate_staff')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $staff->id);

    // 2. Categories include events_count
    $cat = Category::factory()->create(['name' => 'Jazz', 'slug' => 'jazz-live']);
    $venue = Venue::factory()->create(['total_capacity' => 40]);

    // 3. Layout Create -> Update -> Delete (unused) AND 409 LAYOUT_IN_USE (used)
    Sanctum::actingAs($organizer);
    $layoutRes = $this->postJson("/api/v1/organizer/venues/{$venue->id}/layouts", [
        'schema_version' => 2,
        'layout_schema_json' => [
            'venue_type' => 'restaurant',
            'zones' => [['code' => 'Z1', 'floor' => 1, 'sale_mode' => 'table']],
        ],
        'seats' => [
            ['section_code' => 'Z1', 'row_label' => 'T1', 'seat_index_in_row' => 1, 'seat_number' => 'T1-1', 'x_coord' => 10, 'y_coord' => 10],
            ['section_code' => 'Z1', 'row_label' => 'T1', 'seat_index_in_row' => 2, 'seat_number' => 'T1-2', 'x_coord' => 20, 'y_coord' => 10],
        ],
    ])->assertCreated();

    $layoutId = (int) $layoutRes->json('data.id');

    // Organizer alias GET works
    $this->getJson("/api/v1/organizer/venues/{$venue->id}/layouts")->assertOk()->assertJsonCount(1, 'data');

    // PUT unused layout succeeds
    $this->putJson("/api/v1/organizer/layouts/{$layoutId}", [
        'schema_version' => 2,
        'layout_schema_json' => [
            'venue_type' => 'restaurant',
            'zones' => [['code' => 'Z1', 'floor' => 1, 'sale_mode' => 'table']],
        ],
        'seats' => [
            ['section_code' => 'Z1', 'row_label' => 'T1', 'seat_index_in_row' => 1, 'seat_number' => 'T1-1', 'x_coord' => 15, 'y_coord' => 15],
            ['section_code' => 'Z1', 'row_label' => 'T1', 'seat_index_in_row' => 2, 'seat_number' => 'T1-2', 'x_coord' => 25, 'y_coord' => 15],
        ],
    ])->assertOk()->assertJsonPath('data.seats_count', 2);

    // Create a second throwaway layout and delete it cleanly
    $unusedId = (int) $this->postJson("/api/v1/organizer/venues/{$venue->id}/layouts", [
        'layout_schema_json' => ['stage' => 'north'],
        'seats' => [['section_code' => 'A', 'row_label' => 'R1', 'seat_index_in_row' => 1, 'seat_number' => 'A1', 'x_coord' => 1, 'y_coord' => 1]],
    ])->assertCreated()->json('data.id');

    $this->deleteJson("/api/v1/organizer/layouts/{$unusedId}")->assertOk();

    // Link layoutId to a published event -> PUT & DELETE must now return 409 LAYOUT_IN_USE
    $event = Event::factory()->create([
        'organizer_user_id' => $organizer->id,
        'venue_id' => $venue->id,
        'venue_layout_id' => $layoutId,
        'category_id' => $cat->id,
        'anti_orphan_enabled' => false,
        'layout_snapshot_json' => [
            'venue_type' => 'restaurant',
            'zones' => [['code' => 'Z1', 'floor' => 1, 'sale_mode' => 'table']],
        ],
    ]);

    $this->putJson("/api/v1/organizer/layouts/{$layoutId}", [
        'layout_schema_json' => ['x' => 1],
        'seats' => [['section_code' => 'Z1', 'row_label' => 'T1', 'seat_index_in_row' => 1, 'seat_number' => 'T1-1', 'x_coord' => 1, 'y_coord' => 1]],
    ])->assertStatus(409)->assertJsonPath('error.code', 'LAYOUT_IN_USE');

    $this->deleteJson("/api/v1/organizer/layouts/{$layoutId}")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'LAYOUT_IN_USE');

    // Verify category events_count === 1
    $this->getJson('/api/v1/categories')
        ->assertOk()
        ->assertJsonFragment(['id' => $cat->id, 'events_count' => 1]);

    // 4. Whole-table booking rule (422 TABLE_MUST_BE_BOOKED_WHOLE) + seat map floor/table_code/sale_mode
    $tier = EventTicketTier::factory()->create(['event_id' => $event->id, 'price' => '150000.00', 'currency' => 'SYP']);
    $seatIds = DB::table('seats')->where('venue_layout_id', $layoutId)->orderBy('seat_index_in_row')->pluck('id')->all();
    $es1 = DB::table('event_seats')->insertGetId([
        'event_id' => $event->id, 'seat_id' => $seatIds[0], 'tier_id' => $tier->id,
        'row_label' => 'T1', 'seat_index_in_row' => 1, 'price' => '150000.00',
        'status' => 'available', 'version' => 1, 'created_at' => CarbonImmutable::now('UTC'), 'updated_at' => CarbonImmutable::now('UTC'),
    ]);
    $es2 = DB::table('event_seats')->insertGetId([
        'event_id' => $event->id, 'seat_id' => $seatIds[1], 'tier_id' => $tier->id,
        'row_label' => 'T1', 'seat_index_in_row' => 2, 'price' => '150000.00',
        'status' => 'available', 'version' => 1, 'created_at' => CarbonImmutable::now('UTC'), 'updated_at' => CarbonImmutable::now('UTC'),
    ]);

    $this->getJson("/api/v1/events/{$event->id}/seats")
        ->assertOk()
        ->assertJsonPath('data.seats.0.floor', 1)
        ->assertJsonPath('data.seats.0.table_code', 'T1')
        ->assertJsonPath('data.seats.0.sale_mode', 'table');

    Sanctum::actingAs($customer);
    // Booking only 1 of 2 seats on table T1 -> rejected with 422 TABLE_MUST_BE_BOOKED_WHOLE
    $this->withHeader('Idempotency-Key', 'table-partial-001')
        ->postJson("/api/v1/events/{$event->id}/holds", ['event_seat_ids' => [$es1]])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'TABLE_MUST_BE_BOOKED_WHOLE')
        ->assertJsonPath('error.details.table_code', 'T1');

    // Booking full table [es1, es2] -> 201 Created
    $this->withHeader('Idempotency-Key', 'table-whole-001')
        ->postJson("/api/v1/events/{$event->id}/holds", ['event_seat_ids' => [$es1, $es2]])
        ->assertCreated();

    // 5. Gate Staff Assigned Events (GET /api/v1/gate/events)
    EventGateStaff::query()->create([
        'event_id' => $event->id,
        'staff_user_id' => $staff->id,
        'assigned_by_user_id' => $organizer->id,
        'assigned_gate' => 'Gate-VIP',
    ]);

    Sanctum::actingAs($staff);
    $this->getJson('/api/v1/gate/events')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.event_id', $event->id)
        ->assertJsonPath('data.0.assigned_gate', 'Gate-VIP');

    // 6. My Waitlist & My Resale Listings return clean paginated envelopes
    Sanctum::actingAs($customer);
    $this->getJson('/api/v1/waitlist/mine')->assertOk()->assertJsonStructure(['data', 'links', 'meta']);
    $this->getJson('/api/v1/resale/listings/mine')->assertOk()->assertJsonStructure(['data', 'links', 'meta']);
});
""",

}

for path, content in files.items():
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path, "w", encoding="utf-8", newline="\n") as f:
        f.write(content)
    print(f"Created: {path}")

print(f"\nDone! Created {len(files)} files successfully.")
