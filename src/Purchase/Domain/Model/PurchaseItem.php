<?php

declare(strict_types=1);

namespace App\Purchase\Domain\Model;

use App\Purchase\Domain\Exception\InvalidArgumentException;
use App\Purchase\Domain\Exception\InvalidQuantity;
use App\Purchase\Domain\ValueObject\Money;
use App\Purchase\Domain\ValueObject\ProductId;
use App\Purchase\Domain\ValueObject\PurchaseId;
use App\Purchase\Domain\ValueObject\PurchaseItemId;

final readonly class PurchaseItem
{
    private function __construct(
        private PurchaseItemId $id,
        private ?PurchaseId $purchaseId,
        private ProductId $productId,
        private int $quantity,
        private Money $unitPrice,
        private Money $lineTotal,
    ) {
    }

    /**
     * $lineTotal is the authoritative amount of the line. It is given when the
     * source charges a line total that is not a multiple of the quantity
     * (e.g. 3 units for 100.00): $unitPrice is then the rounded per-unit value
     * and must stay within one cent per unit of $lineTotal. When omitted, the
     * line total is $unitPrice x $quantity.
     */
    public static function create(ProductId $productId, int $quantity, Money $unitPrice, ?Money $lineTotal = null): self
    {
        if ($quantity <= 0) {
            throw new InvalidQuantity(sprintf('Quantity must be greater than zero, got "%d".', $quantity));
        }

        $expected = $unitPrice->multipliedBy($quantity);
        $lineTotal ??= $expected;

        if (abs($lineTotal->cents() - $expected->cents()) >= $quantity) {
            throw new InvalidArgumentException(sprintf('Line total "%s" is not %d x "%s" within rounding.', $lineTotal->toDecimalString(), $quantity, $unitPrice->toDecimalString()));
        }

        return new self(PurchaseItemId::generate(), null, $productId, $quantity, $unitPrice, $lineTotal);
    }

    public function withPurchaseId(PurchaseId $purchaseId): self
    {
        return new self($this->id, $purchaseId, $this->productId, $this->quantity, $this->unitPrice, $this->lineTotal);
    }

    public function id(): PurchaseItemId
    {
        return $this->id;
    }

    public function purchaseId(): ?PurchaseId
    {
        return $this->purchaseId;
    }

    public function productId(): ProductId
    {
        return $this->productId;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function unitPrice(): Money
    {
        return $this->unitPrice;
    }

    public function lineTotal(): Money
    {
        return $this->lineTotal;
    }
}
