<?php

declare(strict_types=1);

namespace App\Purchase\Domain\Repository;

use App\Purchase\Domain\Model\Purchase;
use App\Purchase\Domain\ValueObject\ReferenceCode;

interface PurchaseRepository
{
    public function save(Purchase $purchase): void;

    public function findByReferenceCode(ReferenceCode $code): ?Purchase;
}
