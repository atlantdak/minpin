<?php

declare(strict_types=1);

namespace MinPin\WordPress\Rest;

use DateTimeImmutable;
use DateTimeZone;
use WP_REST_Request;

class CollectionParams
{
    /**
     * @param string[] $filterWhitelist   Per-resource filter param names.
     * @param string[] $orderbyWhitelist  First entry is the default orderby.
     */
    public function parse(WP_REST_Request $request, array $filterWhitelist, array $orderbyWhitelist): CollectionQuery
    {
        $page = max(1, (int) ($request->get_param('page') ?? 1));
        $perPage = max(1, min(100, (int) ($request->get_param('per_page') ?? 10)));

        $include = $this->parseIdList($request->get_param('include'));
        $exclude = $this->parseIdList($request->get_param('exclude'));

        $orderbyRaw = (string) ($request->get_param('orderby') ?? '');
        $defaultOrderby = $orderbyWhitelist[0] ?? 'id';
        $orderby = in_array($orderbyRaw, $orderbyWhitelist, true) ? $orderbyRaw : $defaultOrderby;

        $orderRaw = strtolower((string) ($request->get_param('order') ?? 'desc'));
        $order = in_array($orderRaw, ['asc', 'desc'], true) ? $orderRaw : 'desc';

        $search = $request->get_param('search');
        $search = is_string($search) && $search !== '' ? $search : null;

        $after = $this->parseIso($request->get_param('after'));
        $before = $this->parseIso($request->get_param('before'));

        $filters = [];
        foreach ($filterWhitelist as $name) {
            $raw = $request->get_param($name);
            if ($raw === null || $raw === '') {
                continue;
            }
            $filters[$name] = is_array($raw) ? array_values($raw) : $this->splitCsvIfString($raw);
        }

        return new CollectionQuery(
            $page, $perPage, $include, $exclude,
            $orderby, $order, $search, $after, $before, $filters
        );
    }

    /** @return int[] */
    private function parseIdList(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);
        $out = [];
        foreach ($parts as $p) {
            $n = (int) $p;
            if ($n > 0) {
                $out[] = $n;
            }
        }
        return $out;
    }

    private function splitCsvIfString(mixed $raw): mixed
    {
        if (!is_string($raw)) {
            return $raw;
        }
        if (!str_contains($raw, ',')) {
            return $raw;
        }
        return array_values(array_filter(array_map('trim', explode(',', $raw)), static fn($v) => $v !== ''));
    }

    private function parseIso(mixed $raw): ?DateTimeImmutable
    {
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        try {
            return (new DateTimeImmutable($raw))->setTimezone(new DateTimeZone('UTC'));
        } catch (\Throwable) {
            return null;
        }
    }
}
