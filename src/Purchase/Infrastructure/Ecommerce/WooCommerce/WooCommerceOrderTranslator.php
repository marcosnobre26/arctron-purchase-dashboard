<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Ecommerce\WooCommerce;

use App\Purchase\Application\Command\RegisterPurchaseCommand;
use App\Purchase\Domain\ValueObject\Email;
use App\Purchase\Domain\ValueObject\Money;

/**
 * Translates a WooCommerce "order.created" webhook payload into a
 * RegisterPurchaseCommand.
 *
 * Two real-world traps are handled here on purpose:
 *  1. WooCommerce's "total" is the LIQUID total (products - discount + shipping
 *     + taxes), and line_items[].price / line_items[].total already have the
 *     coupon applied. Our gross is the product amount BEFORE discounts, so each
 *     line comes from line_items[].subtotal, and discount_total is subtracted
 *     once, by the domain. When the subtotal is not a multiple of the quantity
 *     (3 units for 100.00), the subtotal is kept as the line total and the unit
 *     price is rounded half-up (33.33), so no cent is lost.
 *  2. WooCommerce has no CPF field by default. When the order meta has no CPF,
 *     customerDocument is null and the find-or-create falls back to email.
 *
 * Shipping and taxes are out of scope and deliberately ignored.
 */
final class WooCommerceOrderTranslator
{
    /**
     * Meta keys used by Brazilian WooCommerce plugins to store the CPF.
     */
    private const CPF_META_KEYS = ['_billing_cpf', 'billing_cpf', 'cpf', '_cpf'];

    /**
     * @param array<string, mixed> $order
     */
    public function translate(array $order): RegisterPurchaseCommand
    {
        $billing = $this->asArray($order['billing'] ?? null);

        return new RegisterPurchaseCommand(
            referenceCode: 'WC-'.$this->string($order['id'] ?? null),
            purchasedAt: $this->dateTime($order['date_created_gmt'] ?? null),
            discountAmount: $this->price($order['discount_total'] ?? null),
            notes: $this->nullableString($order['customer_note'] ?? null),
            customerName: trim(
                $this->string($billing['first_name'] ?? null).' '.$this->string($billing['last_name'] ?? null),
            ),
            customerEmail: Email::fromString($this->string($billing['email'] ?? null)),
            customerDocument: $this->extractCpf($order),
            items: $this->extractItems($order['line_items'] ?? null),
        );
    }

    /**
     * @param array<string, mixed> $order
     */
    private function extractCpf(array $order): ?string
    {
        $metaData = $this->asArray($order['meta_data'] ?? null);

        foreach ($metaData as $meta) {
            if (!is_array($meta)) {
                continue;
            }

            $key = $this->string($meta['key'] ?? null);
            $value = $this->string($meta['value'] ?? null);

            if (in_array($key, self::CPF_META_KEYS, true) && '' !== $value) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @return list<array{productName: string, quantity: int, unitPrice: string, lineTotal: string}>
     */
    private function extractItems(mixed $lineItems): array
    {
        if (!is_array($lineItems)) {
            return [];
        }

        $items = [];

        foreach ($lineItems as $line) {
            if (!is_array($line)) {
                continue;
            }

            $name = $this->string($line['name'] ?? null);
            $quantity = $this->int($line['quantity'] ?? null);

            if ('' === $name || $quantity <= 0) {
                continue;
            }

            $subtotal = Money::fromDecimalString($this->price($line['subtotal'] ?? null));
            $unitPrice = Money::fromCents(intdiv(2 * $subtotal->cents() + $quantity, 2 * $quantity));

            $items[] = [
                'productName' => $name,
                'quantity' => $quantity,
                'unitPrice' => $unitPrice->toDecimalString(),
                'lineTotal' => $subtotal->toDecimalString(),
            ];
        }

        return $items;
    }

    /**
     * Normalizes a WooCommerce decimal string to exactly two decimal places
     * (e.g. "25" -> "25.00", "25.5" -> "25.50"), without floating point.
     */
    private function price(mixed $value): string
    {
        $value = $this->string($value);

        if ('' === $value) {
            return '0.00';
        }

        if (!str_contains($value, '.')) {
            return $value.'.00';
        }

        [$integer, $fraction] = explode('.', $value, 2);

        return $integer.'.'.str_pad(substr($fraction, 0, 2), 2, '0');
    }

    private function dateTime(mixed $value): \DateTimeImmutable
    {
        $value = $this->string($value);

        if ('' === $value) {
            return new \DateTimeImmutable();
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return new \DateTimeImmutable();
        }
    }

    private function nullableString(mixed $value): ?string
    {
        $value = $this->string($value);

        return '' === $value ? null : $value;
    }

    /**
     * @return array<mixed>
     */
    private function asArray(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    private function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function int(mixed $value): int
    {
        return is_scalar($value) && is_numeric($value) ? (int) $value : 0;
    }
}
