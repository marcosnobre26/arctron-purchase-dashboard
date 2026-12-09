<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Persistence\Doctrine\Type;

use App\Purchase\Domain\ValueObject\PurchaseItemId;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

final class PurchaseItemIdType extends Type
{
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getGuidTypeDeclarationSQL($column);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if (!$value instanceof PurchaseItemId) {
            throw new \InvalidArgumentException(sprintf('Expected %s.', PurchaseItemId::class));
        }

        return $value->toString();
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?PurchaseItemId
    {
        if (null === $value) {
            return null;
        }

        if (!is_string($value)) {
            throw new \InvalidArgumentException(sprintf('Expected a string, got %s.', get_debug_type($value)));
        }

        return PurchaseItemId::fromString($value);
    }
}
