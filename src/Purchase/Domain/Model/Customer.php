<?php

declare(strict_types=1);

namespace App\Purchase\Domain\Model;

use App\Purchase\Domain\ValueObject\CustomerId;
use App\Purchase\Domain\ValueObject\Email;

final class Customer
{
    private string $name;

    private function __construct(
        private readonly CustomerId $id,
        string $name,
        private readonly Email $email,
        private readonly ?string $document,
        private readonly \DateTimeImmutable $createdAt,
    ) {
        $this->name = $name;
    }

    public static function create(string $name, Email $email, ?string $document): self
    {
        return new self(CustomerId::generate(), $name, $email, $document, new \DateTimeImmutable());
    }

    public function id(): CustomerId
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function email(): Email
    {
        return $this->email;
    }

    public function document(): ?string
    {
        return $this->document;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function rename(string $name): void
    {
        $this->name = $name;
    }
}
