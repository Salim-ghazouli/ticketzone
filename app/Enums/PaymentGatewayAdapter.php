<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentGatewayAdapter: string
{
    case Mock = 'mock';
    case Voucher = 'voucher';
    case Sandbox = 'sandbox';
    case Stripe = 'stripe';
}
