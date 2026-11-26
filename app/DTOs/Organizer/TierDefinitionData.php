<?php
// app/DTOs/Organizer/TierDefinitionData.php

declare(strict_types=1);

namespace App\DTOs\Organizer;

final readonly class TierDefinitionData
{
    public function __construct(
        public string $name,
        public string $currency,
        public string $price,
        public ?string $maxResalePrice,
        public string $assignedGate,
    ) {}
}
