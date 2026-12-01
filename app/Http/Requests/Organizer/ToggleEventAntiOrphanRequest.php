<?php

declare(strict_types=1);

namespace App\Http\Requests\Organizer;

use App\DTOs\Organizer\ToggleEventAntiOrphanData;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class ToggleEventAntiOrphanRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && ! $user->isSuspended();
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'anti_orphan_enabled' => ['required', 'boolean'],
        ];
    }

    public function toDto(): ToggleEventAntiOrphanData
    {
        /** @var array{anti_orphan_enabled: bool} $v */
        $v = $this->validated();
        /** @var User $user */
        $user = $this->user();

        return new ToggleEventAntiOrphanData(
            eventId: (int) $this->route('eventId'),
            actorUserId: (int) $user->id,
            antiOrphanEnabled: (bool) $v['anti_orphan_enabled'],
            ipAddress: $this->ip(),
        );
    }
}
