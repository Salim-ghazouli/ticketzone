import os

files = {
    "database/migrations/2026_11_29_000001_create_event_gate_staff_table.php": r"""<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('event_gate_staff', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('staff_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('assigned_gate', 40);
            $table->timestamps();

            $table->unique(['event_id', 'staff_user_id'], 'uq_event_gate_staff_event_user');
            $table->index(['staff_user_id', 'event_id'], 'idx_event_gate_staff_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_gate_staff');
    }
};
""",

    "app/Models/EventGateStaff.php": r"""<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class EventGateStaff extends Model
{
    protected $table = 'event_gate_staff';

    protected $fillable = [
        'event_id',
        'staff_user_id',
        'assigned_by_user_id',
        'assigned_gate',
    ];

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function staffUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_user_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
""",

    "app/Repositories/Contracts/EventGateStaffRepositoryInterface.php": r"""<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\EventGateStaff;
use Illuminate\Support\Collection;

interface EventGateStaffRepositoryInterface
{
    public function findAssignment(int $eventId, int $staffUserId): ?EventGateStaff;

    public function upsertAssignment(
        int $eventId,
        int $staffUserId,
        int $assignedByUserId,
        string $assignedGate,
    ): EventGateStaff;

    public function removeAssignment(int $eventId, int $staffUserId): bool;

    /**
     * @return Collection<int, EventGateStaff>
     */
    public function listForEvent(int $eventId): Collection;
}
""",

    "app/Repositories/Eloquent/EloquentEventGateStaffRepository.php": r"""<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\EventGateStaff;
use App\Repositories\Contracts\EventGateStaffRepositoryInterface;
use Illuminate\Support\Collection;

final readonly class EloquentEventGateStaffRepository implements EventGateStaffRepositoryInterface
{
    private const COLUMNS = [
        'id',
        'event_id',
        'staff_user_id',
        'assigned_by_user_id',
        'assigned_gate',
        'created_at',
        'updated_at',
    ];

    public function findAssignment(int $eventId, int $staffUserId): ?EventGateStaff
    {
        return EventGateStaff::query()
            ->select(self::COLUMNS)
            ->where('event_id', $eventId)
            ->where('staff_user_id', $staffUserId)
            ->first();
    }

    public function upsertAssignment(
        int $eventId,
        int $staffUserId,
        int $assignedByUserId,
        string $assignedGate,
    ): EventGateStaff {
        return EventGateStaff::query()->updateOrCreate(
            [
                'event_id' => $eventId,
                'staff_user_id' => $staffUserId,
            ],
            [
                'assigned_by_user_id' => $assignedByUserId,
                'assigned_gate' => $assignedGate,
            ],
        );
    }

    public function removeAssignment(int $eventId, int $staffUserId): bool
    {
        $deleted = EventGateStaff::query()
            ->where('event_id', $eventId)
            ->where('staff_user_id', $staffUserId)
            ->delete();

        return $deleted === 1;
    }

    /**
     * @return Collection<int, EventGateStaff>
     */
    public function listForEvent(int $eventId): Collection
    {
        return EventGateStaff::query()
            ->select(self::COLUMNS)
            ->with(['staffUser:id,name,phone,role,status'])
            ->where('event_id', $eventId)
            ->orderBy('assigned_gate')
            ->orderBy('id')
            ->get();
    }
}
""",

    "app/DTOs/Gate/AssignEventGateStaffData.php": r"""<?php

declare(strict_types=1);

namespace App\DTOs\Gate;

final readonly class AssignEventGateStaffData
{
    public function __construct(
        public int $eventId,
        public int $staffUserId,
        public string $assignedGate,
        public ?string $ipAddress,
    ) {
    }
}
""",

    "app/DTOs/Gate/RegisterGateDeviceData.php": r"""<?php

declare(strict_types=1);

namespace App\DTOs\Gate;

use App\Enums\UserRole;
use Carbon\CarbonImmutable;

final readonly class RegisterGateDeviceData
{
    public function __construct(
        public int $eventId,
        public int $staffUserId,
        public UserRole $actorRole,
        public ?string $assignedGate,
        public CarbonImmutable $deviceTimestamp,
        public ?string $ipAddress,
    ) {
    }
}
""",

    "app/Http/Requests/Gate/AssignEventGateStaffRequest.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Requests\Gate;

use App\DTOs\Gate\AssignEventGateStaffData;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class AssignEventGateStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && ! $user->isSuspended();
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'staff_user_id' => ['required', 'integer', 'min:1'],
            'assigned_gate' => ['required', 'string', 'min:1', 'max:40'],
        ];
    }

    public function toDto(): AssignEventGateStaffData
    {
        /** @var array{staff_user_id: int|string, assigned_gate: string} $v */
        $v = $this->validated();

        return new AssignEventGateStaffData(
            eventId: (int) $this->route('eventId'),
            staffUserId: (int) $v['staff_user_id'],
            assignedGate: trim($v['assigned_gate']),
            ipAddress: $this->ip(),
        );
    }
}
""",

    "app/Http/Requests/Gate/RegisterGateDeviceRequest.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Requests\Gate;

use App\DTOs\Gate\RegisterGateDeviceData;
use App\Models\GateDevice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final class RegisterGateDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('operate', GateDevice::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'event_id' => ['required', 'integer', 'min:1'],
            'assigned_gate' => ['sometimes', 'nullable', 'string', 'min:1', 'max:40'],
            'device_timestamp' => ['required', 'date'],
        ];
    }

    public function toDto(): RegisterGateDeviceData
    {
        /** @var array{event_id: int|string, assigned_gate?: string|null, device_timestamp: string} $v */
        $v = $this->validated();
        /** @var User $user */
        $user = $this->user();

        $gate = isset($v['assigned_gate']) && trim($v['assigned_gate']) !== ''
            ? trim($v['assigned_gate'])
            : null;

        return new RegisterGateDeviceData(
            eventId: (int) $v['event_id'],
            staffUserId: (int) $user->id,
            actorRole: $user->role,
            assignedGate: $gate,
            deviceTimestamp: CarbonImmutable::parse($v['device_timestamp'])->utc(),
            ipAddress: $this->ip(),
        );
    }
}
""",

    "app/Services/Gate/AssignEventGateStaffService.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Gate;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Gate\AssignEventGateStaffData;
