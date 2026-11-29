<?php

declare(strict_types=1);

namespace App\Http\Requests\Gate;

use App\DTOs\Gate\DownloadManifestData;
use App\Models\GateDevice;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class DownloadGateManifestRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $token = $this->header('X-Gate-Device-Token');

        if (is_string($token) && trim($token) !== '') {
            $this->merge(['device_token' => trim($token)]);
        }
    }

    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('operate', GateDevice::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'device_token' => ['required', 'string', 'min:32', 'max:128'],
            'refresh' => ['sometimes', 'boolean'],
        ];
    }

    public function toDto(): DownloadManifestData
    {
        /** @var array{device_token: string, refresh?: bool|int|string} $v */
        $v = $this->validated();
        /** @var User $user */
        $user = $this->user();

        return new DownloadManifestData(
            eventId: (int) $this->route('eventId'),
            staffUserId: (int) $user->id,
            plainDeviceToken: $v['device_token'],
            forceRefresh: filter_var($v['refresh'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );
    }
}
