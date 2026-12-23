<?php

declare(strict_types=1);

namespace App\Tests\Purchase\Integration;

use App\Purchase\Application\Command\RegisterPurchaseCommand;
use App\Purchase\Application\Command\RegisterPurchaseHandler;
use App\Purchase\Domain\Model\Product;
use App\Purchase\Domain\Repository\ProductRepository;
use App\Purchase\Domain\ValueObject\Email;
use App\Purchase\Domain\ValueObject\ProductId;
use App\Purchase\Infrastructure\Messenger\RetryingRegisterPurchaseHandler;
use App\Purchase\Infrastructure\Persistence\Doctrine\ConcurrentEntityCreation;
use App\Purchase\Infrastructure\Persistence\Doctrine\DoctrineCustomerRepository;
use App\Purchase\Infrastructure\Persistence\Doctrine\DoctrineProductRepository;
use App\Purchase\Infrastructure\Persistence\Doctrine\DoctrinePurchaseRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Simulates the race: another request created the product between our
 * SELECT and our flush. The stale repository returns null for the first
 * $staleReads lookups even though the row already exists.
 */
final class RetryingRegisterPurchaseHandlerTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private ManagerRegistry $registry;
    private Connection $connection;
    private string $suffix;
    private string $productName;

    protected function setUp(): void
    {
        self::bootKernel();

        $this->entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $this->registry = static::getContainer()->get('doctrine');
        $this->connection = $this->entityManager->getConnection();
        $this->suffix = bin2hex(random_bytes(4));
        $this->productName = 'Retry Product '.$this->suffix;

        $this->connection->executeStatement(
            'INSERT INTO products (id, name, created_at) VALUES (?, ?, now())',
            [ProductId::generate()->toString(), $this->productName],
        );
    }

    public function testRetriesWithFreshOpenEntityManagerAndSucceeds(): void
    {
        $products = new StaleProductRepository(new DoctrineProductRepository($this->entityManager), $this->entityManager, staleReads: 1);

        $result = $this->handler($products)($this->command());

        self::assertTrue($result->created);
        self::assertCount(2, $products->attempts);

        [$first, $second] = $products->attempts;
        self::assertTrue($second['open'], 'second attempt must run on an open EntityManager');
        self::assertNotSame($first['unitOfWork'], $second['unitOfWork'], 'second attempt must run on a new EntityManager');

        self::assertSame(1, $this->countRows('SELECT COUNT(*) FROM products WHERE name = ?', $this->productName));
        self::assertSame(1, $this->countRows('SELECT COUNT(*) FROM customers WHERE email = ?', $this->email()));
        self::assertSame(1, $this->countRows('SELECT COUNT(*) FROM purchases WHERE reference_code = ?', $this->reference()));
    }

    public function testGivesUpAfterThreeAttemptsAndPersistsNothing(): void
    {
        $products = new StaleProductRepository(new DoctrineProductRepository($this->entityManager), $this->entityManager, staleReads: \PHP_INT_MAX);

        $exception = null;
        try {
            $this->handler($products)($this->command());
        } catch (\Throwable $thrown) {
            $exception = $thrown;
        }

        self::assertInstanceOf(ConcurrentEntityCreation::class, $exception);
        self::assertSame('uq_products_name', $exception->constraint);
        self::assertCount(3, $products->attempts);

        self::assertSame(1, $this->countRows('SELECT COUNT(*) FROM products WHERE name = ?', $this->productName));
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM customers WHERE email = ?', $this->email()));
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM purchases WHERE reference_code = ?', $this->reference()));
        self::assertSame(0, $this->countRows(
            'SELECT COUNT(*) FROM purchase_items i JOIN products p ON p.id = i.product_id WHERE p.name = ?',
            $this->productName,
        ));
    }

    private function handler(ProductRepository $products): RetryingRegisterPurchaseHandler
    {
        return new RetryingRegisterPurchaseHandler(
            new RegisterPurchaseHandler(
                new DoctrinePurchaseRepository($this->entityManager),
                new DoctrineCustomerRepository($this->entityManager),
                $products,
            ),
            $this->registry,
        );
    }

    private function command(): RegisterPurchaseCommand
    {
        return new RegisterPurchaseCommand(
            referenceCode: $this->reference(),
            purchasedAt: new \DateTimeImmutable('2026-12-09 10:00:00'),
            discountAmount: '0.00',
            notes: null,
            customerName: 'Retry '.$this->suffix,
            customerEmail: Email::fromString($this->email()),
            customerDocument: null,
            items: [['productName' => $this->productName, 'quantity' => 1, 'unitPrice' => '10.00']],
        );
    }

    private function reference(): string
    {
        return 'IT-RETRY-'.$this->suffix;
    }

    private function email(): string
    {
        return 'retry-'.$this->suffix.'@example.com';
    }

    private function countRows(string $sql, string $param): int
    {
        return (int) $this->connection->fetchOne($sql, [$param]);
    }
}

final class StaleProductRepository implements ProductRepository
{
    /** @var list<array{open: bool, unitOfWork: int}> */
    public array $attempts = [];

    public function __construct(
        private readonly ProductRepository $inner,
        private readonly EntityManagerInterface $entityManager,
        private int $staleReads,
    ) {
    }

    public function findByName(string $name): ?Product
    {
        $this->attempts[] = [
            'open' => $this->entityManager->isOpen(),
            'unitOfWork' => spl_object_id($this->entityManager->getUnitOfWork()),
        ];

        if ($this->staleReads > 0) {
            --$this->staleReads;

            return null;
        }

        return $this->inner->findByName($name);
    }

    public function save(Product $product): void
    {
        $this->inner->save($product);
    }
}
