<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Persistence\Doctrine\Type;

use App\Purchase\Domain\ValueObject\Money;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

final class MoneyType extends Type
{
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getDecimalTypeDeclarationSQL([
            'precision' => 12,
            'scale' => 2,
        ]);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if (!$value instanceof Money) {
            throw new \InvalidArgumentException(sprintf('Expected %s.', Money::class));
        }

        return $value->toDecimalString();
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Money
    {
        if (null === $value) {
            return null;
        }

        if (!is_string($value)) {
            throw new \InvalidArgumentException(sprintf('Expected a string, got %s.', get_debug_type($value)));
        }

        return Money::fromDecimalString($value);
    }
}
