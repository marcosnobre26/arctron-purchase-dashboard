<?php

declare(strict_types=1);

namespace App\Purchase\Application\Command;

/**
 * @property list<array{productId: string, quantity: int, unitPrice: string}> $items
 */
final readonly class RegisterPurchaseCommand
{
    /**
     * @param list<array{productId: string, quantity: int, unitPrice: string}> $items
     */
    public function __construct(
        public string $referenceCode,
        public string $customerId,
        public \DateTimeImmutable $purchasedAt,
        public string $discountAmount,
        public ?string $notes,
        public array $items,
    ) {
    }
}
