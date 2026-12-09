<?php

namespace App\Tests\Purchase\Functional;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class KernelTest extends KernelTestCase
{
    public function testKernelBootsWithDoctrineConfigured(): void
    {
        self::bootKernel();

        $container = static::getContainer();

        $this->assertTrue($container->has('doctrine'));
        $this->assertTrue($container->has('doctrine.orm.entity_manager'));
    }
}
