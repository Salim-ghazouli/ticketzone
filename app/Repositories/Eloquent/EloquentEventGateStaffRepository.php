<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\EventGateStaff;
use App\Models\User;
use App\Enums\UserRole;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use App\Repositories\Contracts\EventGateStaffRepositoryInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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
    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function searchActiveGateStaffUsers(?string $search, int $perPage): LengthAwarePaginator
    {
        $query = User::query()
            ->select(['id', 'name', 'phone'])
            ->where('role', UserRole::GateStaff->value)
            ->where('status', '!=', 'suspended');

        if ($search !== null && $search !== '') {
            $term = '%' . addcslashes($search, '%_\\') . '%';
            $query->where(static function ($sub) use ($term): void {
                $sub->where('name', 'like', $term)
                    ->orWhere('phone', 'like', $term);
            });
        }

        return $query->orderBy('name')->paginate($perPage);
    }

    /**
     * @return list<int>
     */
    public function findAssignedStaffIdsForEvent(int $eventId): array
    {
        /** @var list<int> $ids */
        $ids = EventGateStaff::query()
            ->where('event_id', $eventId)
            ->pluck('staff_user_id')
            ->map(static fn($id): int => (int) $id)
            ->values()
            ->all();

        return $ids;
    }
    // أضف التنفيذ في app/Repositories/Eloquent/EloquentEventGateStaffRepository.php:
    public function listAssignedEventsForStaff(int $staffUserId, bool $isAdmin): \Illuminate\Support\Collection
    {
        if ($isAdmin) {
            return DB::table('events AS e')
                ->join('venues AS v', 'v.id', '=', 'e.venue_id')
                ->select([
                    'e.id AS event_id',
                    'e.title',
                    'e.status',
                    'e.starts_at',
                    'e.doors_open_at',
                    'v.name AS venue_name',
                    'v.city AS venue_city',
                    DB::raw("'ALL' AS assigned_gate"),
                ])
                ->whereIn('e.status', ['published', 'sold_out'])
                ->orderBy('e.starts_at')
                ->get();
        }

        return DB::table('event_gate_staff AS egs')
            ->join('events AS e', 'e.id', '=', 'egs.event_id')
            ->join('venues AS v', 'v.id', '=', 'e.venue_id')
            ->select([
                'e.id AS event_id',
                'e.title',
                'e.status',
                'e.starts_at',
                'e.doors_open_at',
                'v.name AS venue_name',
                'v.city AS venue_city',
                'egs.assigned_gate',
            ])
            ->where('egs.staff_user_id', $staffUserId)
            ->whereIn('e.status', ['published', 'sold_out'])
            ->orderBy('e.starts_at')
            ->get();
    }
}
