<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\NotificationChannel;
use App\Enums\NotificationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Repositories\Contracts\NotificationOutboxRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

final class QueueNewEventNotificationsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly int $eventId,
        public readonly string $eventTitle,
        public readonly int $categoryId,
        public readonly string $venueCity,
    ) {
    }

    public function handle(NotificationOutboxRepositoryInterface $outbox): void
    {
        $now = CarbonImmutable::now('UTC');
        $payload = json_encode([
            'event_id' => $this->eventId,
            'title' => 'فعالية جديدة على إيوان',
            'body' => sprintf('توفرت الآن تذاكر فعالية "%s" في %s.', $this->eventTitle, $this->venueCity),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        DB::table('users')
            ->select(['id'])
            ->where('role', UserRole::Customer->value)
            ->where('status', UserStatus::Active->value)
            ->whereNotNull('phone_verified_at')
            ->orderBy('id')
            ->chunkById(500, static function ($users) use ($outbox, $payload, $now): void {
                $rows = [];
                foreach ($users as $u) {
                    $rows[] = [
                        'user_id' => (int) $u->id,
                        'waitlist_entry_id' => null,
                        'type' => 'event_published',
                        'channel' => NotificationChannel::Push->value,
                        'status' => NotificationStatus::Pending->value,
                        'payload_json' => $payload,
                        'retry_count' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                $outbox->insertBulk($rows);
            });
    }
}
