<?php

declare(strict_types=1);

namespace App\Purchase\Domain\Repository;

use App\Purchase\Domain\Model\Customer;
use App\Purchase\Domain\ValueObject\Email;

interface CustomerRepository
{
    public function findByDocument(string $document): ?Customer;

    public function findByEmail(Email $email): ?Customer;

    public function save(Customer $customer): void;
}