use App\Enums\UserRole;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\Event;
use App\Models\EventGateStaff;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\EventGateStaffRepositoryInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final readonly class AssignEventGateStaffService
{
    public function __construct(
        private EventGateStaffRepositoryInterface $assignments,
        private AuditLogRepositoryInterface $auditLogs,
    ) {
    }

    public function execute(AssignEventGateStaffData $data, User $actor): EventGateStaff
    {
        $event = Event::query()
            ->select(['id', 'organizer_user_id'])
            ->where('id', $data->eventId)
            ->first();

        if ($event === null) {
            throw EventNotFoundException::forId($data->eventId);
        }

        if ($actor->role !== UserRole::Admin && $event->organizer_user_id !== $actor->id) {
            throw new AuthorizationException('You are not authorized to manage gate staff for this event.');
        }

        $staffUser = User::query()
            ->select(['id', 'role', 'status'])
            ->where('id', $data->staffUserId)
            ->first();

        if ($staffUser === null || $staffUser->isSuspended() || $staffUser->role !== UserRole::GateStaff) {
            throw BusinessRuleViolationException::withCode(
                'INVALID_GATE_STAFF_USER',
                'Target user must be an active gate_staff account.',
            );
        }

        return DB::transaction(function () use ($data, $actor): EventGateStaff {
            $assignment = $this->assignments->upsertAssignment(
                eventId: $data->eventId,
                staffUserId: $data->staffUserId,
                assignedByUserId: $actor->id,
                assignedGate: $data->assignedGate,
            );

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $actor->id,
                action: 'event_gate_staff_assigned',
                entityType: 'event_gate_staff',
                entityId: (string) $assignment->id,
                metadata: [
                    'event_id' => $data->eventId,
                    'staff_user_id' => $data->staffUserId,
                    'assigned_gate' => $data->assignedGate,
                ],
                ipAddress: $data->ipAddress,
            ));

            return $assignment->load(['staffUser:id,name,phone,role,status']);
        });
    }
}
""",

    "app/Services/Gate/RemoveEventGateStaffService.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Gate;

use App\DTOs\Auth\AuditEntryData;
use App\Enums\UserRole;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\Event;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\EventGateStaffRepositoryInterface;
use App\Repositories\Contracts\GateDeviceRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final readonly class RemoveEventGateStaffService
{
    public function __construct(
        private EventGateStaffRepositoryInterface $assignments,
        private GateDeviceRepositoryInterface $devices,
        private AuditLogRepositoryInterface $auditLogs,
    ) {
    }

    public function execute(int $eventId, int $staffUserId, User $actor, ?string $ipAddress): int
    {
        $event = Event::query()
            ->select(['id', 'organizer_user_id'])
            ->where('id', $eventId)
            ->first();

        if ($event === null) {
            throw EventNotFoundException::forId($eventId);
        }

        if ($actor->role !== UserRole::Admin && $event->organizer_user_id !== $actor->id) {
            throw new AuthorizationException('You are not authorized to manage gate staff for this event.');
        }

        return DB::transaction(function () use ($eventId, $staffUserId, $actor, $ipAddress): int {
            $removed = $this->assignments->removeAssignment($eventId, $staffUserId);

            if (! $removed) {
                throw BusinessRuleViolationException::withCode(
                    'GATE_STAFF_ASSIGNMENT_NOT_FOUND',
                    'Gate staff assignment not found for this event.',
                );
            }

            $revokedDevices = $this->devices->revokeAllActiveForStaffOnEvent(
                eventId: $eventId,
                staffUserId: $staffUserId,
                now: CarbonImmutable::now('UTC'),
            );

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $actor->id,
                action: 'event_gate_staff_removed',
                entityType: 'events',
                entityId: (string) $eventId,
                metadata: [
                    'staff_user_id' => $staffUserId,
                    'revoked_devices_count' => $revokedDevices,
                ],
                ipAddress: $ipAddress,
            ));

            return $revokedDevices;
        });
    }
}
""",

    "app/Services/Gate/ListEventGateStaffService.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Gate;

