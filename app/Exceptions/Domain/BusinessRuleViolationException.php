<?php
// app/Exceptions/Domain/BusinessRuleViolationException.php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use Symfony\Component\HttpFoundation\Response;

final class BusinessRuleViolationException extends DomainException
{
    private string $ruleCode;

    /**
     * @param array<string, scalar|array<array-key, scalar>|null> $details
     */
    public static function withCode(string $ruleCode, string $message, array $details = []): self
    {
        $instance = new self($message, $details);
        $instance->ruleCode = $ruleCode;

        return $instance;
    }

    public function httpStatus(): int
    {
        return Response::HTTP_UNPROCESSABLE_ENTITY; // 422
    }

    public function errorCode(): string
    {
        return $this->ruleCode;
    }
}
