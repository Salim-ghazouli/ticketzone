<?php

declare(strict_types=1);

namespace App\Enums;

enum GateScanResult: string
{
    case Accepted = 'accepted';
    case Rejected = 'rejected';
}
