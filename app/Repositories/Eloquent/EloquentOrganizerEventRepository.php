<?php
// app/Repositories/Eloquent/EloquentOrganizerEventRepository.php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\DTOs\Organizer\CreateEventData;
use App\DTOs\Organizer\TierDefinitionData;
use App\Enums\EventStatus;
use App\Enums\TicketStatus;
use App\Models\Event;
use App\Models\EventTicketTier;
use App\Repositories\Contracts\OrganizerEventRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class EloquentOrganizerEventRepository implements OrganizerEventRepositoryInterface
{
    public function findEventWithTiers(int $eventId): ?Event
    {
        return Event::query()
            ->select([
                'id',
                'organizer_user_id',
                'venue_id',
                'venue_layout_id',
                'category_id',
                'title',
                'description',
                'starts_at',
                'doors_open_at',
                'status',
                'resale_allowed',
                'max_resale_markup_ratio',
                'resale_cutoff_minutes',
                'max_holds_per_user',
                'snapshot_schema_version',
                'created_at',
                'updated_at',
                'anti_orphan_enabled',
            ])
            ->with([
                'ticketTiers' => static fn(Relation $q) => $q->select([
                    'id',
                    'event_id',
                    'name',
                    'currency',
                    'price',
                    'max_resale_price',
                    'assigned_gate',
                ])->orderBy('price'),
            ])
            ->where('id', $eventId)
            ->first();
    }

    public function createDraftEvent(CreateEventData $data): Event
    {
        return Event::query()->create([
            'organizer_user_id' => $data->organizerUserId,
            'venue_id' => $data->venueId,
            'venue_layout_id' => null,
            'category_id' => $data->categoryId,
            'title' => $data->title,
            'description' => $data->description,
            'starts_at' => $data->startsAt,
            'doors_open_at' => $data->doorsOpenAt,
            'status' => EventStatus::Draft,
            'resale_allowed' => $data->resaleAllowed,
            'max_resale_markup_ratio' => $data->maxResaleMarkupRatio,
            'resale_cutoff_minutes' => $data->resaleCutoffMinutes,
            'max_holds_per_user' => $data->maxHoldsPerUser,
            'snapshot_schema_version' => 1,
            'layout_snapshot_json' => null,
        ]);
    }

    /**
     * @param list<TierDefinitionData> $tiers
     * @return Collection<int, EventTicketTier>
     */
    public function createTicketTiers(int $eventId, array $tiers): Collection
    {
        $created = new Collection();

        foreach ($tiers as $tier) {
            $created->push(EventTicketTier::query()->create([
                'event_id' => $eventId,
                'name' => $tier->name,
                'currency' => $tier->currency,
                'price' => $tier->price,
                'max_resale_price' => $tier->maxResalePrice,
                'assigned_gate' => $tier->assignedGate,
            ]));
        }

        return $created;
    }

    /**
     * @param array<string, mixed> $layoutSnapshot
     */
    public function markPublishedAtomically(
        int $eventId,
        int $organizerUserId,
        int $venueLayoutId,
        int $snapshotSchemaVersion,
        array $layoutSnapshot,
        CarbonImmutable $now,
    ): bool {
        $affected = Event::query()
            ->where('id', $eventId)
            ->where('organizer_user_id', $organizerUserId)
            ->where('status', EventStatus::Draft->value)
            ->update([
                'venue_layout_id' => $venueLayoutId,
                'status' => EventStatus::Published->value,
                'snapshot_schema_version' => $snapshotSchemaVersion,
                'layout_snapshot_json' => json_encode($layoutSnapshot, JSON_THROW_ON_ERROR),
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }

    /**
     * @param list<array<string, mixed>> $seatRows
     */
    public function bulkInsertEventSeats(array $seatRows, int $chunkSize): void
    {
        foreach (array_chunk($seatRows, $chunkSize) as $chunk) {
            DB::table('event_seats')->insert($chunk);
        }
    }

    /**
     * @return array{total: int, available: int, held: int, sold: int, blocked: int}
     */
    public function getSeatOccupancyCounts(int $eventId): array
    {
        $row = DB::table('event_seats')
            ->selectRaw("
                COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN status = 'available' OR (status = 'held' AND hold_expires_at < UTC_TIMESTAMP()) THEN 1 ELSE 0 END), 0) AS available,
                COALESCE(SUM(CASE WHEN status = 'held' AND hold_expires_at >= UTC_TIMESTAMP() THEN 1 ELSE 0 END), 0) AS held,
                COALESCE(SUM(CASE WHEN status = 'sold' THEN 1 ELSE 0 END), 0) AS sold,
                COALESCE(SUM(CASE WHEN status = 'blocked' THEN 1 ELSE 0 END), 0) AS blocked
            ")
            ->where('event_id', $eventId)
            ->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'available' => (int) ($row->available ?? 0),
            'held' => (int) ($row->held ?? 0),
            'sold' => (int) ($row->sold ?? 0),
            'blocked' => (int) ($row->blocked ?? 0),
        ];
    }

    /**
     * @return list<array{tier_id: int, tier_name: string, currency: string, price: string, total: int, available: int, held: int, sold: int}>
     */
    public function getTierOccupancyBreakdown(int $eventId): array
    {
        $rows = DB::table('event_ticket_tiers AS t')
            ->leftJoin('event_seats AS es', 'es.tier_id', '=', 't.id')
            ->selectRaw("
                t.id AS tier_id,
                t.name AS tier_name,
                t.currency,
                t.price,
                COUNT(es.id) AS total,
                COALESCE(SUM(CASE WHEN es.status = 'available' OR (es.status = 'held' AND es.hold_expires_at < UTC_TIMESTAMP()) THEN 1 ELSE 0 END), 0) AS available,
                COALESCE(SUM(CASE WHEN es.status = 'held' AND es.hold_expires_at >= UTC_TIMESTAMP() THEN 1 ELSE 0 END), 0) AS held,
                COALESCE(SUM(CASE WHEN es.status = 'sold' THEN 1 ELSE 0 END), 0) AS sold
            ")
            ->where('t.event_id', $eventId)
            ->groupBy('t.id', 't.name', 't.currency', 't.price')
            ->orderBy('t.price')
            ->get();

        $result = [];
        foreach ($rows as $r) {
            $result[] = [
                'tier_id' => (int) $r->tier_id,
                'tier_name' => (string) $r->tier_name,
                'currency' => (string) $r->currency,
                'price' => (string) $r->price,
                'total' => (int) $r->total,
                'available' => (int) $r->available,
                'held' => (int) $r->held,
                'sold' => (int) $r->sold,
            ];
        }

        return $result;
    }

    /**
     * @return array{currency: string, gross_credits: string, total_debits: string}
     */
    public function getLedgerOrganizerRevenueTotals(int $eventId): array
    {
        // Authoritative financial balance derived strictly from append-only ledger_entries
        $row = DB::table('ledger_entries AS le')
            ->join('ledger_transactions AS lt', 'lt.id', '=', 'le.ledger_transaction_id')
            ->join('orders AS o', 'o.id', '=', 'lt.order_id')
            ->join('ledger_accounts AS la', 'la.id', '=', 'le.account_id')
            ->selectRaw("
                COALESCE(MAX(la.currency), 'SYP') AS currency,
                COALESCE(SUM(CASE WHEN le.direction = 'credit' THEN le.amount ELSE 0 END), '0.00') AS gross_credits,
                COALESCE(SUM(CASE WHEN le.direction = 'debit' THEN le.amount ELSE 0 END), '0.00') AS total_debits
            ")
            ->where('o.event_id', $eventId)
            ->where('la.account_type', 'organizer')
            ->first();

        return [
            'currency' => (string) ($row->currency ?? 'SYP'),
            'gross_credits' => number_format((float) ($row->gross_credits ?? '0.00'), 2, '.', ''),
            'total_debits' => number_format((float) ($row->total_debits ?? '0.00'), 2, '.', ''),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, object>
     */
    public function paginateIssuedTickets(int $eventId, int $perPage): LengthAwarePaginator
    {
        return DB::table('tickets AS tk')
            ->join('event_seats AS es', 'es.id', '=', 'tk.event_seat_id')
            ->join('seats AS s', 's.id', '=', 'es.seat_id')
            ->join('event_ticket_tiers AS tt', 'tt.id', '=', 'es.tier_id')
            ->join('users AS u', 'u.id', '=', 'tk.owner_user_id')
            ->select([
                'tk.id',
                'tk.version',
                'tk.status',
                'tk.assigned_gate',
                'tk.used_at',
                'tk.created_at',
                's.section_code',
                's.row_label',
                's.seat_number',
                'tt.name AS tier_name',
                'es.price',
                'tt.currency',
                'u.name AS owner_name',
            ])
            ->where('tk.event_id', $eventId)
            ->orderByDesc('tk.created_at')
            ->paginate($perPage);
    }
    // أضف تنفيذها في app/Repositories/Eloquent/EloquentOrganizerEventRepository.php:



    /** @return LengthAwarePaginator<int, object> */
    public function paginateOrganizerEvents(
        ?int $organizerUserId,
        ?EventStatus $status,
        ?string $search,
        int $perPage,
    ): LengthAwarePaginator {
        $seatStats = DB::table('event_seats')
            ->selectRaw("
            event_id,
            COUNT(*) AS total_seats,
            COALESCE(SUM(CASE WHEN status = 'sold' THEN 1 ELSE 0 END), 0) AS sold_seats
        ")
            ->groupBy('event_id');

        return DB::table('events AS e')
            ->join('venues AS v', 'v.id', '=', 'e.venue_id')
            ->join('categories AS c', 'c.id', '=', 'e.category_id')
            ->leftJoinSub($seatStats, 'ss', 'ss.event_id', '=', 'e.id')
            ->select([
                'e.id',
                'e.title',
                'e.status',
                'e.starts_at',
                'e.doors_open_at',
                'e.venue_id',
                'e.venue_layout_id',
                'e.anti_orphan_enabled',
                'v.name AS venue_name',
                'v.city AS venue_city',
                'c.id AS category_id',
                'c.name AS category_name',
                DB::raw('COALESCE(ss.total_seats, 0) AS total_seats'),
                DB::raw('COALESCE(ss.sold_seats, 0) AS sold_seats'),
            ])
            ->when($organizerUserId !== null, static fn($q) => $q->where('e.organizer_user_id', $organizerUserId))
            ->when($status !== null, static fn($q) => $q->where('e.status', $status->value))
            ->when($search !== null, static function ($q) use ($search): void {
                $escaped = addcslashes($search, '%_\\');
                $q->where('e.title', 'LIKE', '%' . $escaped . '%');
            })
            ->orderByDesc('e.created_at')
            ->paginate($perPage);
    }

    /** @return array{all: int, published: int, draft: int, completed: int, cancelled: int, sold_out: int} */
    public function countOrganizerEventsByStatus(?int $organizerUserId): array
    {
        $rows = DB::table('events')
            ->selectRaw('status, COUNT(*) AS cnt')
            ->when($organizerUserId !== null, static fn($q) => $q->where('organizer_user_id', $organizerUserId))
            ->groupBy('status')
            ->get();

        $counts = ['all' => 0, 'published' => 0, 'draft' => 0, 'completed' => 0, 'cancelled' => 0, 'sold_out' => 0];
        foreach ($rows as $row) {
            $key = (string) $row->status;
            $val = (int) $row->cnt;
            if (array_key_exists($key, $counts)) {
                $counts[$key] = $val;
            }
            $counts['all'] += $val;
        }

        return $counts;
    }

    public function updateEventSettingsAtomically(
        int $eventId,
        bool $antiOrphanEnabled,
        int $maxHoldsPerUser,
        bool $resaleAllowed,
        string $maxResaleMarkupRatio,
        int $resaleCutoffMinutes,
        CarbonImmutable $now,
    ): bool {
        $affected = Event::query()
            ->where('id', $eventId)
            ->update([
                'anti_orphan_enabled' => $antiOrphanEnabled,
                'max_holds_per_user' => $maxHoldsPerUser,
                'resale_allowed' => $resaleAllowed,
                'max_resale_markup_ratio' => $maxResaleMarkupRatio,
                'resale_cutoff_minutes' => $resaleCutoffMinutes,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }

    /** @return LengthAwarePaginator<int, object> */
    public function paginateIssuedTicketsFiltered(
        int $eventId,
        ?string $search,
        ?TicketStatus $status,
        int $perPage,
    ): LengthAwarePaginator {
        return DB::table('tickets AS tk')
            ->join('event_seats AS es', 'es.id', '=', 'tk.event_seat_id')
            ->join('seats AS s', 's.id', '=', 'es.seat_id')
            ->join('event_ticket_tiers AS tt', 'tt.id', '=', 'es.tier_id')
            ->join('users AS u', 'u.id', '=', 'tk.owner_user_id')
            ->select([
                'tk.id',
                'tk.version',
                'tk.status',
                'tk.assigned_gate',
                'tk.used_at',
                'tk.created_at',
                's.section_code',
                's.row_label',
                's.seat_number',
                'tt.name AS tier_name',
                'es.price',
                'tt.currency',
                'u.name AS owner_name',
            ])
            ->where('tk.event_id', $eventId)
            ->when($status !== null, static fn($q) => $q->where('tk.status', $status->value))
            ->when($search !== null, static function ($q) use ($search): void {
                $escaped = addcslashes($search, '%_\\');
                $q->where(static function ($sub) use ($escaped): void {
                    $sub->where('u.name', 'LIKE', '%' . $escaped . '%')
                        ->orWhere('tk.id', 'LIKE', $escaped . '%');
                });
            })
            ->orderByDesc('tk.created_at')
            ->paginate($perPage);
    }

    /** @return array{total_issued: int, inside_venue_used: int, listed_for_resale: int, active_held_seats: int} */
    public function getIssuedTicketsSummary(int $eventId): array
    {
        $ticketRow = DB::table('tickets')
            ->selectRaw("
            COUNT(*) AS total_issued,
            COALESCE(SUM(CASE WHEN status = 'used' THEN 1 ELSE 0 END), 0) AS inside_venue_used,
            COALESCE(SUM(CASE WHEN status IN ('listed', 'pending_sale') THEN 1 ELSE 0 END), 0) AS listed_for_resale
        ")
            ->where('event_id', $eventId)
            ->where('status', '!=', TicketStatus::Revoked->value)
            ->first();

        $heldSeats = DB::table('event_seats')
            ->where('event_id', $eventId)
            ->where('status', 'held')
            ->where('hold_expires_at', '>=', CarbonImmutable::now('UTC'))
            ->count();

        return [
            'total_issued' => (int) ($ticketRow->total_issued ?? 0),
            'inside_venue_used' => (int) ($ticketRow->inside_venue_used ?? 0),
            'listed_for_resale' => (int) ($ticketRow->listed_for_resale ?? 0),
            'active_held_seats' => $heldSeats,
        ];
    }

    /** @param callable(Collection<int, object>): void $callback */
    public function chunkIssuedTicketsForExport(int $eventId, ?TicketStatus $status, int $chunkSize, callable $callback): void
    {
        DB::table('tickets AS tk')
            ->join('event_seats AS es', 'es.id', '=', 'tk.event_seat_id')
            ->join('seats AS s', 's.id', '=', 'es.seat_id')
            ->join('event_ticket_tiers AS tt', 'tt.id', '=', 'es.tier_id')
            ->join('users AS u', 'u.id', '=', 'tk.owner_user_id')
            ->select([
                'tk.id',
                'tk.version',
                'tk.status',
                'tk.assigned_gate',
                'tk.used_at',
                'tk.created_at',
                's.section_code',
                's.row_label',
                's.seat_number',
                'tt.name AS tier_name',
                'es.price',
                'tt.currency',
                'u.name AS owner_name',
            ])
            ->where('tk.event_id', $eventId)
            ->when($status !== null, static fn($q) => $q->where('tk.status', $status->value))
            ->orderBy('tk.created_at')
            ->chunk($chunkSize, $callback);
    }
    // أضف في OrganizerEventRepositoryInterface و EloquentOrganizerEventRepository:
    public function cancelEventAtomically(int $eventId, CarbonImmutable $now): bool
    {
        $affected = DB::table('events')
            ->where('id', $eventId)
            ->whereIn('status', ['published', 'sold_out'])
            ->update(['status' => 'cancelled', 'updated_at' => $now]);

        if ($affected !== 1) {
            return false;
        }

        // Release active temporary holds and cancel active resale listings
        DB::table('event_seats')
            ->where('event_id', $eventId)
            ->where('status', 'held')
            ->update([
                'status' => 'available',
                'held_by_user_id' => null,
                'hold_token' => null,
                'hold_expires_at' => null,
                'updated_at' => $now,
            ]);

        DB::table('resale_listings AS rl')
            ->join('tickets AS tk', 'tk.id', '=', 'rl.ticket_id')
            ->where('tk.event_id', $eventId)
            ->whereIn('rl.status', ['active', 'reserved_waitlist'])
            ->update(['rl.status' => 'cancelled', 'rl.updated_at' => $now]);

        return true;
    }
}
