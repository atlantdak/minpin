<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schema;

use MinPin\Core\Schema\AbstractTableSchema;

class BookingsTableSchema extends AbstractTableSchema
{
    /** Lists sorted by visit, creation or total; the activity feed reads a date and the status alone. */
    private const LIST_INDEXES = [
        'idx_first_visit'        => '(first_visit_gmt)',
        'idx_status_first_visit' => '(status, first_visit_gmt)',
        // id before status: these lists are ordered by date, then id.
        'idx_created_gmt'        => '(date_created_gmt, id, status)',
        'idx_paid_gmt'           => '(date_paid_gmt, id, status)',
        'idx_cancelled_gmt'      => '(date_cancelled_gmt, id, status)',
        'idx_total'              => '(total)',
    ];

    public function getTableName(): string
    {
        return 'minpin_bookings';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        $listKeys = implode(",\n            ", array_map(
            static fn (string $name, string $columns): string => "KEY {$name} {$columns}",
            array_keys(self::LIST_INDEXES),
            self::LIST_INDEXES,
        ));

        return "CREATE TABLE {$prefix}minpin_bookings (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            uid varchar(36) NOT NULL,
            customer_id bigint(20) unsigned DEFAULT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            currency char(3) NOT NULL DEFAULT 'USD',
            customer_notes text NOT NULL,
            internal_notes text DEFAULT NULL,
            customer_name varchar(200) NOT NULL DEFAULT '',
            customer_email varchar(255) NOT NULL DEFAULT '',
            customer_phone varchar(50) NOT NULL DEFAULT '',
            coupon_id bigint(20) unsigned DEFAULT NULL,
            coupon_code varchar(100) NOT NULL DEFAULT '',
            coupon_usage_counted_id bigint(20) unsigned DEFAULT NULL,
            expecting_payment_id bigint(20) unsigned DEFAULT NULL,
            is_admin_booking tinyint(1) NOT NULL DEFAULT 0,
            created_by bigint(20) unsigned DEFAULT NULL,
            origin varchar(20) NOT NULL DEFAULT '',
            subtotal decimal(12,2) NOT NULL DEFAULT 0.00,
            discount decimal(12,2) NOT NULL DEFAULT 0.00,
            tax decimal(12,2) NOT NULL DEFAULT 0.00,
            total decimal(12,2) NOT NULL DEFAULT 0.00,
            date_created_gmt datetime DEFAULT NULL,
            date_modified_gmt datetime DEFAULT NULL,
            date_paid_gmt datetime DEFAULT NULL,
            date_cancelled_gmt datetime DEFAULT NULL,
            cancelled_by varchar(20) NOT NULL DEFAULT '',
            cancelled_by_user bigint(20) unsigned DEFAULT NULL,
            cancel_reason varchar(30) NOT NULL DEFAULT '',
            cancel_note varchar(500) NOT NULL DEFAULT '',
            cancel_customer_shown tinyint(1) NOT NULL DEFAULT 0,
            payment_due_gmt datetime DEFAULT NULL,
            terms_accepted_gmt datetime DEFAULT NULL,
            first_visit_gmt datetime DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uid (uid),
            KEY customer_id (customer_id),
            KEY status_created (status, created_at),
            KEY created_by (created_by),
            KEY idx_status_created_gmt (status, date_created_gmt),
            KEY idx_customer_id_created_gmt (customer_id, date_created_gmt),
            KEY idx_status_payment_due (status, payment_due_gmt),
            {$listKeys}
        ) ENGINE=InnoDB {$charset};";
    }
}
