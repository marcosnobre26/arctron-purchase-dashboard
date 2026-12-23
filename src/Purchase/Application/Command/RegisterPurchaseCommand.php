<?php

declare(strict_types=1);

namespace App\Purchase\Application\Command;

use App\Purchase\Domain\ValueObject\Email;

final readonly class RegisterPurchaseCommand
{
    /**
     * @param list<array{productName: string, quantity: int, unitPrice: string, lineTotal?: string}> $items
     */
    public function __construct(
        public string $referenceCode,
        public \DateTimeImmutable $purchasedAt,
        public string $discountAmount,
        public ?string $notes,
        public string $customerName,
        public Email $customerEmail,
        public ?string $customerDocument,
        public array $items,
    ) {
    }
}
