<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use DomainException as BaseDomainException;

abstract class DomainException extends BaseDomainException
{
    /**
     * @param array<string, scalar|array<array-key, scalar>|null> $details
     */
    public function __construct(
        string $message,
        private readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    abstract public function httpStatus(): int;

    abstract public function errorCode(): string;

    /**
     * @return array<string, scalar|array<array-key, scalar>|null>
     */
    public function details(): array
    {
        return $this->details;
    }
}
