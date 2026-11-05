<?php
// app/Services/Auth/LogoutUserService.php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Laravel\Sanctum\PersonalAccessToken;

final readonly class LogoutUserService
{
    public function __construct(
        private UserRepositoryInterface $users,
    ) {}

    public function execute(User $user): void
    {
        /** @var PersonalAccessToken|null $currentToken */
        $currentToken = $user->currentAccessToken();

        if ($currentToken !== null) {
            $this->users->revokeTokenById($user, (int) $currentToken->id);
        }
    }
}
