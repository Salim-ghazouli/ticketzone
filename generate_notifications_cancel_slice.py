import os

files = {
    "app/Events/EventPublished.php": r"""<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final readonly class EventPublished implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $eventId,
        public string $eventTitle,
        public int $categoryId,
        public string $venueCity,
    ) {
    }
}
""",

    "app/Jobs/QueueNewEventNotificationsJob.php": r"""<?php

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
""",

    "app/Listeners/DispatchNewEventNotificationsListener.php": r"""<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\EventPublished;
use App\Jobs\QueueNewEventNotificationsJob;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class DispatchNewEventNotificationsListener implements ShouldDispatchAfterCommit
{
    public function handle(EventPublished $event): void
    {
        QueueNewEventNotificationsJob::dispatch(
            eventId: $event->eventId,
            eventTitle: $event->eventTitle,
            categoryId: $event->categoryId,
            venueCity: $event->venueCity,
        );
    }
}
""",

    "app/DTOs/Organizer/SendEventNotificationData.php": r"""<?php

declare(strict_types=1);

namespace App\DTOs\Organizer;

use App\Enums\NotificationChannel;

final readonly class SendEventNotificationData
{
    public function __construct(
        public int $eventId,
        public string $title,
        public string $body,
        public NotificationChannel $channel,
        public ?string $ipAddress,
    ) {
    }
}
""",

    "app/Http/Requests/Organizer/SendEventNotificationRequest.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Requests\Organizer;

use App\DTOs\Organizer\SendEventNotificationData;
use App\Enums\NotificationChannel;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SendEventNotificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('create', Event::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:120'],
            'body' => ['required', 'string', 'min:5', 'max:500'],
            'channel' => ['sometimes', 'string', Rule::enum(NotificationChannel::class)],
        ];
    }

    public function toDto(): SendEventNotificationData
    {
        /** @var array{title: string, body: string, channel?: string} $v */
        $v = $this->validated();

        return new SendEventNotificationData(
            eventId: (int) $this->route('eventId'),
            title: trim($v['title']),
            body: trim($v['body']),
            channel: isset($v['channel']) ? NotificationChannel::from($v['channel']) : NotificationChannel::Push,
            ipAddress: $this->ip(),
        );
    }
}
""",

    "app/Services/Organizer/SendEventNotificationService.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Organizer;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Organizer\SendEventNotificationData;
use App\Enums\NotificationStatus;
use App\Exceptions\Domain\EventNotFoundException;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\NotificationOutboxRepositoryInterface;
use App\Repositories\Contracts\OrganizerEventRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class SendEventNotificationService
{
    public function __construct(
        private OrganizerEventRepositoryInterface $events,
        private TicketRepositoryInterface $tickets,
        private NotificationOutboxRepositoryInterface $outbox,
        private AuditLogRepositoryInterface $auditLogs,
    ) {
    }

    /**
     * @return array{event_id: int, recipients_count: int}
     */
    public function execute(SendEventNotificationData $data, User $actor): array
    {
        $event = $this->events->findEventWithTiers($data->eventId);
        if ($event === null) {
            throw EventNotFoundException::forId($data->eventId);
        }

        if (! Gate::forUser($actor)->allows('manage', $event)) {
            throw new AuthorizationException('You do not own this event.');
        }

        $ownerIds = $this->tickets->distinctActiveOwnerIdsForEvent($event->id);
        $now = CarbonImmutable::now('UTC');
        $payload = json_encode([
            'event_id' => $event->id,
            'title' => $data->title,
            'body' => $data->body,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        DB::transaction(function () use ($ownerIds, $data, $payload, $now, $actor, $event): void {
            $rows = array_map(static fn (int $uid): array => [
                'user_id' => $uid,
                'waitlist_entry_id' => null,
                'type' => 'organizer_announcement',
                'channel' => $data->channel->value,
                'status' => NotificationStatus::Pending->value,
                'payload_json' => $payload,
                'retry_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ], $ownerIds);

            $this->outbox->insertBulk($rows);

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $actor->id,
                action: 'organizer_notification_sent',
                entityType: 'events',
                entityId: (string) $event->id,
                metadata: ['recipients_count' => count($ownerIds), 'channel' => $data->channel->value],
                ipAddress: $data->ipAddress,
            ));
        });

        return ['event_id' => $event->id, 'recipients_count' => count($ownerIds)];
    }
}
""",

    "app/Http/Requests/Organizer/CancelEventRequest.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Requests\Organizer;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class CancelEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('create', Event::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ];
    }

    public function reason(): string
    {
        /** @var array{reason: string} $v */
        $v = $this->validated();

        return trim($v['reason']);
    }
}
""",

    "app/Services/Organizer/CancelEventService.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Organizer;

use App\DTOs\Auth\AuditEntryData;
use App\Enums\NotificationChannel;
use App\Enums\NotificationStatus;
use App\Exceptions\Domain\EventNotFoundException;
use App\Exceptions\Domain\InvalidStateTransitionException;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\NotificationOutboxRepositoryInterface;
use App\Repositories\Contracts\OrganizerEventRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class CancelEventService
{
    public function __construct(
        private OrganizerEventRepositoryInterface $events,
        private TicketRepositoryInterface $tickets,
        private NotificationOutboxRepositoryInterface $outbox,
        private AuditLogRepositoryInterface $auditLogs,
    ) {
    }

    /**
     * @return array{event_id: int, status: string, notified_ticket_holders: int}
     */
    public function execute(int $eventId, string $reason, User $actor, ?string $ipAddress): array
    {
        $event = $this->events->findEventWithTiers($eventId);
        if ($event === null) {
            throw EventNotFoundException::forId($eventId);
        }

        if (! Gate::forUser($actor)->allows('manage', $event)) {
            throw new AuthorizationException('You do not own this event.');
        }

        $now = CarbonImmutable::now('UTC');

        $notifiedCount = DB::transaction(function () use ($event, $reason, $actor, $ipAddress, $now): int {
            if (! $this->events->cancelEventAtomically($event->id, $now)) {
                throw InvalidStateTransitionException::forTransition('Event', (string) $event->status->value, 'cancelled');
            }

            $ownerIds = $this->tickets->distinctActiveOwnerIdsForEvent($event->id);
            $payload = json_encode([
                'event_id' => $event->id,
                'title' => 'إلغاء فعالية: ' . $event->title,
                'body' => sprintf('نأسف لإبلاغك بإلغاء فعالية "%s". السبب: %s. سيتم معالجة استرداد قيمة تذاكرك تلقائياً.', $event->title, $reason),
                'reason' => $reason,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

            $rows = array_map(static fn (int $uid): array => [
                'user_id' => $uid,
                'waitlist_entry_id' => null,
                'type' => 'event_cancelled',
                'channel' => NotificationChannel::Push->value,
                'status' => NotificationStatus::Pending->value,
                'payload_json' => $payload,
                'retry_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ], $ownerIds);

            $this->outbox->insertBulk($rows);

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $actor->id,
                action: 'event_cancelled',
                entityType: 'events',
                entityId: (string) $event->id,
                metadata: ['reason' => $reason, 'notified_ticket_holders' => count($ownerIds)],
                ipAddress: $ipAddress,
            ));

            return count($ownerIds);
        });

        return [
            'event_id' => $event->id,
            'status' => 'cancelled',
            'notified_ticket_holders' => $notifiedCount,
        ];
    }
}
""",

    "app/Http/Resources/Notification/UserNotificationResource.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Resources\Notification;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class UserNotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var object $r */
        $r = $this->resource;
        $payload = is_string($r->payload_json) ? json_decode($r->payload_json, true) : $r->payload_json;

        return [
            'id' => (int) $r->id,
            'type' => (string) $r->type,
            'channel' => (string) $r->channel,
            'status' => (string) $r->status,
            'title' => (string) ($payload['title'] ?? ''),
            'body' => (string) ($payload['body'] ?? ''),
            'event_id' => isset($payload['event_id']) ? (int) $payload['event_id'] : null,
            'waitlist_entry_id' => $r->waitlist_entry_id !== null ? (int) $r->waitlist_entry_id : null,
            'read_at' => $r->read_at !== null ? (string) $r->read_at : null,
            'created_at' => (string) $r->created_at,
        ];
    }
}
""",

    "app/Http/Controllers/Notification/ListNotificationsController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Notification;

use App\Http\Resources\Notification\UserNotificationResource;
use App\Models\User;
use App\Repositories\Contracts\NotificationOutboxRepositoryInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListNotificationsController
{
    public function __invoke(Request $request, NotificationOutboxRepositoryInterface $outbox): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $perPage = min(50, max(1, (int) $request->query('per_page', '20')));

        return UserNotificationResource::collection($outbox->paginateForUser($user->id, $perPage));
    }
}
""",

    "app/Http/Controllers/Notification/MarkNotificationReadController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Notification;

