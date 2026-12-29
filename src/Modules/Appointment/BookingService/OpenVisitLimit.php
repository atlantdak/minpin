<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Our own tables, which WordPress has no functions for; joined to the text are only names of tables and conditions from the code.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Values go through prepare(); what is joined to the text is names of tables and columns from the code.

namespace MinPin\Modules\Appointment\BookingService;

use MinPin\Core\Security\ClientIpResolver;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Enums\ConfirmationMode;
use MinPin\Modules\Appointment\SettingsAdapter;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;

/**
 * How many future visits that nobody has paid for or approved one customer, and one network address,
 * may hold through the booking form: otherwise anybody could fill the whole calendar.
 *
 * Runs in the write transaction after the booking is stored, so the new visits are counted too. The
 * address is the one in the activity log, which keeps it for at least 30 days.
 */
class OpenVisitLimit
{
    /** Digits compared: "+1 (555) 010-9999" and "555 010 9999" are one phone. */
    private const PHONE_DIGITS = 9;

    public function __construct(
        private readonly \wpdb $wpdb,
        private readonly SettingsAdapter $settings,
    ) {
    }

    public function refusal(Booking $booking, string $ip): ?WP_Error
    {
        $perCustomer = $this->settings->getOpenVisitsPerCustomer();
        $perAddress  = $this->settings->getOpenVisitsPerAddress();
        $phone       = (string) preg_replace('/\D/', '', $booking->getCustomerPhone());

        $isOver = $perCustomer > 0 && (
            $this->count('b.customer_email = %s', $booking->getCustomerEmail()) > $perCustomer
            || (strlen($phone) >= 7 && $this->count(self::phoneDigits() . ' = %s', substr($phone, -self::PHONE_DIGITS)) > $perCustomer)
        );
        $isOver = $isOver || ($perAddress > 0 && !ClientIpResolver::isShared($ip) && $this->count(...self::fromAddress($ip)) > $perAddress);

        return $isOver ? ErrorFactory::custom(
            'minpin_too_many_open_visits',
            __('You already have many upcoming bookings here. Please contact us to book more.', 'minpin'),
            409,
        ) : null;
    }

    private function count(string $condition, string $value): int
    {
        $prefix   = $this->wpdb->prefix . 'minpin_';
        $statuses = [BookingStatus::Pending->value, BookingStatus::OnHold->value];
        // Where staff confirm by hand, a confirmed booking has been looked at.
        if ($this->settings->getConfirmationMode() !== ConfirmationMode::Manual) {
            $statuses[] = BookingStatus::Confirmed->value;
        }

        return (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(DISTINCT r.id) FROM {$prefix}reservations r
             JOIN {$prefix}bookings b ON b.id = r.booking_id
             LEFT JOIN {$prefix}activity_log l ON l.entity_type = 'booking' AND l.entity_id = b.id AND l.action = 'created'
             WHERE r.start_gmt > %s AND b.is_admin_booking = 0 AND b.date_paid_gmt IS NULL
             AND b.status IN (" . implode(', ', array_fill(0, count($statuses), '%s')) . ") AND {$condition}",
            gmdate('Y-m-d H:i:s'),
            ...[...$statuses, $value],
        ));
    }

    private static function phoneDigits(): string
    {
        $digits = 'b.customer_phone';
        foreach ([' ', '-', '(', ')', '.', '/', '+'] as $sign) {
            $digits = "REPLACE({$digits}, '{$sign}', '')";
        }

        return "SUBSTR({$digits}, -" . self::PHONE_DIGITS . ')';
    }

    /** @return array{string, string} one subscriber has a whole /64 of IPv6 addresses */
    private static function fromAddress(string $ip): array
    {
        return str_contains($ip, ':')
            ? ['LENGTH(HEX(INET6_ATON(l.ip))) = 32 AND SUBSTR(HEX(INET6_ATON(l.ip)), 1, 16) = %s', strtoupper(bin2hex(substr((string) inet_pton($ip), 0, 8)))]
            : ['l.ip = %s', $ip];
    }
}
