<?php

declare(strict_types=1);

namespace App\Enums;

enum RefundReason: string
{
    case HoldExpired = 'hold_expired';
    case TransferFailed = 'transfer_failed';
    case EventCancelled = 'event_cancelled';
}
