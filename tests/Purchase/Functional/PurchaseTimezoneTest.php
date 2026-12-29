<?php

declare(strict_types=1);

namespace App\Tests\Purchase\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PurchaseTimezoneTest extends WebTestCase
{
    public function testExplicitOffsetIsPreservedWhenSaving(): void
    {
        $client = $this->clientWith(['REF-TZ-1' => '2026-12-28T22:00:00-03:00']);

        $listed = $this->get($client, '/purchases')['items'][0]['purchasedAt'];

        $this->assertEquals(new \DateTimeImmutable('2026-12-29T01:00:00Z'), new \DateTimeImmutable($listed));
    }

    public function testDayFilterFollowsTheStoreTimezone(): void
    {
        $client = $this->clientWith([
            'REF-TZ-PREVIOUS-NIGHT' => '2026-12-28T00:30:00Z',
            'REF-TZ-NIGHT' => '2026-12-29T01:00:00Z',
        ]);

        $this->assertSame(['REF-TZ-NIGHT'], $this->codes($client, '2026-12-28', '2026-12-28'));
        $this->assertSame([], $this->codes($client, '2026-12-29', '2026-12-29'));
        $this->assertSame(1, $this->get($client, '/purchases/metrics?from=2026-12-28&to=2026-12-28')['purchasesCount']);
    }

    public function testFilterRespectsExplicitOffset(): void
    {
        $client = $this->clientWith(['REF-TZ-1' => '2026-12-29T01:00:00Z']);

        $this->assertSame(['REF-TZ-1'], $this->codes($client, '2026-12-28T21:00:00-03:00', '2026-12-28T23:00:00-03:00'));
        $this->assertSame([], $this->codes($client, '2026-12-28T21:00:00Z', '2026-12-28T23:00:00Z'));
    }

    /**
     * @param array<string, string> $purchases reference code => purchase date
     */
    private function clientWith(array $purchases): KernelBrowser
    {
        $client = static::createClient();
        $connection = static::getContainer()->get(Connection::class);
        $connection->executeStatement('TRUNCATE purchase_items, purchases, products, customers CASCADE');

        foreach ($purchases as $referenceCode => $purchasedAt) {
            $client->jsonRequest('POST', '/purchases', [
                'referenceCode' => $referenceCode,
                'purchasedAt' => $purchasedAt,
                'amount' => '10.00',
                'discountAmount' => '0.00',
                'customer' => ['name' => 'Ana', 'email' => 'ana@example.com', 'document' => '11111111111'],
                'items' => [['productName' => 'Caneta', 'quantity' => 1, 'unitPrice' => '10.00']],
            ]);
            $this->assertResponseStatusCodeSame(201);
        }

        return $client;
    }

    /**
     * @return list<string>
     */
    private function codes(KernelBrowser $client, string $from, string $to): array
    {
        $payload = $this->get($client, '/purchases?'.http_build_query(['from' => $from, 'to' => $to]));

        return array_column($payload['items'], 'referenceCode');
    }

    /**
     * @return array<string, mixed>
     */
    private function get(KernelBrowser $client, string $uri): array
    {
        $client->request('GET', $uri);
        $this->assertResponseIsSuccessful();

        return json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
