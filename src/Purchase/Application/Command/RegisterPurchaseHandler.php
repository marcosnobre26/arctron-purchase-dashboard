<?php

declare(strict_types=1);

namespace App\Purchase\Application\Command;

use App\Purchase\Domain\Model\Purchase;
use App\Purchase\Domain\Model\PurchaseItem;
use App\Purchase\Domain\Repository\PurchaseRepository;
use App\Purchase\Domain\ValueObject\CustomerId;
use App\Purchase\Domain\ValueObject\Money;
use App\Purchase\Domain\ValueObject\ProductId;
use App\Purchase\Domain\ValueObject\PurchaseId;
use App\Purchase\Domain\ValueObject\ReferenceCode;

final class RegisterPurchaseHandler
{
    public function __construct(
        private readonly PurchaseRepository $repository,
    ) {
    }

    public function __invoke(RegisterPurchaseCommand $command): void
    {
        $items = array_map(
            static fn (array $item): PurchaseItem => PurchaseItem::create(
                ProductId::fromString($item['productId']),
                $item['quantity'],
                Money::fromDecimalString($item['unitPrice']),
            ),
            $command->items,
        );

        $purchase = Purchase::register(
            PurchaseId::generate(),
            ReferenceCode::fromString($command->referenceCode),
            CustomerId::fromString($command->customerId),
            $command->purchasedAt,
            $items,
            Money::fromDecimalString($command->discountAmount),
            $command->notes,
        );

        $this->repository->save($purchase);
    }
}
