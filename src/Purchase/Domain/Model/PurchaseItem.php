<?php

declare(strict_types=1);

namespace App\Purchase\Domain\Model;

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
    ) {
    }

    public static function create(ProductId $productId, int $quantity, Money $unitPrice): self
    {
        if ($quantity <= 0) {
            throw new InvalidQuantity(sprintf('Quantity must be greater than zero, got "%d".', $quantity));
        }

        return new self(PurchaseItemId::generate(), null, $productId, $quantity, $unitPrice);
    }

    public function withPurchaseId(PurchaseId $purchaseId): self
    {
        return new self($this->id, $purchaseId, $this->productId, $this->quantity, $this->unitPrice);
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
        return $this->unitPrice->multipliedBy($this->quantity);
    }
}
