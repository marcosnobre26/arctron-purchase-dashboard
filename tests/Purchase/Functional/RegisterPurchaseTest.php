<?php

declare(strict_types=1);

namespace App\Tests\Purchase\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RegisterPurchaseTest extends WebTestCase
{
    public function testRegisterPurchaseCreatesCustomerAndProducts(): void
    {
        $client = static::createClient();
        $connection = $this->connection();
        $suffix = bin2hex(random_bytes(4));
        $email = 'new-'.$suffix.'@example.com';

        $payload = [
            'referenceCode' => 'REF-NEW-'.$suffix,
            'purchasedAt' => '2026-12-09T10:00:00+00:00',
            'amount' => '25.00',
            'discountAmount' => '2.50',
            'notes' => 'functional test',
            'customer' => ['name' => 'New Customer', 'email' => $email, 'document' => $this->document()],
            'items' => [
                ['productName' => 'Product A '.$suffix, 'quantity' => 2, 'unitPrice' => '10.00'],
                ['productName' => 'Product B '.$suffix, 'quantity' => 1, 'unitPrice' => '5.00'],
            ],
        ];

        $client->jsonRequest('POST', '/purchases', $payload);
        $this->assertResponseStatusCodeSame(201);

        $body = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('REF-NEW-'.$suffix, $body['referenceCode']);
        $this->assertSame('25.00', $body['grossAmount']);
        $this->assertSame('2.50', $body['discountAmount']);
        $this->assertSame('22.50', $body['netAmount']);

        $this->assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM customers WHERE email = ?', [$email]));
        $this->assertSame(2, (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM products WHERE name IN (?, ?)',
            ['Product A '.$suffix, 'Product B '.$suffix],
        ));
    }

    public function testExistingCustomerAndProductAreReused(): void
    {
        $client = static::createClient();
        $connection = $this->connection();
        $suffix = bin2hex(random_bytes(4));
        $email = 'reuse-'.$suffix.'@example.com';
        $document = $this->document();

        $base = [
            'purchasedAt' => '2026-12-09T10:00:00+00:00',
            'amount' => '20.00',
            'discountAmount' => '0.00',
            'items' => [['productName' => 'Product R '.$suffix, 'quantity' => 2, 'unitPrice' => '10.00']],
        ];

        $first = $base + [
            'referenceCode' => 'REF-REUSE-1-'.$suffix,
            'customer' => ['name' => 'Original Name', 'email' => $email, 'document' => $document],
        ];
        $client->jsonRequest('POST', '/purchases', $first);
        $this->assertResponseStatusCodeSame(201);

        $second = $base + [
            'referenceCode' => 'REF-REUSE-2-'.$suffix,
            'customer' => ['name' => 'Updated Name', 'email' => $email, 'document' => $document],
        ];
        $client->jsonRequest('POST', '/purchases', $second);
        $this->assertResponseStatusCodeSame(201);

        $this->assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM customers WHERE email = ?', [$email]));
        $this->assertSame('Updated Name', $connection->fetchOne('SELECT name FROM customers WHERE email = ?', [$email]));
        $this->assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM products WHERE name = ?', ['Product R '.$suffix]));
    }

    public function testResendSameReferenceReturns200AndKeepsOnePurchase(): void
    {
        $client = static::createClient();
        $connection = $this->connection();
        $suffix = bin2hex(random_bytes(4));

        $payload = [
            'referenceCode' => 'REF-IDEM-'.$suffix,
            'purchasedAt' => '2026-12-09T10:00:00+00:00',
            'amount' => '20.00',
            'discountAmount' => '0.00',
            'customer' => ['name' => 'Idem', 'email' => 'idem-'.$suffix.'@example.com', 'document' => $this->document()],
            'items' => [['productName' => 'Product I '.$suffix, 'quantity' => 2, 'unitPrice' => '10.00']],
        ];

        $client->jsonRequest('POST', '/purchases', $payload);
        $this->assertResponseStatusCodeSame(201);

        $client->jsonRequest('POST', '/purchases', $payload);
        $this->assertResponseStatusCodeSame(200);

        $body = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('REF-IDEM-'.$suffix, $body['referenceCode']);

        $this->assertSame(1, (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM purchases WHERE reference_code = ?',
            ['REF-IDEM-'.$suffix],
        ));
    }

    public function testAmountMismatchReturns422(): void
    {
        $client = static::createClient();
        $suffix = bin2hex(random_bytes(4));

        $payload = [
            'referenceCode' => 'REF-AMOUNT-'.$suffix,
            'purchasedAt' => '2026-12-09T10:00:00+00:00',
            'amount' => '999.99',
            'discountAmount' => '0.00',
            'customer' => ['name' => 'Amount', 'email' => 'amount-'.$suffix.'@example.com', 'document' => $this->document()],
            'items' => [['productName' => 'Product M '.$suffix, 'quantity' => 2, 'unitPrice' => '10.00']],
        ];

        $client->jsonRequest('POST', '/purchases', $payload);
        $this->assertResponseStatusCodeSame(422);

        $body = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('amount_mismatch', $body['error']);
        $this->assertSame('999.99', $body['details']['declared']);
        $this->assertSame('20.00', $body['details']['calculated']);
    }

    public function testInvalidPayloadReturns422(): void
    {
        $client = static::createClient();
        $suffix = bin2hex(random_bytes(4));

        $base = [
            'referenceCode' => 'REF-INVALID-'.$suffix,
            'purchasedAt' => '2026-12-09T10:00:00+00:00',
            'amount' => '20.00',
            'discountAmount' => '0.00',
            'customer' => ['name' => 'Invalid', 'email' => 'invalid-'.$suffix.'@example.com', 'document' => $this->document()],
            'items' => [['productName' => 'Product '.$suffix, 'quantity' => 2, 'unitPrice' => '10.00']],
        ];

        $zeroQuantity = $base;
        $zeroQuantity['items'][0]['quantity'] = 0;
        $client->jsonRequest('POST', '/purchases', $zeroQuantity);
        $this->assertResponseStatusCodeSame(422);

        $emptyItems = $base;
        $emptyItems['items'] = [];
        $client->jsonRequest('POST', '/purchases', $emptyItems);
        $this->assertResponseStatusCodeSame(422);

        $badEmail = $base;
        $badEmail['customer']['email'] = 'not-an-email';
        $client->jsonRequest('POST', '/purchases', $badEmail);
        $this->assertResponseStatusCodeSame(422);
    }

    private function connection(): Connection
    {
        /** @var Connection $connection */
        $connection = static::getContainer()->get('doctrine.orm.entity_manager')->getConnection();

        return $connection;
    }

    private function document(): string
    {
        return str_pad((string) random_int(1, 99999999999), 11, '0', STR_PAD_LEFT);
    }
}
