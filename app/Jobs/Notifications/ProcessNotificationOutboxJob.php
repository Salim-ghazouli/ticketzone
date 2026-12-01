<?php

declare(strict_types=1);

namespace App\Jobs\Notifications;

use App\Repositories\Contracts\NotificationOutboxRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ProcessNotificationOutboxJob implements ShouldQueue
{
    use Queueable;

    public function handle(
        NotificationOutboxRepositoryInterface $outbox,
        ConfigRepository $config,
    ): void {
        $maxRetries = (int) $config->get('ticketzone.notifications.max_retries', 3);
        $batchSize = (int) $config->get('ticketzone.notifications.outbox_batch_size', 100);
        $pending = $outbox->fetchPendingBatch($maxRetries, $batchSize);

        foreach ($pending as $log) {
            $now = CarbonImmutable::now('UTC');

            try {
                // Mock push/SMS delivery (redacted PII-safe log)
                Log::info('Dispatched outbox notification.', [
                    'notification_id' => $log->id,
                    'channel' => $log->channel->value,
                    'waitlist_entry_id' => $log->waitlist_entry_id,
                ]);
                $outbox->markSentAtomically($log->id, $now);
            } catch (Throwable) {
                $outbox->markFailedAttemptAtomically($log->id, $maxRetries, $now);
            }
        }
    }
}
