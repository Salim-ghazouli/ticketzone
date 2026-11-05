<?php
// app/Http/Resources/Common/MessageResource.php

declare(strict_types=1);

namespace App\Http\Resources\Common;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class MessageResource extends JsonResource
{
    public function __construct(private readonly string $messageText)
    {
        parent::__construct(null);
    }

    /**
     * @return array<string, string>
     */
    public function toArray(Request $request): array
    {
        return [
            'message' => $this->messageText,
        ];
    }
}