use App\Http\Resources\Common\MessageResource;
use App\Models\User;
use App\Repositories\Contracts\NotificationOutboxRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

final readonly class MarkNotificationReadController
{
    public function __invoke(Request $request, int $notificationId, NotificationOutboxRepositoryInterface $outbox): MessageResource
    {
        /** @var User $user */
        $user = $request->user();
        $outbox->markAsRead($notificationId, $user->id, CarbonImmutable::now('UTC'));

        return new MessageResource('Notification marked as read.');
    }
}
""",

    "app/Http/Controllers/Organizer/SendEventNotificationController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organizer;

use App\Http\Requests\Organizer\SendEventNotificationRequest;
use App\Models\User;
use App\Services\Organizer\SendEventNotificationService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class SendEventNotificationController
{
    public function __invoke(SendEventNotificationRequest $request, SendEventNotificationService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return new JsonResponse(['data' => $service->execute($request->toDto(), $actor)], Response::HTTP_ACCEPTED);
    }
}
""",

    "app/Http/Controllers/Organizer/CancelEventController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organizer;

use App\Http\Requests\Organizer\CancelEventRequest;
use App\Models\User;
use App\Services\Organizer\CancelEventService;
use Illuminate\Http\JsonResponse;

final readonly class CancelEventController
{
    public function __invoke(int $eventId, CancelEventRequest $request, CancelEventService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return new JsonResponse([
            'data' => $service->execute($eventId, $request->reason(), $actor, $request->ip()),
        ]);
    }
}
""",

    "tests/Feature/Notification/EventNotificationsFlowTest.php": r"""<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Jobs\QueueNewEventNotificationsJob;
