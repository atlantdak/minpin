<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Modules\Appointment\Repositories;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Coupons\CouponValues;
use MinPin\Core\Database\TransactionRunner;
use MinPin\Core\DateTime\SiteClock;
use MinPin\Core\Exceptions\DuplicateKeyException;
use MinPin\Core\ValueObjects\Money;
use MinPin\Modules\Appointment\Entities\CouponData;

/**
 * Coupons in minpin_coupons, and the rules a coupon is applied by. See CouponsTableSchema for
 * what `active_code` and `status` mean.
 */
class CouponRepository
{
    private const TABLE = 'minpin_coupons';

    /** Contract orderby value => column. */
    private const ORDERBY = ['id' => 'id', 'code' => 'code'];

    /** @param ?TransactionRunner $tx needed by incrementUsage() only */
    public function __construct(
        private readonly DataStoreInterface $dataStore,
        private readonly ?TransactionRunner $tx = null,
        private readonly SiteClock $clock = new SiteClock(),
    ) {
    }

    /** The coupon this code redeems; upper and lower case are the same code. */
    public function findByCode(string $code): ?CouponData
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        $rows = $this->dataStore->query(self::TABLE, ['active_code' => $code, 'limit' => 1]);

        return $rows === [] ? null : $this->fromRow($rows[0]);
    }

    /** Any coupon, also one that cannot be redeemed any more: bookings refer to it. */
    public function findById(int $id): ?CouponData
    {
        $row = $id > 0 ? $this->dataStore->get(self::TABLE, $id) : null;

        return $row === null ? null : $this->fromRow($row);
    }

    public function isValid(CouponData $coupon): bool
    {
        // Expiration check: the last day itself (at the site) still counts
        if ($coupon->expirationDate !== null) {
            if ($coupon->expirationDate < $this->clock->today()) {
                return false;
            }
        }

        // Usage limit check
        if ($coupon->usageLimit > 0 && $coupon->usageCount >= $coupon->usageLimit) {
            return false;
        }

        return true;
    }

    public function isApplicableForReservation(
        CouponData $coupon,
        int $serviceId,
        \DateTimeImmutable $date,
    ): bool {
        // Service check: empty serviceIds = applies to all
        if (!empty($coupon->serviceIds) && !in_array($serviceId, $coupon->serviceIds, true)) {
            return false;
        }

        // Date range check
        $dateStr = $date->format('Y-m-d');
        if ($coupon->minDate !== null && $dateStr < $coupon->minDate) {
            return false;
        }
        if ($coupon->maxDate !== null && $dateStr > $coupon->maxDate) {
            return false;
        }

        return true;
    }

    /** isApplicableForReservation() on the site-local date of the visit's start instant. */
    public function appliesToVisit(CouponData $coupon, int $serviceId, \DateTimeImmutable $start): bool
    {
        return $this->isApplicableForReservation($coupon, $serviceId, new \DateTimeImmutable($this->clock->dateOf($start)));
    }

    public function calculateDiscount(CouponData $coupon, Money $subtotal): Money
    {
        $currency = $subtotal->getCurrency();

        if ($coupon->isFixed()) {
            $couponAmount = Money::from($coupon->amount, $currency);
            // Cap at subtotal
            if (bccomp($couponAmount->getAmount(), $subtotal->getAmount(), 2) > 0) {
                return $subtotal;
            }
            return $couponAmount;
        }

        if ($coupon->isPercentage()) {
            $factor = bcdiv($coupon->amount, '100', 4);
            return $subtotal->multiply($factor);
        }

        return Money::zero($currency);
    }

    /**
     * Count one use of the coupon under its row lock.
     *
     * Must run inside the TransactionRunner transaction. The FOR UPDATE read returns the latest
     * committed counter, not the transaction snapshot, so an increment committed while this
     * transaction waited for the lock is seen. The primary key locks this coupon's row only.
     *
     * @param bool $evenOverLimit counts the use past the limit too: the discount was granted already
     * @return bool false when the limit is exhausted or the coupon is gone
     * @throws \LogicException   when called outside a transaction (programmer error)
     * @throws \RuntimeException when a statement fails (lock wait timeout, SQL error)
     */
    public function incrementUsage(CouponData $coupon, bool $evenOverLimit = false): bool
    {
        if ($this->tx === null || !$this->tx->isActive()) {
            throw new \LogicException('CouponRepository::incrementUsage() must run inside a TransactionRunner transaction.');
        }

        $table = $this->dataStore->tableName(self::TABLE);
        $rows  = $this->dataStore->rawQueryOrFail(
            "SELECT usage_count, usage_limit FROM `{$table}` WHERE id = %d FOR UPDATE",
            [$coupon->id],
        );
        if ($rows === []) {
            return false;
        }

        $limit = (int) $rows[0]['usage_limit'];
        $fits  = $limit === 0 || (int) $rows[0]['usage_count'] < $limit;
        if ($fits || $evenOverLimit) {
            $this->dataStore->rawQueryOrFail("UPDATE `{$table}` SET usage_count = usage_count + 1 WHERE id = %d", [$coupon->id]);
        }

        return $fits;
    }

    /**
     * Create (id 0) or update a coupon and return it as stored.
     *
     * An update never writes usage_count: only incrementUsage() changes it (D14), and the value
     * read before the edit would erase concurrent uses. Saving makes the coupon redeemable by its
     * code; a coupon that shared its code with another one when it was moved from the old posts
     * stays unredeemable until it gets a code of its own.
     *
     * @throws DuplicateKeyException     when another coupon already uses the code
     * @throws \InvalidArgumentException when a value cannot be stored (see CouponValues)
     * @throws \RuntimeException         when the row cannot be written
     */
    public function save(CouponData $coupon): CouponData
    {
        $code = CouponValues::code($coupon->code);
        $now  = gmdate('Y-m-d H:i:s');
        $data = [
            'code'            => $code,
            'active_code'     => $code === '' ? null : $code,
            'description'     => $coupon->description,
            'type'            => CouponValues::type($coupon->type),
            'amount'          => CouponValues::amount($coupon->amount),
            'expiration_date' => CouponValues::date($coupon->expirationDate),
            'service_ids'     => (string) json_encode(self::ids($coupon->serviceIds)),
            'min_date'        => CouponValues::date($coupon->minDate),
            'max_date'        => CouponValues::date($coupon->maxDate),
            'usage_limit'     => max(0, $coupon->usageLimit),
            'is_public'       => (int) $coupon->isPublic,
            'updated_at'      => $now,
        ];

        if ($coupon->id === 0) {
            if ($code === '') {
                throw new \InvalidArgumentException('Coupon code is required.');
            }
            $id = $this->dataStore->insert(self::TABLE, $data + ['usage_count' => 0, 'created_at' => $now]);
        } else {
            $id      = $coupon->id;
            $current = $this->dataStore->get(self::TABLE, $id);
            if ($current === null) {
                throw new \RuntimeException(sprintf('Coupon %d does not exist.', $id));
            }
            if ($current['status'] !== 'published' || ($current['code'] === $code && $this->codeBelongsToAnother($code, $id))) {
                $data['active_code'] = null;
            }
            $this->dataStore->update(self::TABLE, $data, ['id' => $id]);
        }

        return $this->findById($id)
            ?? throw new \RuntimeException(sprintf('Failed to read back coupon %d after save.', $id));
    }

    /**
     * @throws \InvalidArgumentException when the coupon has no id
     * @throws \RuntimeException         when nothing was deleted
     */
    public function delete(CouponData $coupon): void
    {
        if ($coupon->id <= 0) {
            throw new \InvalidArgumentException('Cannot delete coupon without id.');
        }
        if ($this->dataStore->delete(self::TABLE, ['id' => $coupon->id]) === 0) {
            throw new \RuntimeException(sprintf('Failed to delete coupon %d.', $coupon->id));
        }
    }

    /**
     * One page of the coupons an administrator manages.
     *
     * Filters: search (every word must be in the code or the description), discount_type,
     * page (1), per_page (10, at most 100), orderby ('id'|'code'), order ('desc'|'asc').
     *
     * @param array<string, mixed> $filters
     * @return CouponData[]
     */
    public function findAll(array $filters = []): array
    {
        $perPage   = min(100, max(1, (int) ($filters['per_page'] ?? 10)));
        $offset    = (max(1, (int) ($filters['page'] ?? 1)) - 1) * $perPage;
        $column    = self::ORDERBY[(string) ($filters['orderby'] ?? 'id')] ?? 'id';
        $direction = strtolower((string) ($filters['order'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
        $order     = $column === 'id' ? "id {$direction}" : "{$column} {$direction}, id {$direction}";

        [$where, $args] = $this->where($filters);
        $table = $this->dataStore->tableName(self::TABLE);
        $rows  = $this->dataStore->rawQuery(
            "SELECT * FROM `{$table}` WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d",
            [...$args, $perPage, $offset],
        );

        return array_map($this->fromRow(...), $rows);
    }

    /** @param array<string, mixed> $filters the same filters as findAll() */
    public function count(array $filters = []): int
    {
        [$where, $args] = $this->where($filters);
        $table = $this->dataStore->tableName(self::TABLE);
        $rows  = $this->dataStore->rawQuery("SELECT COUNT(*) AS total FROM `{$table}` WHERE {$where}", $args);

        return (int) ($rows[0]['total'] ?? 0);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{string, list<string>} the condition and its prepare() arguments, never empty
     */
    private function where(array $filters): array
    {
        $parts = ['status = %s'];
        $args  = ['published'];

        if (!empty($filters['discount_type'])) {
            $parts[] = 'type = %s';
            $args[]  = (string) $filters['discount_type'];
        }
        $words = preg_split('/\s+/u', trim((string) ($filters['search'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($words as $word) {
            $like    = '%' . addcslashes($word, '\\%_') . '%';
            $parts[] = '(code LIKE %s OR description LIKE %s)';
            array_push($args, $like, $like);
        }

        return [implode(' AND ', $parts), $args];
    }

    private function codeBelongsToAnother(string $code, int $id): bool
    {
        $holder = $this->findByCode($code);

        return $holder !== null && $holder->id !== $id;
    }

    /**
     * @param array<mixed> $ids
     * @return list<int>
     */
    private static function ids(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    }

    /** @param array<string, mixed> $row */
    private function fromRow(array $row): CouponData
    {
        $type   = (string) $row['type'];
        $amount = (string) $row['amount'];
        if ($type === 'percentage' && str_contains($amount, '.')) {
            $amount = rtrim(rtrim($amount, '0'), '.'); // the column pads "15" to "15.00"
        }

        return new CouponData(
            id: (int) $row['id'],
            code: (string) $row['code'],
            description: (string) $row['description'],
            type: $type,
            amount: $amount,
            expirationDate: $row['expiration_date'] ?? null,
            serviceIds: self::ids((array) json_decode((string) $row['service_ids'], true)),
            minDate: $row['min_date'] ?? null,
            maxDate: $row['max_date'] ?? null,
            usageLimit: (int) $row['usage_limit'],
            usageCount: (int) $row['usage_count'],
            isPublic: (bool) $row['is_public'],
            isRedeemable: ($row['active_code'] ?? null) !== null,
        );
    }
}
