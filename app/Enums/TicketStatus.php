<?php

declare(strict_types=1);

namespace App\Enums;

enum TicketStatus: string
{
    case Valid = 'valid';
    case Listed = 'listed';
    case PendingSale = 'pending_sale';
    case Used = 'used';
    case Revoked = 'revoked';
}
