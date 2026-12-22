<?php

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
