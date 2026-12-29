<?php

declare(strict_types=1);

namespace MinPin\WordPress\Repository;

/**
 * Normalize REST collection params (page/per_page/order) into criteria that
 * WpDataStore::query/count can safely consume.
 *
 * Without this normalization, controllers pass raw `page`, `per_page`, `order`
 * keys straight into WpDataStore::buildWhere(), which treats unknown keys as
 * column predicates and produces SQL like `WHERE page='1' AND per_page='10'`
 * → "Unknown column 'page'" → empty result set.
 */
final class CollectionCriteria
{
    /**
     * @param array<string, mixed> $criteria
     * @return array<string, mixed>
     */
    public static function normalize(array $criteria): array
    {
        $page    = isset($criteria['page'])     ? max(1, (int) $criteria['page']) : null;
        $perPage = isset($criteria['per_page']) ? max(1, (int) $criteria['per_page']) : null;

        $orderRaw = $criteria['order'] ?? null;
        $order    = is_string($orderRaw) ? strtolower(trim($orderRaw)) : null;
        $order    = in_array($order, ['asc', 'desc'], true) ? $order : null;

        unset($criteria['page'], $criteria['per_page'], $criteria['order']);

        // Combine orderby + order if orderby is a bare column (no direction yet).
        if (isset($criteria['orderby']) && is_string($criteria['orderby'])) {
            $orderby = trim($criteria['orderby']);
            if ($orderby !== '' && $order !== null && !str_contains($orderby, ' ')) {
                $criteria['orderby'] = $orderby . ' ' . strtoupper($order);
            } elseif ($orderby === '') {
                unset($criteria['orderby']);
            }
        }
        // Records of one order would come in any sequence; the older one goes first.
        if (preg_match('/^sort_order( ASC| DESC)?$/i', (string) ($criteria['orderby'] ?? '')) === 1) {
            $criteria['orderby'] .= ', id ASC';
        }

        // page + per_page → limit + offset (only when per_page is provided;
        // page alone has no meaning without a page size).
        if ($perPage !== null) {
            $criteria['limit']  = $perPage;
            $criteria['offset'] = $page !== null ? ($page - 1) * $perPage : 0;
        }

        return $criteria;
    }
}
