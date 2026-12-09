<?php

declare(strict_types=1);

namespace App\Tests\Purchase\Unit;

use App\Purchase\Domain\Exception\InvalidCpf;
use App\Purchase\Domain\ValueObject\Cpf;
use PHPUnit\Framework\TestCase;

final class CpfTest extends TestCase
{
    public function testAcceptsValidCpf(): void
    {
        $cpf = Cpf::fromString('111.444.777-35');

        $this->assertSame('11144477735', $cpf->toString());
    }

    public function testAcceptsPlainDigitsCpf(): void
    {
        $cpf = Cpf::fromString('52998224725');

        $this->assertSame('52998224725', $cpf->toString());
    }

    public function testRejectsWrongCheckDigit(): void
    {
        $this->expectException(InvalidCpf::class);

        Cpf::fromString('111.444.777-34');
    }

    public function testRejectsElevenRepeatedDigits(): void
    {
        $this->expectException(InvalidCpf::class);

        Cpf::fromString('11111111111');
    }

    public function testMasked(): void
    {
        $this->assertSame('***.444.777-**', Cpf::fromString('111.444.777-35')->masked());
    }
}
