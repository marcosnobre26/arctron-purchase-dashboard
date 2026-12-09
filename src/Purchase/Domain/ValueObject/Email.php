<?php

declare(strict_types=1);

namespace App\Purchase\Domain\ValueObject;

use App\Purchase\Domain\Exception\InvalidArgumentException;

final readonly class Email
{
    private function __construct(
        private string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        if (1 !== preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $value)) {
            throw new InvalidArgumentException(sprintf('Invalid email: "%s".', $value));
        }

        return new self($value);
    }

    public function toString(): string
    {
        return $this->value;
    }
}
