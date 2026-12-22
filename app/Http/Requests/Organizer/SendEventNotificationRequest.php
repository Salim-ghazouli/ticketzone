<?php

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
