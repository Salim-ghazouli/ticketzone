<?php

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
