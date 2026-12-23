<?php

declare(strict_types=1);

namespace App\Tests\Purchase\Integration;

use App\Purchase\Domain\Exception\PurchaseAlreadyRegistered;
use App\Purchase\Domain\Model\Customer;
use App\Purchase\Domain\Model\Product;
use App\Purchase\Domain\Model\Purchase;
use App\Purchase\Domain\Model\PurchaseItem;
use App\Purchase\Domain\ValueObject\CustomerId;
use App\Purchase\Domain\ValueObject\Email;
use App\Purchase\Domain\ValueObject\Money;
use App\Purchase\Domain\ValueObject\ProductId;
use App\Purchase\Domain\ValueObject\PurchaseId;
use App\Purchase\Domain\ValueObject\ReferenceCode;
use App\Purchase\Infrastructure\Persistence\Doctrine\ConcurrentEntityCreation;
use App\Purchase\Infrastructure\Persistence\Doctrine\DoctrinePurchaseRepository;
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

    public function testSaveAndFindByReferenceCodeRoundTrip(): void
    {
        $connection = $this->entityManager->getConnection();
        $suffix = bin2hex(random_bytes(4));

        $customerId = CustomerId::generate();
        $productId = ProductId::generate();

        $connection->executeStatement(
            'INSERT INTO customers (id, name, email, document, created_at) VALUES (?, ?, ?, ?, now())',
            [$customerId->toString(), 'IT '.$suffix, 'it-'.$suffix.'@example.com', str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT)],
        );
        $connection->executeStatement(
            'INSERT INTO products (id, name, created_at) VALUES (?, ?, now())',
            [$productId->toString(), 'Product IT '.$suffix],
        );

        $referenceCode = ReferenceCode::fromString('IT-RT-'.$suffix);

        $purchase = Purchase::register(
            PurchaseId::generate(),
            $referenceCode,
            $customerId,
            new \DateTimeImmutable('2026-12-09 10:00:00'),
            [PurchaseItem::create($productId, 2, Money::fromCents(1000))],
            Money::fromCents(250),
        );

        $this->repository->save($purchase);

        $found = $this->repository->findByReferenceCode($referenceCode);

        self::assertNotNull($found);
        self::assertSame($referenceCode->toString(), $found->referenceCode()->toString());
        self::assertSame('17.50', $found->netAmount()->toDecimalString());
    }

    public function testStoredLineTotalIsReadBackInsteadOfRecalculated(): void
    {
        $connection = $this->entityManager->getConnection();
        $suffix = bin2hex(random_bytes(4));

        $customerId = CustomerId::generate();
        $productId = ProductId::generate();

        $connection->executeStatement(
            'INSERT INTO customers (id, name, email, document, created_at) VALUES (?, ?, ?, ?, now())',
            [$customerId->toString(), 'LT '.$suffix, 'lt-'.$suffix.'@example.com', null],
        );
        $connection->executeStatement(
            'INSERT INTO products (id, name, created_at) VALUES (?, ?, now())',
            [$productId->toString(), 'Product LT '.$suffix],
        );

        $referenceCode = ReferenceCode::fromString('IT-LT-'.$suffix);

        $this->repository->save(Purchase::register(
            PurchaseId::generate(),
            $referenceCode,
            $customerId,
            new \DateTimeImmutable('2026-12-09 10:00:00'),
            [PurchaseItem::create($productId, 3, Money::fromCents(3333), Money::fromCents(10000))],
            Money::zero(),
        ));

        $this->entityManager->clear();

        $found = $this->repository->findByReferenceCode($referenceCode);

        self::assertNotNull($found);
        self::assertSame('33.33', $found->items()[0]->unitPrice()->toDecimalString());
        self::assertSame('100.00', $found->items()[0]->lineTotal()->toDecimalString());
        self::assertSame('100.00', $found->grossAmount()->toDecimalString());
        self::assertSame('100.00', $connection->fetchOne(
            'SELECT gross_amount FROM purchases WHERE reference_code = ?',
            [$referenceCode->toString()],
        ));
        self::assertSame('100.00', $connection->fetchOne(
            'SELECT line_total FROM purchase_items WHERE purchase_id = ?',
            [$found->id()->toString()],
        ));
    }

    public function testDuplicateReferenceCodeThrowsPurchaseAlreadyRegistered(): void
    {
        $connection = $this->entityManager->getConnection();
        $suffix = bin2hex(random_bytes(4));

        $customerId = CustomerId::generate();
        $productId = ProductId::generate();

        $connection->executeStatement(
            'INSERT INTO customers (id, name, email, document, created_at) VALUES (?, ?, ?, ?, now())',
            [$customerId->toString(), 'Dup '.$suffix, 'dup-'.$suffix.'@example.com', str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT)],
        );
        $connection->executeStatement(
            'INSERT INTO products (id, name, created_at) VALUES (?, ?, now())',
            [$productId->toString(), 'Product Dup '.$suffix],
        );

        $referenceCode = ReferenceCode::fromString('IT-DUP-'.$suffix);

        $this->repository->save(Purchase::register(
            PurchaseId::generate(),
            $referenceCode,
            $customerId,
            new \DateTimeImmutable('2026-12-09 10:00:00'),
            [PurchaseItem::create($productId, 1, Money::fromCents(1000))],
            Money::zero(),
        ));

        $duplicate = Purchase::register(
            PurchaseId::generate(),
            $referenceCode,
            $customerId,
            new \DateTimeImmutable('2026-12-09 11:00:00'),
            [PurchaseItem::create($productId, 1, Money::fromCents(1000))],
            Money::zero(),
        );

        $exception = null;

        try {
            $this->repository->save($duplicate);
        } catch (\Throwable $thrown) {
            $exception = $thrown;
        }

        self::assertInstanceOf(PurchaseAlreadyRegistered::class, $exception);
    }

    public function testProductNameConflictIsConcurrentCreationNotDuplicatePurchase(): void
    {
        $connection = $this->entityManager->getConnection();
        $suffix = bin2hex(random_bytes(4));
        $name = 'Product Race '.$suffix;

        $customer = Customer::create('Race '.$suffix, Email::fromString('race-'.$suffix.'@example.com'), null);
        $this->entityManager->persist($customer);

        $connection->executeStatement(
            'INSERT INTO products (id, name, created_at) VALUES (?, ?, now())',
            [ProductId::generate()->toString(), $name],
        );
        $product = Product::create($name);
        $this->entityManager->persist($product);

        $exception = $this->saveAndCatch(Purchase::register(
            PurchaseId::generate(),
            ReferenceCode::fromString('IT-RACE-'.$suffix),
            $customer->id(),
            new \DateTimeImmutable('2026-12-09 10:00:00'),
            [PurchaseItem::create($product->id(), 1, Money::fromCents(1000))],
            Money::zero(),
        ));

        self::assertInstanceOf(ConcurrentEntityCreation::class, $exception);
        self::assertSame('uq_products_name', $exception->constraint);
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM purchases WHERE reference_code = ?', ['IT-RACE-'.$suffix]));
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM customers WHERE email = ?', ['race-'.$suffix.'@example.com']));
    }

    public function testCustomerEmailConflictIsConcurrentCreation(): void
    {
        $connection = $this->entityManager->getConnection();
        $suffix = bin2hex(random_bytes(4));
        $email = 'race-email-'.$suffix.'@example.com';
        $productId = ProductId::generate();

        $connection->executeStatement(
            'INSERT INTO products (id, name, created_at) VALUES (?, ?, now())',
            [$productId->toString(), 'Product Email '.$suffix],
        );
        $connection->executeStatement(
            'INSERT INTO customers (id, name, email, document, created_at) VALUES (?, ?, ?, NULL, now())',
            [CustomerId::generate()->toString(), 'Winner', $email],
        );
        $customer = Customer::create('Loser', Email::fromString($email), null);
        $this->entityManager->persist($customer);

        $exception = $this->saveAndCatch(Purchase::register(
            PurchaseId::generate(),
            ReferenceCode::fromString('IT-RACE-EMAIL-'.$suffix),
            $customer->id(),
            new \DateTimeImmutable('2026-12-09 10:00:00'),
            [PurchaseItem::create($productId, 1, Money::fromCents(1000))],
            Money::zero(),
        ));

        self::assertInstanceOf(ConcurrentEntityCreation::class, $exception);
        self::assertSame('uq_customers_email', $exception->constraint);
    }

    private function saveAndCatch(Purchase $purchase): ?\Throwable
    {
        try {
            $this->repository->save($purchase);
        } catch (\Throwable $thrown) {
            return $thrown;
        }

        return null;
    }
}
