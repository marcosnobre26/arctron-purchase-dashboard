<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Ecommerce\WooCommerce;

use App\Purchase\Application\Command\RegisterPurchaseResult;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/integrations/woocommerce/orders', name: 'woocommerce_orders_webhook', methods: ['POST'])]
final class WooCommerceWebhookController
{
    public function __construct(
        private readonly MessageBusInterface $commandBus,
        private readonly WooCommerceOrderTranslator $translator,
        #[Autowire('%woocommerce.webhook_secret%')]
        private readonly string $webhookSecret,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $signature = $request->headers->get('X-WC-Webhook-Signature');

        if (!is_string($signature) || '' === $signature) {
            return $this->unauthorized('Missing webhook signature.');
        }

        $body = $request->getContent();

        $expected = base64_encode(hash_hmac('sha256', $body, $this->webhookSecret, true));

        if (!hash_equals($expected, $signature)) {
            return $this->unauthorized('Invalid webhook signature.');
        }

        $payload = json_decode($body, true);

        if (!is_array($payload)) {
            return new JsonResponse([
                'error' => 'invalid_payload',
                'message' => 'Payload must be a JSON object.',
            ], Response::HTTP_BAD_REQUEST);
        }

        /** @var array<string, mixed> $payload */
        $command = $this->translator->translate($payload);

        $result = $this->commandBus->dispatch($command)->last(HandledStamp::class)?->getResult();

        if (!$result instanceof RegisterPurchaseResult) {
            throw new \LogicException('Expected a RegisterPurchaseResult from the command bus.');
        }

        return new JsonResponse([
            'referenceCode' => $result->purchase->referenceCode()->toString(),
            'created' => $result->created,
        ], $result->created ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    private function unauthorized(string $message): JsonResponse
    {
        return new JsonResponse([
            'error' => 'invalid_signature',
            'message' => $message,
        ], Response::HTTP_UNAUTHORIZED);
    }
}
