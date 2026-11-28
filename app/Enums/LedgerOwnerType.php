<?php

declare(strict_types=1);

namespace App\Enums;

enum LedgerOwnerType: string
{
    case System = 'system';
    case Organizer = 'organizer';
    case User = 'user';
    case Gateway = 'gateway';
}
