<?php

declare(strict_types=1);

namespace App\Purchase\Domain\ValueObject;

use App\Purchase\Domain\Exception\InvalidArgumentException;

final readonly class Money
{
    private function __construct(
        private int $cents,
    ) {
    }

    public static function fromCents(int $cents): self
    {
        return new self($cents);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public static function fromDecimalString(string $value): self
    {
        $parts = explode('.', $value);

        if (count($parts) > 2) {
            throw new InvalidArgumentException(sprintf('Invalid monetary value: "%s".', $value));
        }

        $sign = 1;
        $integerPart = $parts[0];

        if (str_starts_with($integerPart, '-')) {
            $sign = -1;
            $integerPart = substr($integerPart, 1);
        }

        if ('' === $integerPart || !ctype_digit($integerPart)) {
            throw new InvalidArgumentException(sprintf('Invalid monetary value: "%s".', $value));
        }

        $fractionPart = $parts[1] ?? '';

        if (strlen($fractionPart) > 2 || ('' !== $fractionPart && !ctype_digit($fractionPart))) {
            throw new InvalidArgumentException(sprintf('Invalid monetary value: "%s".', $value));
        }

        $fractionPart = str_pad($fractionPart, 2, '0');

        $cents = ((int) $integerPart) * 100 + ((int) $fractionPart);

        return new self($sign * $cents);
    }

    public function cents(): int
    {
        return $this->cents;
    }

    public function toDecimalString(): string
    {
        $sign = $this->cents < 0 ? '-' : '';
        $absolute = abs($this->cents);
        $integer = intdiv($absolute, 100);
        $fraction = $absolute % 100;

        return sprintf('%s%d.%02d', $sign, $integer, $fraction);
    }

    public function plus(self $other): self
    {
        return new self($this->cents + $other->cents);
    }

    public function minus(self $other): self
    {
        return new self($this->cents - $other->cents);
    }

    public function multipliedBy(int $multiplier): self
    {
        return new self($this->cents * $multiplier);
    }

    public function isNegative(): bool
    {
        return $this->cents < 0;
    }

    public function isGreaterThan(self $other): bool
    {
        return $this->cents > $other->cents;
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }
}
