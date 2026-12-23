<?php

declare(strict_types=1);

namespace App\Purchase\Application\Command;

use App\Purchase\Domain\Exception\PurchaseAlreadyRegistered;
use App\Purchase\Domain\Model\Customer;
use App\Purchase\Domain\Model\Product;
use App\Purchase\Domain\Model\Purchase;
use App\Purchase\Domain\Model\PurchaseItem;
use App\Purchase\Domain\Repository\CustomerRepository;
use App\Purchase\Domain\Repository\ProductRepository;
use App\Purchase\Domain\Repository\PurchaseRepository;
use App\Purchase\Domain\ValueObject\Money;
use App\Purchase\Domain\ValueObject\PurchaseId;
use App\Purchase\Domain\ValueObject\ReferenceCode;

final class RegisterPurchaseHandler
{
    public function __construct(
        private readonly PurchaseRepository $purchaseRepository,
        private readonly CustomerRepository $customerRepository,
        private readonly ProductRepository $productRepository,
    ) {
    }

    public function __invoke(RegisterPurchaseCommand $command): RegisterPurchaseResult
    {
        $customer = $this->resolveCustomer($command);
        $items = $this->resolveItems($command->items);

        $purchase = Purchase::register(
            PurchaseId::generate(),
            ReferenceCode::fromString($command->referenceCode),
            $customer->id(),
            $command->purchasedAt,
            $items,
            Money::fromDecimalString($command->discountAmount),
            $command->notes,
        );

        try {
            $this->purchaseRepository->save($purchase);

            return new RegisterPurchaseResult($purchase, true);
        } catch (PurchaseAlreadyRegistered) {
            $existing = $this->purchaseRepository->findByReferenceCode(
                ReferenceCode::fromString($command->referenceCode),
            );

            if (null === $existing) {
                throw new \LogicException('Purchase was reported as registered but could not be found.');
            }

            return new RegisterPurchaseResult($existing, false);
        }
    }

    private function resolveCustomer(RegisterPurchaseCommand $command): Customer
    {
        $customer = null;

        if (null !== $command->customerDocument && '' !== $command->customerDocument) {
            $customer = $this->customerRepository->findByDocument($command->customerDocument);
        }

        $customer ??= $this->customerRepository->findByEmail($command->customerEmail);

        if (null === $customer) {
            $customer = Customer::create($command->customerName, $command->customerEmail, $command->customerDocument);
            $this->customerRepository->save($customer);

            return $customer;
        }

        if ($customer->name() !== $command->customerName) {
            $customer->rename($command->customerName);
        }

        return $customer;
    }

    /**
     * @param list<array{productName: string, quantity: int, unitPrice: string, lineTotal?: string}> $items
     *
     * @return list<PurchaseItem>
     */
    private function resolveItems(array $items): array
    {
        $result = [];
        $resolved = [];

        foreach ($items as $item) {
            $name = $item['productName'];

            if (!array_key_exists($name, $resolved)) {
                $product = $this->productRepository->findByName($name);

                if (null === $product) {
                    $product = Product::create($name);
                    $this->productRepository->save($product);
                }

                $resolved[$name] = $product;
            }

            $result[] = PurchaseItem::create(
                $resolved[$name]->id(),
                $item['quantity'],
                Money::fromDecimalString($item['unitPrice']),
                isset($item['lineTotal']) ? Money::fromDecimalString($item['lineTotal']) : null,
            );
        }

        return $result;
    }
}
