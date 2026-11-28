<?php

declare(strict_types=1);

namespace App\Enums;

enum LedgerAccountType: string
{
    case Gateway = 'gateway';
    case Escrow = 'escrow';
    case Organizer = 'organizer';
    case Seller = 'seller';
    case Revenue = 'revenue';
}