use App\Enums\UserRole;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\Event;
use App\Models\EventGateStaff;
use App\Models\User;
use App\Repositories\Contracts\EventGateStaffRepositoryInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;

final readonly class ListEventGateStaffService
{
    public function __construct(
        private EventGateStaffRepositoryInterface $assignments,
    ) {
    }

    /**
     * @return Collection<int, EventGateStaff>
     */
    public function execute(int $eventId, User $actor): Collection
    {
        $event = Event::query()
            ->select(['id', 'organizer_user_id'])
            ->where('id', $eventId)
            ->first();

        if ($event === null) {
            throw EventNotFoundException::forId($eventId);
        }

        if ($actor->role !== UserRole::Admin && $event->organizer_user_id !== $actor->id) {
            throw new AuthorizationException('You are not authorized to view gate staff for this event.');
        }

        return $this->assignments->listForEvent($eventId);
    }
}
""",

    "app/Services/Gate/RegisterGateDeviceService.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Gate;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Gate\RegisterGateDeviceData;
use App\DTOs\Gate\RegisteredGateDeviceResult;
use App\Enums\UserRole;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\EventNotFoundException;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\EventGateStaffRepositoryInterface;
use App\Repositories\Contracts\GateDeviceRepositoryInterface;
use App\Repositories\Contracts\SeatHoldRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class RegisterGateDeviceService
{
    public function __construct(
        private SeatHoldRepositoryInterface $events,
        private EventGateStaffRepositoryInterface $assignments,
        private GateDeviceRepositoryInterface $devices,
        private AuditLogRepositoryInterface $auditLogs,
        private ConfigRepository $config,
    ) {
    }

    public function execute(RegisterGateDeviceData $data): RegisteredGateDeviceResult
    {
        if ($this->events->findBookableEventById($data->eventId) === null) {
            throw EventNotFoundException::forId($data->eventId);
        }

        $effectiveGate = $this->resolveAuthorizedGate($data);

        $serverNow = CarbonImmutable::now('UTC');
        $clockDriftMs = (int) $data->deviceTimestamp->diffInMilliseconds($serverNow, false);
        $maxDriftMs = (int) $this->config->get('ticketzone.gate.max_clock_drift_ms', 300000);

        if (abs($clockDriftMs) > $maxDriftMs) {
            throw BusinessRuleViolationException::withCode(
                'CLOCK_DRIFT_EXCEEDED',
                'Scanner device clock drift exceeds the allowed threshold. Sync device time and retry.',
                ['clock_drift_ms' => $clockDriftMs, 'max_allowed_ms' => $maxDriftMs],
            );
        }

        $plainToken = Str::random(64);
        $tokenHash = hash('sha256', $plainToken);

        $device = DB::transaction(function () use ($data, $effectiveGate, $tokenHash, $clockDriftMs) {
            $created = $this->devices->createDevice(
                eventId: $data->eventId,
                staffUserId: $data->staffUserId,
                assignedGate: $effectiveGate,
                deviceTokenHash: $tokenHash,
                clockDriftMs: $clockDriftMs,
            );

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $data->staffUserId,
                action: 'gate_device_registered',
                entityType: 'gate_devices',
                entityId: (string) $created->id,
                metadata: ['event_id' => $data->eventId, 'assigned_gate' => $effectiveGate],
                ipAddress: $data->ipAddress,
            ));

            return $created;
        });

        return new RegisteredGateDeviceResult($device, $plainToken, $serverNow);
    }

    private function resolveAuthorizedGate(RegisterGateDeviceData $data): string
    {
        if ($data->actorRole === UserRole::Admin) {
            return $data->assignedGate ?? 'Admin-Gate';
        }

        $assignment = $this->assignments->findAssignment($data->eventId, $data->staffUserId);

        if ($assignment === null) {
            throw new AuthorizationException('You are not assigned as gate staff for this event.');
        }

        return $assignment->assigned_gate;
    }
}
""",

    "app/Http/Resources/Gate/EventGateStaffResource.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Resources\Gate;

