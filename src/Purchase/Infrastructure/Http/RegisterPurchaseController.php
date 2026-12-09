<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Http;

use App\Purchase\Application\Command\RegisterPurchaseCommand;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/purchases', name: 'register_purchase', methods: ['POST'])]
final class RegisterPurchaseController
{
    private const UUID_V4_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';
    private const DECIMAL_PATTERN = '/^\d+(\.\d{1,2})?$/';

    public function __construct(
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);

        if (!is_array($payload)) {
            return $this->unprocessable(['body' => 'Payload must be a JSON object.']);
        }

        $errors = $this->validate($payload);

        if ([] !== $errors) {
            return $this->unprocessable($errors);
        }

        /** @var array{
         *     referenceCode: string,
         *     customerId: string,
         *     purchasedAt: string,
         *     discountAmount: string,
         *     notes?: string|null,
         *     items: list<array{productId: string, quantity: int, unitPrice: string}>
         * } $payload
         */
        $command = new RegisterPurchaseCommand(
            referenceCode: $payload['referenceCode'],
            customerId: $payload['customerId'],
            purchasedAt: new \DateTimeImmutable($payload['purchasedAt']),
            discountAmount: $payload['discountAmount'],
            notes: $payload['notes'] ?? null,
            items: $payload['items'],
        );

        $this->commandBus->dispatch($command);

        return new JsonResponse(null, Response::HTTP_CREATED, [
            'Location' => '/purchases/'.rawurlencode($payload['referenceCode']),
        ]);
    }

    /**
     * @param array<mixed, mixed> $payload
     *
     * @return array<string, string>
     */
    private function validate(array $payload): array
    {
        $errors = [];

        if (!isset($payload['referenceCode']) || !is_string($payload['referenceCode']) || '' === trim($payload['referenceCode']) || strlen($payload['referenceCode']) > 100 || trim($payload['referenceCode']) !== $payload['referenceCode']) {
            $errors['referenceCode'] = 'Must be a non-empty string (max 100 chars) with no surrounding whitespace.';
        }

        if (!isset($payload['customerId']) || !is_string($payload['customerId']) || 1 !== preg_match(self::UUID_V4_PATTERN, $payload['customerId'])) {
            $errors['customerId'] = 'Must be a valid UUID v4.';
        }

        if (!isset($payload['purchasedAt']) || !is_string($payload['purchasedAt'])) {
            $errors['purchasedAt'] = 'Must be a datetime string.';
        } else {
            try {
                new \DateTimeImmutable($payload['purchasedAt']);
            } catch (\Exception) {
                $errors['purchasedAt'] = 'Must be a valid datetime.';
            }
        }

        if (!isset($payload['discountAmount']) || !is_string($payload['discountAmount']) || 1 !== preg_match(self::DECIMAL_PATTERN, $payload['discountAmount'])) {
            $errors['discountAmount'] = 'Must be a non-negative decimal with up to 2 decimal places.';
        }

        if (array_key_exists('notes', $payload) && null !== $payload['notes'] && !is_string($payload['notes'])) {
            $errors['notes'] = 'Must be a string or null.';
        }

        if (!isset($payload['items']) || !is_array($payload['items']) || 0 === count($payload['items'])) {
            $errors['items'] = 'Must be a non-empty array.';
        } else {
            foreach ($payload['items'] as $index => $item) {
                if (!is_array($item)) {
                    $errors["items[$index]"] = 'Must be an object.';
                    continue;
                }

                if (!isset($item['productId']) || !is_string($item['productId']) || 1 !== preg_match(self::UUID_V4_PATTERN, $item['productId'])) {
                    $errors["items[$index].productId"] = 'Must be a valid UUID v4.';
                }

                if (!isset($item['quantity']) || !is_int($item['quantity']) || $item['quantity'] <= 0) {
                    $errors["items[$index].quantity"] = 'Must be an integer greater than 0.';
                }

                if (!isset($item['unitPrice']) || !is_string($item['unitPrice']) || 1 !== preg_match(self::DECIMAL_PATTERN, $item['unitPrice'])) {
                    $errors["items[$index].unitPrice"] = 'Must be a non-negative decimal with up to 2 decimal places.';
                }
            }
        }

        return $errors;
    }

    /**
     * @param array<string, string> $errors
     */
    private function unprocessable(array $errors): JsonResponse
    {
        return new JsonResponse([
            'error' => 'invalid_payload',
            'message' => 'The request payload is invalid.',
            'details' => $errors,
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
