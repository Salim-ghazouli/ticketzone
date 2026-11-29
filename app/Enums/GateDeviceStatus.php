<?php

declare(strict_types=1);

namespace App\Enums;

enum GateDeviceStatus: string
{
    case Active = 'active';
    case Revoked = 'revoked';
}
