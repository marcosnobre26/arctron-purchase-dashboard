<?php

declare(strict_types=1);

namespace App\Tests\Purchase\Integration;

use App\Purchase\Domain\Model\Purchase;
use App\Purchase\Domain\Model\PurchaseItem;
use App\Purchase\Domain\ValueObject\CustomerId;
use App\Purchase\Domain\ValueObject\Money;
use App\Purchase\Domain\ValueObject\ProductId;
use App\Purchase\Domain\ValueObject\PurchaseId;
use App\Purchase\Domain\ValueObject\ReferenceCode;
use App\Purchase\Infrastructure\Persistence\Doctrine\DoctrinePurchaseRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class PurchaseRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private DoctrinePurchaseRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();

        $this->entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $this->repository = new DoctrinePurchaseRepository($this->entityManager);
    }

    public function testNonExistentCustomerIdLeavesNoPurchase(): void
    {
        $connection = $this->entityManager->getConnection();
        $suffix = bin2hex(random_bytes(4));
        $referenceCode = ReferenceCode::fromString('IT-CUSTOMER-'.$suffix);

        $purchase = Purchase::register(
            PurchaseId::generate(),
            $referenceCode,
            CustomerId::generate(),
            new \DateTimeImmutable('2026-12-09 10:00:00'),
            [PurchaseItem::create(ProductId::generate(), 1, Money::fromCents(1000))],
            Money::zero(),
        );

        try {
            $this->repository->save($purchase);
            self::fail('Expected a foreign key violation because the customer does not exist.');
        } catch (ForeignKeyConstraintViolationException) {
            // Expected: the purchase INSERT broke the fk_purchases_customer constraint.
        }

        $count = (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM purchases WHERE reference_code = ?',
            [$referenceCode->toString()],
        );

        self::assertSame(0, $count, 'A failed purchase INSERT must not leave an orphan purchase.');
    }

    public function testNonExistentProductIdLeavesNoPurchase(): void
    {
        $connection = $this->entityManager->getConnection();
        $suffix = bin2hex(random_bytes(4));

        $customerId = CustomerId::generate();
        $connection->executeStatement(
            'INSERT INTO customers (id, name, email, document, created_at) VALUES (?, ?, ?, ?, now())',
            [
                $customerId->toString(),
                'Integration Test',
                'it-'.$suffix.'@example.com',
                str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
            ],
        );

        $referenceCode = ReferenceCode::fromString('IT-PRODUCT-'.$suffix);

        $purchase = Purchase::register(
            PurchaseId::generate(),
            $referenceCode,
            $customerId,
            new \DateTimeImmutable('2026-12-09 10:00:00'),
            [PurchaseItem::create(ProductId::generate(), 1, Money::fromCents(1000))],
            Money::zero(),
        );

        try {
            $this->repository->save($purchase);
            self::fail('Expected a foreign key violation because the product does not exist.');
        } catch (ForeignKeyConstraintViolationException) {
            // Expected: the items INSERT broke the fk_purchase_items_product constraint.
        }

        $count = (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM purchases WHERE reference_code = ?',
            [$referenceCode->toString()],
        );

        self::assertSame(0, $count, 'A failed items INSERT must not leave an orphan purchase.');
    }
}