use App\Models\EventGateStaff;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EventGateStaff
 */
final class EventGateStaffResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'assignment_id' => $this->id,
            'event_id' => $this->event_id,
            'staff_user_id' => $this->staff_user_id,
            'assigned_gate' => $this->assigned_gate,
            'staff' => $this->relationLoaded('staffUser') && $this->staffUser !== null ? [
                'id' => $this->staffUser->id,
                'name' => $this->staffUser->name,
                'phone' => $this->staffUser->phone,
            ] : null,
            'assigned_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
""",

    "app/Http/Controllers/Gate/AssignEventGateStaffController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gate;

use App\Http\Requests\Gate\AssignEventGateStaffRequest;
use App\Http\Resources\Gate\EventGateStaffResource;
use App\Models\User;
use App\Services\Gate\AssignEventGateStaffService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class AssignEventGateStaffController
{
    public function __invoke(
        AssignEventGateStaffRequest $request,
        AssignEventGateStaffService $service,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $assignment = $service->execute($request->toDto(), $actor);

        return (new EventGateStaffResource($assignment))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
""",

    "app/Http/Controllers/Gate/ListEventGateStaffController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gate;

use App\Http\Resources\Gate\EventGateStaffResource;
use App\Models\User;
use App\Services\Gate\ListEventGateStaffService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListEventGateStaffController
{
    public function __invoke(
        Request $request,
        int $eventId,
        ListEventGateStaffService $service,
    ): AnonymousResourceCollection {
        /** @var User $actor */
        $actor = $request->user();

        return EventGateStaffResource::collection($service->execute($eventId, $actor));
    }
}
""",

    "app/Http/Controllers/Gate/RemoveEventGateStaffController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gate;

use App\Models\User;
use App\Services\Gate\RemoveEventGateStaffService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class RemoveEventGateStaffController
{
    public function __invoke(
        Request $request,
        int $eventId,
        int $staffUserId,
        RemoveEventGateStaffService $service,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $revokedDevices = $service->execute($eventId, $staffUserId, $actor, $request->ip());

        return response()->json([
            'data' => [
                'message' => 'Gate staff removed from event successfully.',
                'revoked_devices_count' => $revokedDevices,
            ],
        ]);
    }
}
""",

    "tests/Feature/Gate/EventGateStaffAuthorizationTest.php": r"""<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Event;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    Storage::fake('local');
    $kp = sodium_crypto_sign_keypair();
    config()->set('ticketzone.signing.active_kid', 'tz-staff-auth-v1');
    config()->set('ticketzone.signing.private_key_base64', base64_encode(sodium_crypto_sign_secretkey($kp)));
    config()->set('ticketzone.signing.public_key_base64', base64_encode(sodium_crypto_sign_publickey($kp)));
});

it('blocks unassigned gate_staff, enforces authoritative assigned_gate, and cascades device revocation on removal', function (): void {
    $organizer = User::factory()->create();
    $otherOrganizer = User::factory()->create();
    $staff = User::factory()->create(['role' => UserRole::GateStaff]);
    $customer = User::factory()->create();

    $event = Event::factory()->create(['organizer_user_id' => $organizer->id]);

    // 1. Unassigned gate_staff is blocked (403)
    Sanctum::actingAs($staff);
    $this->postJson('/api/v1/gate/devices/register', [
        'event_id' => $event->id,
        'assigned_gate' => 'Gate-A',
        'device_timestamp' => CarbonImmutable::now('UTC')->toIso8601String(),
    ])->assertForbidden();

    // 2. Another organizer cannot assign staff to this event (403)
    Sanctum::actingAs($otherOrganizer);
    $this->postJson("/api/v1/organizer/events/{$event->id}/gate-staff", [
        'staff_user_id' => $staff->id,
        'assigned_gate' => 'Gate-VIP',
    ])->assertForbidden();

    // 3. Cannot assign a regular customer account as gate_staff (422)
    Sanctum::actingAs($organizer);
    $this->postJson("/api/v1/organizer/events/{$event->id}/gate-staff", [
        'staff_user_id' => $customer->id,
        'assigned_gate' => 'Gate-VIP',
    ])->assertUnprocessable()->assertJsonPath('error.code', 'INVALID_GATE_STAFF_USER');

    // 4. Event owner assigns gate_staff to Gate-VIP
    $this->postJson("/api/v1/organizer/events/{$event->id}/gate-staff", [
        'staff_user_id' => $staff->id,
        'assigned_gate' => 'Gate-VIP',
    ])->assertCreated()->assertJsonPath('data.assigned_gate', 'Gate-VIP');

    // 5. Assigned staff registers device; server enforces Gate-VIP even if client sends another gate
    Sanctum::actingAs($staff);
    $reg = $this->postJson('/api/v1/gate/devices/register', [
        'event_id' => $event->id,
        'assigned_gate' => 'Gate-Spoofed',
        'device_timestamp' => CarbonImmutable::now('UTC')->toIso8601String(),
    ])->assertCreated()->assertJsonPath('data.assigned_gate', 'Gate-VIP');

    $deviceToken = (string) $reg->json('data.device_token');

    // 6. Organizer removes staff -> active gate device is automatically revoked
    Sanctum::actingAs($organizer);
    $this->deleteJson("/api/v1/organizer/events/{$event->id}/gate-staff/{$staff->id}")
        ->assertOk()
        ->assertJsonPath('data.revoked_devices_count', 1);

    // 7. Previously issued device token is immediately blocked from downloading manifest
    Sanctum::actingAs($staff);
    $this->withHeader('X-Gate-Device-Token', $deviceToken)
        ->getJson("/api/v1/gate/events/{$event->id}/manifest")
        ->assertForbidden();
});
""",

}

for path, content in files.items():
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path, "w", encoding="utf-8", newline="\n") as f:
        f.write(content)
    print(f"Created/Updated: {path}")

print(f"\nDone! Wrote {len(files)} files successfully.")
