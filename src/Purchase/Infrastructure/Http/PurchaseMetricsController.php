<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Http;

use App\Purchase\Application\Query\CustomerPurchaseMetric;
use App\Purchase\Application\Query\ProductPurchaseMetric;
use App\Purchase\Infrastructure\Persistence\Dbal\PurchaseMetricsQuery;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Exposes the purchase metrics read model over HTTP.
 *
 * Serialization is explicit: monetary values are emitted as decimal strings
 * (never floats) so that NUMERIC precision is preserved end to end.
 */
#[Route('/purchases/metrics')]
final class PurchaseMetricsController
{
    /**
     * ISO-8601 date or datetime, optionally with timezone. Rejects relative
     * dates ("now", "next monday") and out-of-range calendar dates (2026-02-30).
     */
    private const ISO_8601_PATTERN = '/^(\d{4})-(\d{2})-(\d{2})(?:T\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?)?$/';

    public function __construct(
        private readonly PurchaseMetricsQuery $query,
    ) {
    }

    #[Route('', name: 'purchase_metrics_scalar', methods: ['GET'])]
    public function scalar(Request $request): JsonResponse
    {
        [$errors, $from, $to] = $this->resolvePeriod($request);

        if ([] !== $errors) {
            return $this->unprocessable($errors);
        }

        return new JsonResponse([
            'purchasesCount' => $this->query->countPurchases($from, $to),
            'totalNetAmount' => $this->query->totalNetAmount($from, $to),
            'averageNetAmount' => $this->query->averageNetAmount($from, $to),
            'totalDiscountAmount' => $this->query->totalDiscountAmount($from, $to),
            'averageDiscountAmount' => $this->query->averageDiscountAmount($from, $to),
            'totalProductsAmount' => $this->query->totalProductsAmount($from, $to),
            'averageProductUnitPrice' => $this->query->averageProductUnitPrice($from, $to),
        ]);
    }

    #[Route('/by-customer', name: 'purchase_metrics_by_customer', methods: ['GET'])]
    public function byCustomer(Request $request): JsonResponse
    {
        [$errors, $from, $to] = $this->resolvePeriod($request);
        [$paginationErrors, $limit, $offset] = $this->resolvePagination($request);
        $errors += $paginationErrors;

        if ([] !== $errors) {
            return $this->unprocessable($errors);
        }

        return new JsonResponse([
            'totalNetAmountByCustomer' => array_map(
                static fn (CustomerPurchaseMetric $metric): array => [
                    'customerId' => $metric->customerId,
                    'customerName' => $metric->customerName,
                    'amount' => $metric->amount,
                ],
                $this->query->totalNetAmountByCustomer($from, $to, $limit, $offset),
            ),
            'averageNetAmountByCustomer' => array_map(
                static fn (CustomerPurchaseMetric $metric): array => [
                    'customerId' => $metric->customerId,
                    'customerName' => $metric->customerName,
                    'amount' => $metric->amount,
                ],
                $this->query->averageNetAmountByCustomer($from, $to, $limit, $offset),
            ),
        ]);
    }

    #[Route('/by-product', name: 'purchase_metrics_by_product', methods: ['GET'])]
    public function byProduct(Request $request): JsonResponse
    {
        [$errors, $from, $to] = $this->resolvePeriod($request);
        [$paginationErrors, $limit, $offset] = $this->resolvePagination($request);
        $errors += $paginationErrors;

        if ([] !== $errors) {
            return $this->unprocessable($errors);
        }

        return new JsonResponse([
            'totalProductsAmountByProduct' => array_map(
                static fn (ProductPurchaseMetric $metric): array => [
                    'productId' => $metric->productId,
                    'productName' => $metric->productName,
                    'amount' => $metric->amount,
                ],
                $this->query->totalProductsAmountByProduct($from, $to, $limit, $offset),
            ),
            'averageProductsAmountByProduct' => array_map(
                static fn (ProductPurchaseMetric $metric): array => [
                    'productId' => $metric->productId,
                    'productName' => $metric->productName,
                    'amount' => $metric->amount,
                ],
                $this->query->averageProductsAmountByProduct($from, $to, $limit, $offset),
            ),
        ]);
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

        if (null !== $from && null !== $to && $from > $to) {
            if (!array_key_exists('from', $errors)) {
                $errors['from'] = 'Must not be greater than "to".';
            }
        }

        return [$errors, $from, $to];
    }

    /**
     * @return array{0: array<string, string>, 1: ?int, 2: int}
     */
    private function resolvePagination(Request $request): array
    {
        $errors = [];
        $limit = null;
        $offset = 0;

        if ($request->query->has('limit')) {
            $value = $request->query->get('limit');

            if (is_string($value) && 1 === preg_match('/^\d+$/', $value) && (int) $value > 0) {
                $limit = (int) $value;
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
