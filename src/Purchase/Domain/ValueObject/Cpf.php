<?php

declare(strict_types=1);

namespace App\Purchase\Domain\ValueObject;

use App\Purchase\Domain\Exception\InvalidCpf;

final readonly class Cpf
{
    private function __construct(
        private string $digits,
    ) {
    }

    public static function fromString(string $value): self
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';

        if (!self::isValid($digits)) {
            throw new InvalidCpf(sprintf('Invalid CPF: "%s".', $value));
        }

        return new self($digits);
    }

    public function toString(): string
    {
        return $this->digits;
    }

    public function masked(): string
    {
        return sprintf('***.%s.%s-**', substr($this->digits, 3, 3), substr($this->digits, 6, 3));
    }

    private static function isValid(string $digits): bool
    {
        if (11 !== strlen($digits)) {
            return false;
        }

        if (1 === preg_match('/^(\d)\1{10}$/', $digits)) {
            return false;
        }

        $first = self::calculateCheckDigit(substr($digits, 0, 9));
        $second = self::calculateCheckDigit(substr($digits, 0, 10));

        return $first === (int) $digits[9] && $second === (int) $digits[10];
    }

    private static function calculateCheckDigit(string $base): int
    {
        $sum = 0;
        $length = strlen($base);

        for ($i = 0; $i < $length; ++$i) {
            $sum += ((int) $base[$i]) * (($length + 1) - $i);
        }

        $remainder = $sum % 11;

        return $remainder < 2 ? 0 : 11 - $remainder;
    }
}
