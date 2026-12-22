<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Repositories\Contracts\TicketRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class EloquentTicketRepository implements TicketRepositoryInterface
{
    public function ensureActiveSigningKey(string $kid, string $publicKeyBase64): void
    {
        $exists = DB::table('signing_keys')->where('kid', $kid)->exists();

        if ($exists) {
            return;
        }

        $now = CarbonImmutable::now('UTC');
        DB::table('signing_keys')->insert([
            'kid' => $kid,
            'public_key' => $publicKeyBase64,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @param list<array{id: string, event_id: int, event_seat_id: int, owner_user_id: int, current_order_id: int, assigned_gate: string, kid: string, qr_signature: string}> $ticketRows
     */
    public function createTicketsWithInitialHistory(array $ticketRows, CarbonImmutable $now): void
    {
        $ticketsPayload = [];
        $historyPayload = [];

        foreach ($ticketRows as $row) {
            $ticketsPayload[] = [
                'id' => $row['id'],
                'event_id' => $row['event_id'],
                'event_seat_id' => $row['event_seat_id'],
                'owner_user_id' => $row['owner_user_id'],
                'current_order_id' => $row['current_order_id'],
                'version' => 1,
                'status' => TicketStatus::Valid->value,
                'assigned_gate' => $row['assigned_gate'],
                'kid' => $row['kid'],
                'qr_signature' => $row['qr_signature'],
                'used_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $historyPayload[] = [
                'ticket_id' => $row['id'],
                'from_user_id' => null,
                'to_user_id' => $row['owner_user_id'],
                'order_id' => $row['current_order_id'],
                'new_version' => 1,
                'transferred_at' => $now,
            ];
        }

        DB::table('tickets')->insert($ticketsPayload);
        DB::table('ticket_ownership_history')->insert($historyPayload);
    }

    /**
     * @return Collection<int, Ticket>
     */
    public function getTicketsForOrder(int $orderId): Collection
    {
        return Ticket::query()
            ->select([
                'id',
                'event_id',
                'event_seat_id',
                'owner_user_id',
                'current_order_id',
                'version',
                'status',
                'assigned_gate',
                'kid',
                'qr_signature',
                'used_at',
                'created_at',
            ])
            ->where('current_order_id', $orderId)
            ->orderBy('event_seat_id')
            ->get();
    }

    /**
     * @return LengthAwarePaginator<int, object>
     */
    public function paginateForOwner(int $ownerUserId, int $perPage): LengthAwarePaginator
    {
        return DB::table('tickets AS tk')
            ->join('events AS e', 'e.id', '=', 'tk.event_id')
            ->join('venues AS v', 'v.id', '=', 'e.venue_id')
            ->join('event_seats AS es', 'es.id', '=', 'tk.event_seat_id')
            ->join('seats AS s', 's.id', '=', 'es.seat_id')
            ->join('event_ticket_tiers AS tt', 'tt.id', '=', 'es.tier_id')
            ->select([
                'tk.id',
                'tk.event_id',
                'tk.owner_user_id',
                'tk.current_order_id',
                'tk.version',
                'tk.status',
                'tk.assigned_gate',
                'tk.kid',
                'tk.qr_signature',
                'tk.used_at',
                'tk.created_at',
                'e.title AS event_title',
                'e.starts_at AS event_starts_at',
                'e.doors_open_at',
                'v.name AS venue_name',
                'v.city AS venue_city',
                's.section_code',
                's.row_label',
                's.seat_number',
                'tt.name AS tier_name',
                'tt.currency',
                'es.price',
            ])
            ->where('tk.owner_user_id', $ownerUserId)
            ->orderByDesc('tk.created_at')
            ->paginate($perPage);
    }

    public function findDetailById(string $ticketId): ?object
    {
        return DB::table('tickets AS tk')
            ->join('events AS e', 'e.id', '=', 'tk.event_id')
            ->join('venues AS v', 'v.id', '=', 'e.venue_id')
            ->join('event_seats AS es', 'es.id', '=', 'tk.event_seat_id')
            ->join('seats AS s', 's.id', '=', 'es.seat_id')
            ->join('event_ticket_tiers AS tt', 'tt.id', '=', 'es.tier_id')
            ->select([
                'tk.id',
                'tk.event_id',
                'tk.owner_user_id',
                'tk.current_order_id',
                'tk.version',
                'tk.status',
                'tk.assigned_gate',
                'tk.kid',
                'tk.qr_signature',
                'tk.used_at',
                'tk.created_at',
                'e.title AS event_title',
                'e.starts_at AS event_starts_at',
                'e.doors_open_at',
                'v.name AS venue_name',
                'v.city AS venue_city',
                's.section_code',
                's.row_label',
                's.seat_number',
                'tt.name AS tier_name',
                'tt.currency',
                'es.price',
            ])
            ->where('tk.id', $ticketId)
            ->first();
    }
    // أضف تنفيذها في app/Repositories/Eloquent/EloquentTicketRepository.php:
    /**
     * @return list<array{ticket_id: string, version: int, status: string, assigned_gate: string, kid: string}>
     */
    public function getManifestEntriesForEvent(int $eventId): array
    {
        $rows = DB::table('tickets')
            ->select(['id', 'version', 'status', 'assigned_gate', 'kid'])
            ->where('event_id', $eventId)
            ->orderBy('id')
            ->get();

        $entries = [];
        foreach ($rows as $row) {
            $entries[] = [
                'ticket_id' => (string) $row->id,
                'version' => (int) $row->version,
                'status' => (string) $row->status,
                'assigned_gate' => (string) $row->assigned_gate,
                'kid' => (string) $row->kid,
            ];
        }

        return $entries;
    }

    /**
     * @return list<array{kid: string, public_key: string, status: string}>
     */
    public function getVerifiableSigningKeys(): array
    {
        $rows = DB::table('signing_keys')
            ->select(['kid', 'public_key', 'status'])
            ->whereIn('status', ['active', 'grace'])
            ->orderBy('kid')
            ->get();

        $keys = [];
        foreach ($rows as $row) {
            $keys[] = [
                'kid' => (string) $row->kid,
                'public_key' => (string) $row->public_key,
                'status' => (string) $row->status,
            ];
        }

        return $keys;
    }

    public function markUsedAtomically(
        string $ticketId,
        int $eventId,
        int $expectedVersion,
        CarbonImmutable $usedAt,
        CarbonImmutable $now,
    ): bool {
        // Sets status='used' and used_at together to satisfy chk_tickets_used_timestamp
        $affected = DB::table('tickets')
            ->where('id', $ticketId)
            ->where('event_id', $eventId)
            ->where('version', $expectedVersion)
            ->where('status', TicketStatus::Valid->value)
            ->update([
                'status' => TicketStatus::Used->value,
                'used_at' => $usedAt,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }
    // أضف تنفيذها في app/Repositories/Eloquent/EloquentTicketRepository.php:
    public function findTicketContextForResaleForUpdate(string $ticketId): ?object
    {
        return DB::table('tickets AS tk')
            ->join('event_seats AS es', 'es.id', '=', 'tk.event_seat_id')
            ->join('event_ticket_tiers AS tt', 'tt.id', '=', 'es.tier_id')
            ->join('events AS e', 'e.id', '=', 'tk.event_id')
            ->select([
                'tk.id AS ticket_id',
                'tk.event_id',
                'tk.event_seat_id',
                'tk.owner_user_id',
                'tk.version',
                'tk.status',
                'es.tier_id',
                'es.price AS original_price',
                'tt.currency',
                'tt.max_resale_price AS tier_max_resale_price',
                'e.starts_at',
                'e.resale_allowed',
                'e.max_resale_markup_ratio',
                'e.resale_cutoff_minutes',
            ])
            ->where('tk.id', $ticketId)
            ->lockForUpdate()
            ->first();
    }

    public function transitionStatusAtomically(
        string $ticketId,
        TicketStatus $fromStatus,
        TicketStatus $toStatus,
        ?int $expectedOwnerUserId,
        CarbonImmutable $now,
    ): bool {
        $affected = DB::table('tickets')
            ->where('id', $ticketId)
            ->where('status', $fromStatus->value)
            ->when($expectedOwnerUserId !== null, static fn($q) => $q->where('owner_user_id', $expectedOwnerUserId))
            ->update([
                'status' => $toStatus->value,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }

    public function transferOwnershipAtomically(
        string $ticketId,
        int $fromUserId,
        int $toUserId,
        int $orderId,
        int $expectedCurrentVersion,
        string $newKid,
        string $newQrSignature,
        CarbonImmutable $now,
    ): bool {
        $newVersion = $expectedCurrentVersion + 1;

        $affected = DB::table('tickets')
            ->where('id', $ticketId)
            ->where('owner_user_id', $fromUserId)
            ->where('version', $expectedCurrentVersion)
            ->where('status', TicketStatus::PendingSale->value)
            ->update([
                'owner_user_id' => $toUserId,
                'current_order_id' => $orderId,
                'version' => $newVersion,
                'status' => TicketStatus::Valid->value,
                'kid' => $newKid,
                'qr_signature' => $newQrSignature,
                'updated_at' => $now,
            ]);

        if ($affected !== 1) {
            return false;
        }

        DB::table('ticket_ownership_history')->insert([
            'ticket_id' => $ticketId,
            'from_user_id' => $fromUserId,
            'to_user_id' => $toUserId,
            'order_id' => $orderId,
            'new_version' => $newVersion,
            'transferred_at' => $now,
        ]);

        return true;
    }
    // أضف في TicketRepositoryInterface و EloquentTicketRepository:
    /** @return list<int> */
    public function distinctActiveOwnerIdsForEvent(int $eventId): array
    {
        return DB::table('tickets')
            ->where('event_id', $eventId)
            ->whereIn('status', ['valid', 'listed', 'pending_sale'])
            ->distinct()
            ->pluck('owner_user_id')
            ->map(static fn($id): int => (int) $id)
            ->all();
    }
}
