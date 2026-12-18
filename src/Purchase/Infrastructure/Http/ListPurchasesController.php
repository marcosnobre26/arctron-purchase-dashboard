<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Http;

use App\Purchase\Application\Query\PurchaseFilters;
use App\Purchase\Application\Query\PurchaseListItem;
use App\Purchase\Domain\ValueObject\Money;
use App\Purchase\Infrastructure\Persistence\Dbal\PurchasesQuery;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/purchases', name: 'list_purchases', methods: ['GET'])]
final class ListPurchasesController
{
    private const ISO_8601_PATTERN = '/^(\d{4})-(\d{2})-(\d{2})(?:T\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?)?$/';
    private const DECIMAL_PATTERN = '/^\d+(\.\d{1,2})?$/';
    private const DEFAULT_LIMIT = 20;
    private const MAX_LIMIT = 100;

    public function __construct(
        private readonly PurchasesQuery $query,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        [$errors, $filters, $limit, $offset] = $this->resolve($request);

        if ([] !== $errors) {
            return $this->unprocessable($errors);
        }

        $items = $this->query->find($filters, $limit, $offset);
        $total = $this->query->count($filters);

        return new JsonResponse([
            'items' => array_map(fn (PurchaseListItem $item): array => $this->serialize($item), $items),
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    /**
     * @return array{0: array<string, string>, 1: PurchaseFilters, 2: int, 3: int}
     */
    private function resolve(Request $request): array
    {
        $errors = [];

        $filters = $this->buildFilters($request, $errors);
        [$paginationErrors, $limit, $offset] = $this->resolvePagination($request);
        $errors += $paginationErrors;

        return [$errors, $filters, $limit, $offset];
    }

    /**
     * @param array<string, string> $errors
     */
    private function buildFilters(Request $request, array &$errors): PurchaseFilters
    {
        [$periodErrors, $from, $to] = $this->resolvePeriod($request);
        $errors += $periodErrors;

        [$amountErrors, $minAmount, $maxAmount] = $this->resolveAmountRange($request);
        $errors += $amountErrors;

        return new PurchaseFilters(
            referenceCode: $this->optionalString($request, 'referenceCode'),
            customerName: $this->optionalString($request, 'customerName'),
            customerEmail: $this->optionalString($request, 'customerEmail'),
            customerDocument: $this->optionalString($request, 'customerDocument'),
            from: $from,
            to: $to,
            minAmount: $minAmount,
            maxAmount: $maxAmount,
        );
    }

    /**
     * @return array{0: array<string, string>, 1: ?\DateTimeImmutable, 2: ?\DateTimeImmutable}
     */
    private function resolvePeriod(Request $request): array
    {
        $errors = [];
        $from = null;
        $to = null;

        $hasFrom = $request->query->has('from');
        $hasTo = $request->query->has('to');

        if ($hasFrom) {
            $from = $this->parseIso8601($request->query->get('from'));
            if (null === $from) {
                $errors['from'] = 'Must be a valid ISO-8601 date.';
            }
        }

        if ($hasTo) {
            $to = $this->parseIso8601($request->query->get('to'), true);
            if (null === $to) {
                $errors['to'] = 'Must be a valid ISO-8601 date.';
            }
        }

        if ($hasFrom !== $hasTo) {
            $field = $hasFrom ? 'from' : 'to';
            $other = $hasFrom ? 'to' : 'from';
            if (!array_key_exists($field, $errors)) {
                $errors[$field] = sprintf('Must be provided together with "%s".', $other);
            }
        }

        if (null !== $from && null !== $to && $from > $to && !array_key_exists('from', $errors)) {
            $errors['from'] = 'Must not be greater than "to".';
        }

        return [$errors, $from, $to];
    }

    /**
     * @return array{0: array<string, string>, 1: ?string, 2: ?string}
     */
    private function resolveAmountRange(Request $request): array
    {
        $errors = [];
        $min = $this->optionalDecimal($request, 'minAmount', $errors, 'minAmount');
        $max = $this->optionalDecimal($request, 'maxAmount', $errors, 'maxAmount');

        if (null !== $min && null !== $max) {
            if (Money::fromDecimalString($min)->isGreaterThan(Money::fromDecimalString($max))) {
                $errors['minAmount'] = 'Must not be greater than "maxAmount".';
            }
        }

        return [$errors, $min, $max];
    }

    /**
     * @return array{0: array<string, string>, 1: int, 2: int}
     */
    private function resolvePagination(Request $request): array
    {
        $errors = [];
        $limit = self::DEFAULT_LIMIT;
        $offset = 0;

        if ($request->query->has('limit')) {
            $value = $request->query->get('limit');
            if (is_string($value) && 1 === preg_match('/^\d+$/', $value) && (int) $value > 0) {
                $limit = min((int) $value, self::MAX_LIMIT);
            } else {
                $errors['limit'] = 'Must be a positive integer.';
            }
        }

        if ($request->query->has('offset')) {
            $value = $request->query->get('offset');
            if (is_string($value) && 1 === preg_match('/^\d+$/', $value)) {
                $offset = (int) $value;
            } else {
                $errors['offset'] = 'Must be a non-negative integer.';
            }
        }

        return [$errors, $limit, $offset];
    }

    private function optionalString(Request $request, string $name): ?string
    {
        $value = $request->query->get($name);

        return is_string($value) && '' !== $value ? $value : null;
    }

    /**
     * @param array<string, string> $errors
     */
    private function optionalDecimal(Request $request, string $name, array &$errors, string $errorKey): ?string
    {
        if (!$request->query->has($name)) {
            return null;
        }

        $value = $request->query->get($name);

        if (is_string($value) && 1 === preg_match(self::DECIMAL_PATTERN, $value)) {
            return $value;
        }

        $errors[$errorKey] = 'Must be a non-negative decimal with up to 2 decimal places.';

        return null;
    }

    private function parseIso8601(mixed $value, bool $endOfDayWhenDateOnly = false): ?\DateTimeImmutable
    {
        if (!is_string($value) || 1 !== preg_match(self::ISO_8601_PATTERN, $value, $matches)) {
            return null;
        }

        if (!checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
            return null;
        }

        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }

        // "2026-12-10" delimita o dia inteiro; "2026-12-10T14:00" é um instante.
        if ($endOfDayWhenDateOnly && !str_contains($value, 'T')) {
            return $date->setTime(23, 59, 59);
        }

        return $date;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(PurchaseListItem $item): array
    {
        return [
            'referenceCode' => $item->referenceCode,
            'purchasedAt' => $item->purchasedAt,
            'grossAmount' => $item->grossAmount,
            'discountAmount' => $item->discountAmount,
            'netAmount' => $item->netAmount,
            'notes' => $item->notes,
            'customer' => [
                'name' => $item->customerName,
                'email' => $item->customerEmail,
                'document' => $item->customerDocument,
            ],
            'items' => $item->items,
        ];
    }

    /**
     * @param array<string, string> $errors
     */
    private function unprocessable(array $errors): JsonResponse
    {
        return new JsonResponse([
            'error' => 'invalid_query',
            'message' => 'The query string is invalid.',
            'details' => $errors,
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
