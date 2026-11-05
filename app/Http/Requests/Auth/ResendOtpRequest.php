<?php
// app/Http/Requests/Auth/ResendOtpRequest.php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\ResendOtpData;
use Illuminate\Foundation\Http\FormRequest;

final class ResendOtpRequest extends FormRequest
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
        ];
    }

    public function toDto(): ResendOtpData
    {
        /** @var array{phone: string} $data */
        $data = $this->validated();

        return new ResendOtpData(
            phone: $data['phone'],
            ipAddress: $this->ip(),
        );
    }
}
