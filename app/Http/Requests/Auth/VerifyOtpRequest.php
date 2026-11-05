<?php
// app/Http/Requests/Auth/VerifyOtpRequest.php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\VerifyOtpData;
use Illuminate\Foundation\Http\FormRequest;

final class VerifyOtpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'code' => ['required', 'string', 'digits:6'],
            'device_name' => ['required', 'string', 'min:2', 'max:100'],
        ];
    }

    public function toDto(): VerifyOtpData
    {
        /** @var array{phone: string, code: string, device_name: string} $data */
        $data = $this->validated();

        return new VerifyOtpData(
            phone: $data['phone'],
            code: $data['code'],
            deviceName: trim($data['device_name']),
            ipAddress: $this->ip(),
        );
    }
}

