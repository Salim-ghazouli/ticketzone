<?php

declare(strict_types=1);

namespace App\Enums;

enum WaitlistStatus: string
{
    case Waiting = 'waiting';
    case Offered = 'offered';
    case Fulfilled = 'fulfilled';
    case Expired = 'expired';
}
