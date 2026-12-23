<?php

declare(strict_types=1);

namespace App\Tests\Purchase\Unit;

use App\Purchase\Domain\Exception\DiscountExceedsGrossAmount;
use App\Purchase\Domain\Exception\InvalidArgumentException;
use App\Purchase\Domain\Exception\InvalidDiscount;
use App\Purchase\Domain\Exception\InvalidQuantity;
use App\Purchase\Domain\Exception\PurchaseMustHaveItems;
use App\Purchase\Domain\Model\Purchase;
use App\Purchase\Domain\Model\PurchaseItem;
use App\Purchase\Domain\ValueObject\CustomerId;
use App\Purchase\Domain\ValueObject\Money;
use App\Purchase\Domain\ValueObject\ProductId;
use App\Purchase\Domain\ValueObject\PurchaseId;
use App\Purchase\Domain\ValueObject\ReferenceCode;
use PHPUnit\Framework\TestCase;

final class PurchaseTest extends TestCase
{
    public function testGrossAmountSumsLineTotals(): void
    {
        $purchase = $this->createPurchase(Money::zero());

        $this->assertSame(2950, $purchase->grossAmount()->cents());
    }

    public function testNetAmountIsGrossMinusDiscount(): void
    {
        $purchase = $this->createPurchase(Money::fromCents(250));

        $this->assertSame(2700, $purchase->netAmount()->cents());
    }

    public function testExplicitLineTotalIsUsedForGrossWhenUnitPriceIsRounded(): void
    {
        $item = PurchaseItem::create(ProductId::generate(), 3, Money::fromCents(3333), Money::fromCents(10000));

        $purchase = Purchase::register(
            PurchaseId::generate(),
            ReferenceCode::fromString('REF-ROUND'),
            CustomerId::generate(),
            new \DateTimeImmutable('2026-12-09 10:00:00'),
            [$item],
            Money::zero(),
        );

        $this->assertSame(10000, $item->lineTotal()->cents());
        $this->assertSame(10000, $purchase->grossAmount()->cents());
    }

    public function testLineTotalDefaultsToUnitPriceTimesQuantity(): void
    {
        $item = PurchaseItem::create(ProductId::generate(), 3, Money::fromCents(3333));

        $this->assertSame(9999, $item->lineTotal()->cents());
    }

    public function testLineTotalMustBeWithinRoundingOfUnitPriceTimesQuantity(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PurchaseItem::create(ProductId::generate(), 3, Money::fromCents(3333), Money::fromCents(10002));
    }

    public function testRegisterThrowsWhenItemsAreEmpty(): void
    {
        $this->expectException(PurchaseMustHaveItems::class);

        Purchase::register(
            PurchaseId::generate(),
            ReferenceCode::fromString('REF-001'),
            CustomerId::generate(),
            new \DateTimeImmutable('2026-12-09 10:00:00'),
            [],
            Money::zero(),
        );
    }

    public function testRegisterThrowsWhenDiscountExceedsGrossAmount(): void
    {
        $this->expectException(DiscountExceedsGrossAmount::class);

        $this->createPurchase(Money::fromCents(99999));
    }

    public function testRegisterThrowsWhenDiscountIsNegative(): void
    {
        $this->expectException(InvalidDiscount::class);

        $this->createPurchase(Money::fromCents(-1));
    }

    public function testItemsReturnsACopy(): void
    {
        $purchase = $this->createPurchase(Money::zero());

        $items = $purchase->items();
        unset($items[0]);

        $this->assertCount(3, $purchase->items());
        $this->assertCount(2, $items);
    }

    public function testPurchaseItemRejectsNonPositiveQuantity(): void
    {
        $this->expectException(InvalidQuantity::class);

        PurchaseItem::create(ProductId::generate(), 0, Money::fromCents(100));
    }

    private function createPurchase(Money $discount): Purchase
    {
        return Purchase::register(
            PurchaseId::generate(),
            ReferenceCode::fromString('REF-001'),
            CustomerId::generate(),
            new \DateTimeImmutable('2026-12-09 10:00:00'),
            [
                PurchaseItem::create(ProductId::generate(), 2, Money::fromCents(1000)),
                PurchaseItem::create(ProductId::generate(), 1, Money::fromCents(500)),
                PurchaseItem::create(ProductId::generate(), 3, Money::fromCents(150)),
            ],
            $discount,
            'some notes',
        );
    }
}
