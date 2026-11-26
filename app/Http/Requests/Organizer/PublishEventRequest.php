<?php
// app/Http/Requests/Organizer/PublishEventRequest.php

declare(strict_types=1);

namespace App\Http\Requests\Organizer;

use App\DTOs\Organizer\PublishEventData;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class PublishEventRequest extends FormRequest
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
            'venue_layout_id' => ['required', 'integer', 'min:1'],
            'section_tier_map' => ['required', 'array', 'min:1'],
            'section_tier_map.*' => ['required', 'integer', 'min:1'],
        ];
    }

    public function toDto(): PublishEventData
    {
        /** @var array{venue_layout_id: int|string, section_tier_map: array<string, int|string>} $v */
        $v = $this->validated();
        /** @var User $user */
        $user = $this->user();

        $map = [];
        foreach ($v['section_tier_map'] as $sectionCode => $tierId) {
            $map[(string) $sectionCode] = (int) $tierId;
        }

        return new PublishEventData(
            eventId: (int) $this->route('eventId'),
            organizerUserId: (int) $user->id,
            venueLayoutId: (int) $v['venue_layout_id'],
            sectionTierMap: $map,
            ipAddress: $this->ip(),
        );
    }
}
