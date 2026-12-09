<?php

declare(strict_types=1);

namespace App\Purchase\Domain\Model;

use App\Purchase\Domain\Exception\DiscountExceedsGrossAmount;
use App\Purchase\Domain\Exception\InvalidDiscount;
use App\Purchase\Domain\Exception\PurchaseMustHaveItems;
use App\Purchase\Domain\ValueObject\CustomerId;
use App\Purchase\Domain\ValueObject\Money;
use App\Purchase\Domain\ValueObject\PurchaseId;
use App\Purchase\Domain\ValueObject\ReferenceCode;

final readonly class Purchase
{
    /**
     * @param list<PurchaseItem> $items
     */
    private function __construct(
        private PurchaseId $id,
        private ReferenceCode $referenceCode,
        private CustomerId $customerId,
        private \DateTimeImmutable $purchasedAt,
        private array $items,
        private Money $discount,
        private ?string $notes,
    ) {
    }

    /**
     * @param list<PurchaseItem> $items
     */
    public static function register(
        PurchaseId $id,
        ReferenceCode $referenceCode,
        CustomerId $customerId,
        \DateTimeImmutable $purchasedAt,
        array $items,
        Money $discount,
        ?string $notes = null,
    ): self {
        if (0 === count($items)) {
            throw new PurchaseMustHaveItems('A purchase must have at least one item.');
        }

        if ($discount->isNegative()) {
            throw new InvalidDiscount('Discount cannot be negative.');
        }

        $items = array_map(
            static fn (PurchaseItem $item): PurchaseItem => $item->withPurchaseId($id),
            $items,
        );

        $gross = self::calculateGross($items);

        if ($gross->minus($discount)->isNegative()) {
            throw new DiscountExceedsGrossAmount('Discount cannot exceed the gross amount.');
        }

        return new self($id, $referenceCode, $customerId, $purchasedAt, $items, $discount, $notes);
    }

    public function id(): PurchaseId
    {
        return $this->id;
    }

    public function referenceCode(): ReferenceCode
    {
        return $this->referenceCode;
    }

    public function customerId(): CustomerId
    {
        return $this->customerId;
    }

    public function purchasedAt(): \DateTimeImmutable
    {
        return $this->purchasedAt;
    }

    /**
     * @return list<PurchaseItem>
     */
    public function items(): array
    {
        return $this->items;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function grossAmount(): Money
    {
        return self::calculateGross($this->items);
    }

    public function discount(): Money
    {
        return $this->discount;
    }

    public function netAmount(): Money
    {
        return $this->grossAmount()->minus($this->discount);
    }

    /**
     * @param list<PurchaseItem> $items
     */
    private static function calculateGross(array $items): Money
    {
        $total = Money::zero();

        foreach ($items as $item) {
            $total = $total->plus($item->lineTotal());
        }

        return $total;
    }
}
