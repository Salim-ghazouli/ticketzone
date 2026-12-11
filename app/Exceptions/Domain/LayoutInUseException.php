<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use Symfony\Component\HttpFoundation\Response;

final class LayoutInUseException extends DomainException
{
    public static function forLayout(int $layoutId): self
    {
        return new self(
            message: 'This venue layout is already linked to one or more events and cannot be modified or deleted.',
            details: ['layout_id' => $layoutId],
        );
    }

    public function httpStatus(): int
    {
        return Response::HTTP_CONFLICT; // 409
    }

    public function errorCode(): string
    {
        return 'LAYOUT_IN_USE';
    }
}
