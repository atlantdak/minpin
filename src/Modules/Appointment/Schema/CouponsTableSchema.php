<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schema;

use MinPin\Core\Schema\AbstractTableSchema;
use MinPin\Core\Schema\SchemaGuards;

/**
 * Coupons. The id of a coupon moved from a minpin_coupon post is the id of that post, so
 * minpin_bookings.coupon_id and coupon_usage_counted_id keep pointing at the same coupon.
 *
 * - active_code: the code while the coupon can be redeemed by code, NULL when it cannot (an
 *   archived coupon, a duplicate code or a broken value found by the migration). UNIQUE ignores
 *   NULLs, so such coupons keep their `code` for existing bookings without reserving it. The
 *   collation is set explicitly: uniqueness ignores case even on a site with a binary collation.
 * - status: 'published' coupons are listed; 'archived' ones only resolve for their bookings.
 * - usage_count: written only by CouponRepository::incrementUsage() under the row lock (D14).
 */
class CouponsTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_coupons';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_coupons (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            code varchar(100) NOT NULL DEFAULT '',
            active_code varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            description text NOT NULL,
            type varchar(20) NOT NULL DEFAULT 'fixed',
            amount decimal(12,2) NOT NULL DEFAULT 0.00,
            expiration_date date DEFAULT NULL,
            service_ids text NOT NULL,
            min_date date DEFAULT NULL,
            max_date date DEFAULT NULL,
            usage_limit int unsigned NOT NULL DEFAULT 0,
            usage_count int unsigned NOT NULL DEFAULT 0,
            is_public tinyint(1) NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'published',
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY active_code (active_code),
            KEY status (status)
        ) ENGINE=InnoDB {$charset};";
    }

    /** The usage limit relies on row locks, code uniqueness on the index: no version without both. */
    public function isUpgradeComplete(string $fromVersion = ''): bool
    {
        return SchemaGuards::tableIsInnoDb('minpin_coupons')
            && SchemaGuards::indexIsUnique('minpin_coupons', 'active_code');
    }
}
