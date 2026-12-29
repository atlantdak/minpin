<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Repositories;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Contracts\ReportsGatewayMode;

/**
 * The payments of the site as a list: each with its customer and what was refunded of it, and the
 * money of a period.
 *
 * A payment belongs to the day the money arrived, and until then to the day it was started.
 * Not limited to a booking scope: only for viewers UnscopedSurfaceGate lets through.
 *
 * @phpstan-type Filters array{module_type?: string, booking_id?: int, customer_id?: int, gateway?: string, status?: string,
 *     from_gmt?: string, before_gmt?: string, search?: string, search_contacts?: bool, before_id?: int}
 */
final class PaymentListQuery
{
    private const DATE     = 'p.list_date_gmt';
    /**
     * A search that finds more payments than this stays a condition of the query. High on purpose:
     * the condition joins every payment to its booking and customer, twice.
     */
    private const SEARCH_IDS_LIMIT = 20000;
    private const REFUND_DATE = 'COALESCE(r.date_completed_gmt, r.date_created_gmt)';
    private const CUSTOMER = "COALESCE(NULLIF(b.customer_name, ''), CONCAT(c.first_name, ' ', c.last_name), '')";

    /** Sort name of the API => what it sorts by. */
    private const ORDER = [
        'id'               => 'p.id',
        'date'             => self::DATE,
        'date_created_gmt' => 'p.date_created_gmt',
        'status'           => 'p.status',
        'amount'           => 'p.amount',
        'refunded'         => 'refunded',
        'customer'         => 'customer_name',
    ];

    /** @var array{0: string, 1: list<int>|null}|null the last search and what withFoundIds() found for it */
    private ?array $lastSearch = null;

    public function __construct(private readonly DataStoreInterface $store)
    {
    }

    /** @return list<string> */
    public static function sorts(): array
    {
        return array_keys(self::ORDER);
    }

    /**
     * Rows of minpin_payments with `refunded`, `customer_name`, `customer_email` and `customer_phone`.
     *
     * @param Filters $filters
     * @return list<array<string, mixed>>
     */
    public function page(array $filters, string $orderBy, string $order, int $limit, int $offset = 0): array
    {
        $filters   = $this->withFoundIds($filters);
        [$where, $args] = $this->where($filters);
        $by        = self::ORDER[$orderBy] ?? self::DATE;
        $direction = strtolower($order) === 'asc' ? 'ASC' : 'DESC';
        $refunds   = $this->store->tableName('minpin_refunds');
        $customer  = self::CUSTOMER;
        $refunded  = "(SELECT COALESCE(SUM(r.amount), 0) FROM `{$refunds}` r WHERE r.payment_id = p.id AND r.status = 'completed')";
        $place     = match ($by) {
            'refunded'      => $refunded,
            'customer_name' => $customer,
            default         => $by,
        };
        $from      = $this->from($by === 'customer_name' || $this->asksCustomer($filters));

        // The page is cut first, so its rows alone are joined with customers and refunds.
        return array_values(array_map(static fn (array $row): array => array_diff_key($row, ['list_date_gmt' => true]), $this->store->rawQueryOrFail(
            "SELECT p.*, b.id AS found_booking_id, {$customer} AS customer_name,
                COALESCE(NULLIF(b.customer_email, ''), c.email, '') AS customer_email,
                COALESCE(NULLIF(b.customer_phone, ''), NULLIF(c.phone, ''), c.phone_e164, '') AS customer_phone,
                {$refunded} AS refunded
             FROM (SELECT p.id, {$place} AS place {$from}{$where} ORDER BY place {$direction}, p.id {$direction} LIMIT %d OFFSET %d) page
             {$this->joined('page.id')} ORDER BY page.place {$direction}, p.id {$direction}",
            [...$args, $limit, $offset],
        )));
    }

    /** @param Filters $filters */
    public function count(array $filters): int
    {
        $filters        = $this->withFoundIds($filters);
        [$where, $args] = $this->where($filters);

        return (int) ($this->store->rawQueryOrFail("SELECT COUNT(*) AS total {$this->from($this->asksCustomer($filters))}{$where}", $args)[0]['total'] ?? 0);
    }

    /**
     * What came in and what went back, in each currency. A refund counts on the day it was made,
     * whenever the payment was. The status filter does not apply: only completed payments are
     * money. Payments made in a gateway's test mode are not.
     *
     * @param Filters $filters
     * @return list<array{currency: string, received: string, refunded: string, net: string, payments: int, refunds: int}>
     */
    public function totals(array $filters): array
    {
        unset($filters['status'], $filters['before_id']);
        $filters  = $this->withFoundIds($filters);
        $customer = $this->asksCustomer($filters);
        [$paid, $paidArgs]     = $this->where(['status' => 'completed', 'live' => true] + $filters);
        [$back, $backArgs]     = $this->where(['live' => true] + $filters, self::REFUND_DATE);
        $refunds = $this->store->tableName('minpin_refunds');

        $rows = $this->store->rawQueryOrFail(
            "SELECT t.currency, SUM(t.received) AS received, SUM(t.refunded) AS refunded,
                SUM(t.received) - SUM(t.refunded) AS net, SUM(t.payments) AS payments, SUM(t.refunds) AS refunds
             FROM (
                SELECT p.currency, SUM(p.amount) AS received, 0 AS refunded, COUNT(*) AS payments, 0 AS refunds
                {$this->from($customer)}{$paid} GROUP BY p.currency
                UNION ALL
                SELECT r.currency, 0, SUM(r.amount), 0, COUNT(*)
                {$this->from($customer, "JOIN `{$refunds}` r ON r.payment_id = p.id AND r.status = 'completed'")}{$back} GROUP BY r.currency
             ) t GROUP BY t.currency ORDER BY t.currency",
            [...$paidArgs, ...$backArgs],
        );
        $money = static fn (mixed $sum): string => bcadd((string) $sum, '0', 2);

        return array_values(array_map(static fn (array $row): array => [
            'currency' => (string) $row['currency'],
            'received' => $money($row['received']),
            'refunded' => $money($row['refunded']),
            'net'      => $money($row['net']),
            'payments' => (int) $row['payments'],
            'refunds'  => (int) $row['refunds'],
        ], $rows));
    }

