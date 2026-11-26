<?php
// app/Enums/EventSeatStatus.php

declare(strict_types=1);

namespace App\Enums;

enum EventSeatStatus: string
{
    case Available = 'available';
    case Held = 'held';
    case Sold = 'sold';
    case Blocked = 'blocked';
}
