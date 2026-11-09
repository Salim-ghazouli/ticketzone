<?php
// app/Enums/EventSortOption.php

declare(strict_types=1);

namespace App\Enums;

enum EventSortOption: string
{
    case Recommended = 'recommended';
    case StartsAtAsc = 'starts_at_asc';
    case PriceAsc = 'price_asc';
    case PriceDesc = 'price_desc';
    case Popular = 'popular';
}
