<?php
// app/Http/Requests/Auth/RegisterCustomerRequest.php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\RegisterCustomerData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

final class RegisterCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'password' => ['required', 'string', Password::min(8)->letters()->numbers()],
        ];
    }

    public function toDto(): RegisterCustomerData
    {
        /** @var array{name: string, phone: string, password: string} $data */
        $data = $this->validated();

        return new RegisterCustomerData(
            name: trim($data['name']),
            phone: $data['phone'],
            password: $data['password'],
            ipAddress: $this->ip(),
        );
    }
}
