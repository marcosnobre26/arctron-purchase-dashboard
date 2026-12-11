<?php

declare(strict_types=1);

namespace App\Purchase\Domain\Model;

use App\Purchase\Domain\ValueObject\ProductId;

final readonly class Product
{
    private function __construct(
        private ProductId $id,
        private string $name,
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public static function create(string $name): self
    {
        return new self(ProductId::generate(), $name, new \DateTimeImmutable());
    }

    public function id(): ProductId
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
