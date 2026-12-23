<?php

declare(strict_types=1);

namespace App\Tests\Purchase\Unit;

use App\Purchase\Infrastructure\Ecommerce\WooCommerce\WooCommerceOrderTranslator;
use PHPUnit\Framework\TestCase;

final class WooCommerceOrderTranslatorTest extends TestCase
{
    public function testGrossComesFromLineSubtotalNotFromDiscountedPrice(): void
    {
        $command = (new WooCommerceOrderTranslator())->translate($this->fixture());

        self::assertSame(
            [
                ['productName' => 'Caneta', 'quantity' => 2, 'unitPrice' => '25.00', 'lineTotal' => '50.00'],
                ['productName' => 'Caderno', 'quantity' => 1, 'unitPrice' => '40.00', 'lineTotal' => '40.00'],
            ],
            $command->items,
        );
        self::assertSame('9.00', $command->discountAmount);
    }

    public function testSubtotalNotDivisibleByQuantityKeepsEveryCent(): void
    {
        $order = $this->fixture();
        $order['line_items'] = [[
            'id' => 13,
            'name' => 'Agenda',
            'quantity' => 3,
            'subtotal' => '100.00',
            'total' => '90.00',
            'price' => 30,
        ]];

        $command = (new WooCommerceOrderTranslator())->translate($order);

        self::assertSame(
            [['productName' => 'Agenda', 'quantity' => 3, 'unitPrice' => '33.33', 'lineTotal' => '100.00']],
            $command->items,
        );
    }

    public function testRoundedUnitPriceRoundsHalfUp(): void
    {
        $order = $this->fixture();
        $order['line_items'] = [['id' => 14, 'name' => 'Estojo', 'quantity' => 3, 'subtotal' => '200.00', 'total' => '200.00', 'price' => 66.666667]];

        $command = (new WooCommerceOrderTranslator())->translate($order);

        self::assertSame('66.67', $command->items[0]['unitPrice']);
        self::assertSame('200.00', $command->items[0]['lineTotal'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(): array
    {
        /** @var array<string, mixed> $order */
        $order = json_decode((string) file_get_contents(__DIR__.'/../../fixtures/woocommerce_order.json'), true, flags: JSON_THROW_ON_ERROR);

        return $order;
    }
}
