<?php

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
