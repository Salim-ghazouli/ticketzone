<?php
// app/Enums/EventStatus.php

declare(strict_types=1);

namespace App\Enums;

enum EventStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case SoldOut = 'sold_out';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /**
     * @return list<string>
     */
    public static function publiclyVisibleValues(): array
    {
        return [
            self::Published->value,
            self::SoldOut->value,
        ];
    }
}
