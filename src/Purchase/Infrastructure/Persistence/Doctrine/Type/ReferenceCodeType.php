<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Persistence\Doctrine\Type;

use App\Purchase\Domain\ValueObject\ReferenceCode;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

final class ReferenceCodeType extends Type
{
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getStringTypeDeclarationSQL(['length' => 100]);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        if (!$value instanceof ReferenceCode) {
            throw new \InvalidArgumentException(sprintf('Expected %s.', ReferenceCode::class));
        }

        return $value->toString();
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?ReferenceCode
    {
        if (null === $value) {
            return null;
        }

        if (!is_string($value)) {
            throw new \InvalidArgumentException(sprintf('Expected a string, got %s.', get_debug_type($value)));
        }

        return ReferenceCode::fromString($value);
    }
}
