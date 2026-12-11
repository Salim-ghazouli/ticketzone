<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListAdminUsersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Enforced by role:admin middleware
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'string', 'min:1', 'max:100'],
            'role' => ['sometimes', 'string', Rule::enum(UserRole::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function search(): ?string
    {
        /** @var array{q?: string} $v */
        $v = $this->validated();

        return isset($v['q']) ? trim($v['q']) : null;
    }

    public function roleFilter(): ?UserRole
    {
        /** @var array{role?: string} $v */
        $v = $this->validated();

        return isset($v['role']) ? UserRole::from($v['role']) : null;
    }

    public function perPage(): int
    {
        /** @var array{per_page?: int|string} $v */
        $v = $this->validated();

        return isset($v['per_page']) ? (int) $v['per_page'] : 15;
    }
}
