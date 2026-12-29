<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Http;

use App\Purchase\Application\Command\RegisterPurchaseCommand;
use App\Purchase\Application\Command\RegisterPurchaseResult;
use App\Purchase\Domain\Model\Purchase;
use App\Purchase\Domain\ValueObject\Email;
use App\Purchase\Domain\ValueObject\Money;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/purchases', name: 'register_purchase', methods: ['POST'])]
final class RegisterPurchaseController
{
    private const DECIMAL_PATTERN = '/^\d+(\.\d{1,2})?$/';
    private const EMAIL_PATTERN = '/^[^\s@]+@[^\s@]+\.[^\s@]+$/';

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
         *     purchasedAt: string,
         *     amount: string,
         *     discountAmount: string,
         *     notes?: string|null,
         *     customer: array{name: string, email: string, document: string},
         *     items: list<array{productName: string, quantity: int, unitPrice: string}>
         * } $payload
         */
        $declared = Money::fromDecimalString($payload['amount']);
        $calculated = Money::zero();

        foreach ($payload['items'] as $item) {
            $calculated = $calculated->plus(
                Money::fromDecimalString($item['unitPrice'])->multipliedBy($item['quantity']),
            );
        }

        if (!$declared->equals($calculated)) {
            return new JsonResponse([
                'error' => 'amount_mismatch',
                'message' => 'The declared amount does not match the sum of the item line totals.',
                'details' => [
                    'declared' => $declared->toDecimalString(),
                    'calculated' => $calculated->toDecimalString(),
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $command = new RegisterPurchaseCommand(
            referenceCode: $payload['referenceCode'],
            purchasedAt: new \DateTimeImmutable($payload['purchasedAt'], StoreTimezone::get()),
            discountAmount: $payload['discountAmount'],
            notes: $payload['notes'] ?? null,
            customerName: $payload['customer']['name'],
            customerEmail: Email::fromString($payload['customer']['email']),
            customerDocument: $payload['customer']['document'],
            items: $payload['items'],
        );

        $result = $this->commandBus->dispatch($command)->last(HandledStamp::class)?->getResult();

        if (!$result instanceof RegisterPurchaseResult) {
            throw new \LogicException('Expected a RegisterPurchaseResult from the command bus.');
        }

        $status = $result->created ? Response::HTTP_CREATED : Response::HTTP_OK;

        return new JsonResponse(
            $this->serializePurchase($result->purchase),
            $status,
            $result->created ? ['Location' => '/purchases/'.rawurlencode($result->purchase->referenceCode()->toString())] : [],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function serializePurchase(Purchase $purchase): array
    {
        return [
            'referenceCode' => $purchase->referenceCode()->toString(),
            'purchasedAt' => $purchase->purchasedAt()->format(\DateTimeInterface::ATOM),
            'grossAmount' => $purchase->grossAmount()->toDecimalString(),
            'discountAmount' => $purchase->discount()->toDecimalString(),
            'netAmount' => $purchase->netAmount()->toDecimalString(),
            'notes' => $purchase->notes(),
        ];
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

        if (!isset($payload['amount']) || !is_string($payload['amount']) || 1 !== preg_match(self::DECIMAL_PATTERN, $payload['amount'])) {
            $errors['amount'] = 'Must be a non-negative decimal with up to 2 decimal places.';
        }

        if (!isset($payload['customer']) || !is_array($payload['customer'])) {
            $errors['customer'] = 'Must be an object.';
        } else {
            if (!isset($payload['customer']['name']) || !is_string($payload['customer']['name']) || '' === trim($payload['customer']['name'])) {
                $errors['customer.name'] = 'Must be a non-empty string.';
            }

            if (!isset($payload['customer']['email']) || !is_string($payload['customer']['email']) || 1 !== preg_match(self::EMAIL_PATTERN, $payload['customer']['email'])) {
                $errors['customer.email'] = 'Must be a valid email.';
            }

            if (!isset($payload['customer']['document']) || !is_string($payload['customer']['document']) || '' === trim($payload['customer']['document']) || strlen($payload['customer']['document']) > 14) {
                $errors['customer.document'] = 'Must be a non-empty string (max 14 chars).';
            }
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

                if (!isset($item['productName']) || !is_string($item['productName']) || '' === trim($item['productName'])) {
                    $errors["items[$index].productName"] = 'Must be a non-empty string.';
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
