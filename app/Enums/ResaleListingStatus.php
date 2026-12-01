<?php

declare(strict_types=1);

namespace App\Enums;

enum ResaleListingStatus: string
{
    case Active = 'active';
    case ReservedWaitlist = 'reserved_waitlist';
    case PendingSale = 'pending_sale';
    case Sold = 'sold';
    case Cancelled = 'cancelled';
}
