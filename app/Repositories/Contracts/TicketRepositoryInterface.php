<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface TicketRepositoryInterface
{
    public function ensureActiveSigningKey(string $kid, string $publicKeyBase64): void;

    /**
     * @param list<array{id: string, event_id: int, event_seat_id: int, owner_user_id: int, current_order_id: int, assigned_gate: string, kid: string, qr_signature: string}> $ticketRows
     */
    public function createTicketsWithInitialHistory(array $ticketRows, CarbonImmutable $now): void;

    /**
     * @return Collection<int, Ticket>
     */
    public function getTicketsForOrder(int $orderId): Collection;

    /**
     * @return LengthAwarePaginator<int, object>
     */
    public function paginateForOwner(int $ownerUserId, int $perPage): LengthAwarePaginator;

    public function findDetailById(string $ticketId): ?object;
    // أضف هذه التواقيع في app/Repositories/Contracts/TicketRepositoryInterface.php:
    /** @return list<array{ticket_id: string, version: int, status: string, assigned_gate: string, kid: string}> */
    public function getManifestEntriesForEvent(int $eventId): array;

    /** @return list<array{kid: string, public_key: string, status: string}> */
    public function getVerifiableSigningKeys(): array;

    public function markUsedAtomically(
        string $ticketId,
        int $eventId,
        int $expectedVersion,
        CarbonImmutable $usedAt,
        CarbonImmutable $now,
    ): bool;
    // أضف هذه التواقيع في app/Repositories/Contracts/TicketRepositoryInterface.php:
    public function findTicketContextForResaleForUpdate(string $ticketId): ?object;

    public function transitionStatusAtomically(
        string $ticketId,
        \App\Enums\TicketStatus $fromStatus,
        \App\Enums\TicketStatus $toStatus,
        ?int $expectedOwnerUserId,
        CarbonImmutable $now,
    ): bool;

    public function transferOwnershipAtomically(
        string $ticketId,
        int $fromUserId,
        int $toUserId,
        int $orderId,
        int $expectedCurrentVersion,
        string $newKid,
        string $newQrSignature,
        CarbonImmutable $now,
    ): bool;

    public function distinctActiveOwnerIdsForEvent(int $eventId): array;
}
