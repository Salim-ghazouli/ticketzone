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
                'id', 'event_id', 'event_seat_id', 'owner_user_id', 'current_order_id',
                'version', 'status', 'assigned_gate', 'kid', 'qr_signature', 'used_at', 'created_at',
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
                'tk.id', 'tk.event_id', 'tk.owner_user_id', 'tk.current_order_id',
                'tk.version', 'tk.status', 'tk.assigned_gate', 'tk.kid', 'tk.qr_signature', 'tk.used_at', 'tk.created_at',
                'e.title AS event_title', 'e.starts_at AS event_starts_at', 'e.doors_open_at',
                'v.name AS venue_name', 'v.city AS venue_city',
                's.section_code', 's.row_label', 's.seat_number',
                'tt.name AS tier_name', 'tt.currency', 'es.price',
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
                'tk.id', 'tk.event_id', 'tk.owner_user_id', 'tk.current_order_id',
                'tk.version', 'tk.status', 'tk.assigned_gate', 'tk.kid', 'tk.qr_signature', 'tk.used_at', 'tk.created_at',
                'e.title AS event_title', 'e.starts_at AS event_starts_at', 'e.doors_open_at',
                'v.name AS venue_name', 'v.city AS venue_city',
                's.section_code', 's.row_label', 's.seat_number',
                'tt.name AS tier_name', 'tt.currency', 'es.price',
            ])
            ->where('tk.id', $ticketId)
            ->first();
    }
}
