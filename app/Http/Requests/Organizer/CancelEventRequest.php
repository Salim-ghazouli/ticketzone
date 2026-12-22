<?php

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
