<?php

declare(strict_types=1);

namespace App\Tests\Purchase\Functional;

use App\Purchase\Domain\ValueObject\CustomerId;
use App\Purchase\Domain\ValueObject\ProductId;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RegisterPurchaseTest extends WebTestCase
{
    public function testRegisterPurchaseIsIdempotentAndValidatesPayload(): void
    {
        $client = static::createClient();
        $container = static::getContainer();

        /** @var Connection $connection */
        $connection = $container->get('doctrine.orm.entity_manager')->getConnection();

        $customerId = CustomerId::generate()->toString();
        $productId = ProductId::generate()->toString();
        $suffix = bin2hex(random_bytes(4));

        $connection->executeStatement(
            'INSERT INTO customers (id, name, email, document, created_at) VALUES (?, ?, ?, ?, now())',
            [
                $customerId,
                'Functional Test',
                'func-'.$suffix.'@example.com',
                str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
            ],
        );

        $connection->executeStatement(
            'INSERT INTO products (id, name, created_at) VALUES (?, ?, now())',
            [$productId, 'Product '.$suffix],
        );

        $referenceCode = 'REF-FUNC-'.$suffix;

        $payload = [
            'referenceCode' => $referenceCode,
            'customerId' => $customerId,
            'purchasedAt' => '2026-12-09T10:00:00+00:00',
            'discountAmount' => '2.50',
            'notes' => 'functional test',
            'items' => [
                ['productId' => $productId, 'quantity' => 2, 'unitPrice' => '10.00'],
                ['productId' => $productId, 'quantity' => 1, 'unitPrice' => '5.00'],
            ],
        ];

        // 1. Valid POST -> 201, and the purchase is persisted with the correct net_amount.
        $client->jsonRequest('POST', '/purchases', $payload);
        $this->assertResponseStatusCodeSame(201);

        $netAmount = $connection->fetchOne(
            'SELECT net_amount FROM purchases WHERE reference_code = ?',
            [$referenceCode],
        );
        $this->assertSame('22.50', $netAmount);

        // 2. Same payload POSTed again -> 409, and still only one purchase.
        $client->jsonRequest('POST', '/purchases', $payload);
        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('{"error":"purchase_already_registered","message":"A purchase with this reference code is already registered."}', $client->getResponse()->getContent());

        $count = (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM purchases WHERE reference_code = ?',
            [$referenceCode],
        );
        $this->assertSame(1, $count);

        // 3. quantity = 0 -> 422, and no purchase is created.
        $invalidQuantity = $payload;
        $invalidQuantity['referenceCode'] = 'REF-FUNC-Q0-'.$suffix;
        $invalidQuantity['items'][0]['quantity'] = 0;

        $client->jsonRequest('POST', '/purchases', $invalidQuantity);
        $this->assertResponseStatusCodeSame(422);

        $count = (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM purchases WHERE reference_code = ?',
            [$invalidQuantity['referenceCode']],
        );
        $this->assertSame(0, $count);

        // 4. empty items -> 422.
        $emptyItems = $payload;
        $emptyItems['referenceCode'] = 'REF-FUNC-EMPTY-'.$suffix;
        $emptyItems['items'] = [];

        $client->jsonRequest('POST', '/purchases', $emptyItems);
        $this->assertResponseStatusCodeSame(422);

        // 5. non-existent customerId -> 422 (FK translated to a domain error), and no purchase.
        $unknownCustomer = $payload;
        $unknownCustomer['referenceCode'] = 'REF-FUNC-NOCUST-'.$suffix;
        $unknownCustomer['customerId'] = CustomerId::generate()->toString();

        $client->jsonRequest('POST', '/purchases', $unknownCustomer);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSame('purchase_references_unknown_entity', json_decode((string) $client->getResponse()->getContent(), true)['error']);

        $count = (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM purchases WHERE reference_code = ?',
            ['REF-FUNC-NOCUST-'.$suffix],
        );
        $this->assertSame(0, $count);

        // 6. non-existent productId -> 422 (FK translated to a domain error), and no purchase.
        $unknownProduct = $payload;
        $unknownProduct['referenceCode'] = 'REF-FUNC-NOPROD-'.$suffix;
        $unknownProduct['items'][0]['productId'] = ProductId::generate()->toString();

        $client->jsonRequest('POST', '/purchases', $unknownProduct);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSame('purchase_references_unknown_entity', json_decode((string) $client->getResponse()->getContent(), true)['error']);

        $count = (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM purchases WHERE reference_code = ?',
            ['REF-FUNC-NOPROD-'.$suffix],
        );
        $this->assertSame(0, $count);
    }
}
