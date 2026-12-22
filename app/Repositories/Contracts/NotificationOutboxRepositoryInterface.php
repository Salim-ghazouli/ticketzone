<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Enums\NotificationChannel;
use App\Models\NotificationLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

interface NotificationOutboxRepositoryInterface
{
    public function enqueue(
        int $userId,
        ?int $waitlistEntryId,
        NotificationChannel $channel,
    ): NotificationLog;

    /**
     * @return Collection<int, NotificationLog>
     */
    public function fetchPendingBatch(int $maxRetries, int $limit): Collection;

    public function markSentAtomically(int $notificationId, CarbonImmutable $now): bool;

    public function markFailedAttemptAtomically(int $notificationId, int $maxRetries, CarbonImmutable $now): bool;
    // أضف في app/Repositories/Contracts/NotificationOutboxRepositoryInterface.php:
    /** @param list<array<string, mixed>> $rows */
    public function insertBulk(array $rows): int;

    /** @return \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, object> */
    public function paginateForUser(int $userId, int $perPage): \Illuminate\Contracts\Pagination\LengthAwarePaginator;

    public function markAsRead(int $notificationId, int $userId, \Carbon\CarbonImmutable $now): bool;
}