    /** @return list<string> the payment methods there are payments of */
    public function gateways(): array
    {
        $table = $this->store->tableName('minpin_payments');

        return array_map('strval', array_column($this->store->rawQueryOrFail("SELECT DISTINCT gateway FROM `{$table}` ORDER BY gateway"), 'gateway'));
    }

    /** The payments; with their bookings and customers only when a condition or the order needs them. */
    private function from(bool $customer, string $join = ''): string
    {
        return "FROM `{$this->store->tableName('minpin_payments')}` p {$join}" . ($customer ? $this->customerJoins() : '');
    }

    /** The payments whose ids are in this column, with their bookings and customers. */
    private function joined(string $idColumn): string
    {
        return "JOIN `{$this->store->tableName('minpin_payments')}` p ON p.id = {$idColumn}" . $this->customerJoins();
    }

    private function customerJoins(): string
    {
        return "
            LEFT JOIN `{$this->store->tableName('minpin_bookings')}` b ON b.id = p.module_booking_id AND p.module_type = 'appointment'
            LEFT JOIN `{$this->store->tableName('minpin_customers')}` c ON c.id = COALESCE(b.customer_id, p.customer_id)";
    }

    /** @param array<string, mixed> $filters */
    private function asksCustomer(array $filters): bool
    {
        return isset($filters['customer_id']) || trim((string) ($filters['search'] ?? '')) !== '';
    }

    /**
     * A search reads every payment with its customer, and a list needs it for the page, the total and
     * the money. When it finds few payments, their ids replace it.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function withFoundIds(array $filters): array
    {
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search === '') {
            return $filters;
        }

        $contacts = !empty($filters['search_contacts']);
        $key      = ($contacts ? '1' : '0') . $search;
        if (($this->lastSearch[0] ?? null) !== $key) {
            [$matches, $args] = $this->matching($search, $contacts);
            $ids = array_map('intval', array_column($this->store->rawQueryOrFail(
                "SELECT p.id {$this->from(true)} WHERE {$matches} LIMIT %d",
                [...$args, self::SEARCH_IDS_LIMIT + 1],
            ), 'id'));
            $this->lastSearch = [$key, count($ids) > self::SEARCH_IDS_LIMIT ? null : $ids];
        }
        if ($this->lastSearch[1] !== null) {
            unset($filters['search']);
            $filters['ids'] = $this->lastSearch[1];
        }

        return $filters;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: list<int|string>}
     */
    private function where(array $filters, string $date = self::DATE): array
    {
        $parts = [];
        $args  = [];
        foreach ([
            'module_type' => 'p.module_type = %s',
            'booking_id'  => 'p.module_booking_id = %d',
            'customer_id' => 'COALESCE(b.customer_id, p.customer_id) = %d',
            'gateway'     => 'p.gateway = %s',
            'status'      => 'p.status = %s',
            'from_gmt'    => "{$date} >= %s",
            'before_gmt'  => "{$date} < %s",
            'before_id'   => 'p.id < %d',
        ] as $name => $condition) {
            if (isset($filters[$name])) {
                $parts[] = $condition;
                $args[]  = $filters[$name];
            }
        }
        if (isset($filters['ids'])) {
            $parts[] = $filters['ids'] === [] ? '1 = 0' : 'p.id IN (' . implode(', ', $filters['ids']) . ')';
        }
        if (!empty($filters['live'])) {
            $parts[] = "p.gateway_mode <> '" . ReportsGatewayMode::TEST . "'";
        }
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            [$parts[], $searchArgs] = $this->matching($search, !empty($filters['search_contacts']));
            $args = [...$args, ...$searchArgs];
        }

        return [$parts === [] ? '' : ' WHERE ' . implode(' AND ', $parts), $args];
    }

    /**
     * A customer's name, the number of the booking, the gateway's own payment id. Contacts only for
     * who may read them: a match would otherwise confirm whose email or phone it is.
     *
     * @return array{0: string, 1: list<int|string>}
     */
    private function matching(string $search, bool $contacts): array
    {
        global $wpdb;
        $like  = '%' . $wpdb->esc_like($search) . '%';
        $parts = ['b.customer_name LIKE %s', "CONCAT(c.first_name, ' ', c.last_name) LIKE %s", 'p.gateway_payment_id LIKE %s'];
        if ($contacts) {
            array_push($parts, 'b.customer_email LIKE %s', 'c.email LIKE %s', 'b.customer_phone LIKE %s', 'c.phone LIKE %s', 'c.phone_e164 LIKE %s');
        }
        $args   = array_fill(0, count($parts), $like);
        $number = ltrim($search, '#');
        if (ctype_digit($number) && strlen($number) < 19) {
            $parts[] = 'p.module_booking_id = %d';
            $args[]  = (int) $number;
        }

        return ['(' . implode(' OR ', $parts) . ')', $args];
    }
}
