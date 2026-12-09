<?php

declare(strict_types=1);

namespace App\Purchase\Domain\ValueObject;

use App\Purchase\Domain\Exception\InvalidArgumentException;

final readonly class ReferenceCode
{
    private function __construct(
        private string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        if ('' === $value) {
            throw new InvalidArgumentException('Reference code cannot be empty.');
        }

        if (strlen($value) > 100) {
            throw new InvalidArgumentException('Reference code cannot exceed 100 characters.');
        }

        if ($value !== trim($value)) {
            throw new InvalidArgumentException('Reference code cannot have leading or trailing whitespace.');
        }

        return new self($value);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
