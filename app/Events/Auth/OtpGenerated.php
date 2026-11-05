<?php
// app/Events/Auth/OtpGenerated.php

declare(strict_types=1);

namespace App\Events\Auth;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final readonly class OtpGenerated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $userId,
        public string $phone,
        #[\SensitiveParameter]
        public string $plainOtpCode,
    ) {}
}