use App\Models\Event;
use App\Models\Ticket;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('queues new-event notifications, lets organizer notify current ticket owners, and notifies holders on cancellation', function (): void {
    $organizer = User::factory()->create(['role' => UserRole::Organizer]);
    $buyer = User::factory()->create(['role' => UserRole::Customer]);
    $otherCustomer = User::factory()->create(['role' => UserRole::Customer]);

    $event = Event::factory()->create(['organizer_user_id' => $organizer->id, 'title' => 'Damascus Opera Night']);
    Ticket::factory()->create(['event_id' => $event->id, 'owner_user_id' => $buyer->id, 'status' => 'valid']);

    // 1. New event broadcast job notifies all verified customers
    QueueNewEventNotificationsJob::dispatchSync($event->id, $event->title, $event->category_id, 'Damascus');

    // 2. Organizer sends custom announcement ONLY to current ticket holders (buyer, not otherCustomer)
    Sanctum::actingAs($organizer);
    $this->postJson("/api/v1/organizer/events/{$event->id}/notifications", [
        'title' => 'تذكير بفتح الأبواب',
        'body' => 'تُفتح أبواب دار الأوبرا الساعة 7:00 مساءً، يرجى تجهيز رمز QR.',
    ])->assertAccepted()->assertJsonPath('data.recipients_count', 1);

    // 3. Organizer cancels event -> status becomes cancelled & buyer receives event_cancelled notification
    $this->postJson("/api/v1/organizer/events/{$event->id}/cancel", [
        'reason' => 'ظروف جوية طارئة تستدعي إلغاء العرض.',
    ])->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.notified_ticket_holders', 1);

    // 4. Buyer sees all 3 notifications (event_published, organizer_announcement, event_cancelled) & marks one read
    Sanctum::actingAs($buyer);
    $list = $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(3, 'data');
    $firstId = (int) $list->json('data.0.id');
    $this->patchJson("/api/v1/notifications/{$firstId}/read")->assertOk();

    // Other customer (without ticket) received ONLY event_published (1 notification)
    Sanctum::actingAs($otherCustomer);
    $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'data');
});
""",

}

for path, content in files.items():
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path, "w", encoding="utf-8", newline="\n") as f:
        f.write(content)
    print(f"Created: {path}")

print(f"\nDone! Created {len(files)} files successfully.")
