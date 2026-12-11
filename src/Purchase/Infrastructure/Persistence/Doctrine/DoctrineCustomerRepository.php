<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Persistence\Doctrine;

use App\Purchase\Domain\Model\Customer;
use App\Purchase\Domain\Repository\CustomerRepository;
use App\Purchase\Domain\ValueObject\Email;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineCustomerRepository implements CustomerRepository
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function findByDocument(string $document): ?Customer
    {
        $customer = $this->entityManager
            ->getRepository(Customer::class)
            ->findOneBy(['document' => $document]);

        return $customer instanceof Customer ? $customer : null;
    }

    public function findByEmail(Email $email): ?Customer
    {
        $customer = $this->entityManager
            ->getRepository(Customer::class)
            ->findOneBy(['email' => $email]);

        return $customer instanceof Customer ? $customer : null;
    }

    public function save(Customer $customer): void
    {
        $this->entityManager->persist($customer);
    }
}
