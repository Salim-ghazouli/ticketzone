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
}
