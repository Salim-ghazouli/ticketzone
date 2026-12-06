<?php

declare(strict_types=1);

namespace App\Http\Requests\Organizer;

use App\DTOs\Organizer\UpdateEventSettingsData;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateEventSettingsRequest extends FormRequest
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
            'anti_orphan_enabled' => ['sometimes', 'boolean'],
            'max_holds_per_user' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'resale_allowed' => ['sometimes', 'boolean'],
            'max_resale_markup_ratio' => ['sometimes', 'string', 'regex:/^\d(\.\d{1,2})?$/'],
            'resale_cutoff_minutes' => ['sometimes', 'integer', 'min:0', 'max:10080'],
        ];
    }

    public function toDto(): UpdateEventSettingsData
    {
        /** @var array<string, mixed> $v */
        $v = $this->validated();

        return new UpdateEventSettingsData(
            eventId: (int) $this->route('eventId'),
            antiOrphanEnabled: isset($v['anti_orphan_enabled']) ? (bool) $v['anti_orphan_enabled'] : null,
            maxHoldsPerUser: isset($v['max_holds_per_user']) ? (int) $v['max_holds_per_user'] : null,
            resaleAllowed: isset($v['resale_allowed']) ? (bool) $v['resale_allowed'] : null,
            maxResaleMarkupRatio: isset($v['max_resale_markup_ratio']) ? (string) $v['max_resale_markup_ratio'] : null,
            resaleCutoffMinutes: isset($v['resale_cutoff_minutes']) ? (int) $v['resale_cutoff_minutes'] : null,
            ipAddress: $this->ip(),
        );
    }
}
