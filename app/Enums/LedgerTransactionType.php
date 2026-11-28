<?php

declare(strict_types=1);

namespace App\Enums;

enum LedgerTransactionType: string
{
    case PrimarySale = 'primary_sale';
    case EscrowHold = 'escrow_hold';
    case ResaleSettle = 'resale_settle';
    case Refund = 'refund';
}
