<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Persistence\Doctrine;

use App\Purchase\Domain\Model\Product;
use App\Purchase\Domain\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineProductRepository implements ProductRepository
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function findByName(string $name): ?Product
    {
        $product = $this->entityManager
            ->getRepository(Product::class)
            ->findOneBy(['name' => $name]);

        return $product instanceof Product ? $product : null;
    }

    public function save(Product $product): void
    {
        $this->entityManager->persist($product);
    }
}
