<?php
// app/Http/Requests/Auth/LoginRequest.php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\LoginData;
use Illuminate\Foundation\Http\FormRequest;

final class LoginRequest extends FormRequest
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
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'min:2', 'max:100'],
        ];
    }

    public function toDto(): LoginData
    {
        /** @var array{phone: string, password: string, device_name: string} $data */
        $data = $this->validated();

        return new LoginData(
            phone: $data['phone'],
            password: $data['password'],
            deviceName: trim($data['device_name']),
            ipAddress: $this->ip(),
        );
    }
}
