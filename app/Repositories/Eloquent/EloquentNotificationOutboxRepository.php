<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\NotificationChannel;
use App\Enums\NotificationStatus;
use App\Models\NotificationLog;
use App\Repositories\Contracts\NotificationOutboxRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
final readonly class EloquentNotificationOutboxRepository implements NotificationOutboxRepositoryInterface
{
    public function enqueue(
        int $userId,
        ?int $waitlistEntryId,
        NotificationChannel $channel,
    ): NotificationLog {
        return NotificationLog::query()->create([
            'user_id' => $userId,
            'waitlist_entry_id' => $waitlistEntryId,
            'channel' => $channel,
            'status' => NotificationStatus::Pending,
            'retry_count' => 0,
            'sent_at' => null,
        ]);
    }

    /**
     * @return Collection<int, NotificationLog>
     */
    public function fetchPendingBatch(int $maxRetries, int $limit): Collection
    {
        return NotificationLog::query()
            ->select(['id', 'user_id', 'waitlist_entry_id', 'channel', 'status', 'retry_count', 'created_at'])
            ->where('status', NotificationStatus::Pending->value)
            ->where('retry_count', '<', $maxRetries)
            ->orderBy('created_at', 'asc')
            ->limit($limit)
            ->get();
    }

    public function markSentAtomically(int $notificationId, CarbonImmutable $now): bool
    {
        $affected = NotificationLog::query()
            ->where('id', $notificationId)
            ->where('status', NotificationStatus::Pending->value)
            ->update([
                'status' => NotificationStatus::Sent->value,
                'sent_at' => $now,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }

    public function markFailedAttemptAtomically(int $notificationId, int $maxRetries, CarbonImmutable $now): bool
    {
        $affected = DB::update(
            "UPDATE notification_logs
             SET retry_count = retry_count + 1,
                 status = IF(retry_count + 1 >= ?, ?, ?),
                 updated_at = ?
             WHERE id = ?
               AND status = ?",
            [
                $maxRetries,
                NotificationStatus::Failed->value,
                NotificationStatus::Pending->value,
                $now->format('Y-m-d H:i:s'),
                $notificationId,
                NotificationStatus::Pending->value,
            ],
        );

        return $affected === 1;
    }

    // أضف في app/Repositories/Eloquent/EloquentNotificationOutboxRepository.php:
    public function insertBulk(array $rows): int
    {
        if ($rows === []) {
            return 0;
        }

        $inserted = 0;
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('notification_logs')->insert($chunk);
            $inserted += count($chunk);
        }

        return $inserted;
    }

    public function paginateForUser(int $userId, int $perPage): LengthAwarePaginator
    {
        return DB::table('notification_logs')
            ->select(['id', 'user_id', 'waitlist_entry_id', 'type', 'channel', 'status', 'payload_json', 'read_at', 'created_at'])
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }

    public function markAsRead(int $notificationId, int $userId, CarbonImmutable $now): bool
    {
        return DB::table('notification_logs')
            ->where('id', $notificationId)
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => $now, 'updated_at' => $now]) === 1;
    }
}
