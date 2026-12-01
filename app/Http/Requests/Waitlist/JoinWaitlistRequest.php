<?php

declare(strict_types=1);

namespace App\Http\Requests\Waitlist;

use App\DTOs\Waitlist\JoinWaitlistData;
use App\Models\ResaleListing;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class JoinWaitlistRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('participate', ResaleListing::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'tier_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function toDto(): JoinWaitlistData
    {
        /** @var array{tier_id: int|string} $v */
        $v = $this->validated();
        /** @var User $user */
        $user = $this->user();

        return new JoinWaitlistData(
            eventId: (int) $this->route('eventId'),
            tierId: (int) $v['tier_id'],
            userId: (int) $user->id,
            ipAddress: $this->ip(),
        );
    }
}
