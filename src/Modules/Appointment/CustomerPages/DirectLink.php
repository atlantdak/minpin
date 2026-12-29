<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerPages;

/**
 * A signed link to one booking: /?minpin_action=…&id=…&uid=…&token=…
 *
 * The address and the signature are the ones of the emails already sent, so they never change:
 * the token is wp_hash() of the other three parameters. Whoever has the link acts for the customer.
 * Every action has its own token: the link of an email opens the page, only the button of that
 * page holds the token that cancels.
 */
final class DirectLink
{
    public const CANCEL_PAGE    = 'booking-cancellation-page';
    public const CANCEL         = 'booking-cancellation';
    public const CANCELLED_PAGE = 'booking-cancelled-page';
    public const RECEIVED_PAGE  = 'reservation-received-page';
    public const CALENDAR_FILE  = 'booking-calendar-file';

    private const ACTIONS = [self::CANCEL_PAGE, self::CANCEL, self::CANCELLED_PAGE, self::RECEIVED_PAGE, self::CALENDAR_FILE];

    /** @param int $id 0 when the link is broken or its signature is wrong */
    private function __construct(
        public readonly string $action,
        public readonly int $id,
        public readonly string $uid,
    ) {
    }

    public static function url(string $action, int $id, string $uid): string
    {
        return add_query_arg(self::params($action, $id, $uid) + ['token' => self::token($action, $id, $uid)], site_url());
    }

    /**
     * @param array<string, mixed> $query unslashed
     * @return self|null null when the request is not one of these links
     */
    public static function fromQuery(array $query): ?self
    {
        $action = self::text($query, 'minpin_action');
        if (!in_array($action, self::ACTIONS, true)) {
            return null;
        }

        $id  = absint(self::text($query, 'id'));
        $uid = sanitize_text_field(self::text($query, 'uid'));

        return $id > 0 && $uid !== '' && hash_equals(self::token($action, $id, $uid), self::text($query, 'token'))
            ? new self($action, $id, $uid)
            : new self($action, 0, '');
    }

    private static function token(string $action, int $id, string $uid): string
    {
        return (string) wp_hash(build_query(self::params($action, $id, $uid)));
    }

    /** @return array<string, string|int> the order is part of the signature */
    private static function params(string $action, int $id, string $uid): array
    {
        return ['minpin_action' => $action, 'id' => $id, 'uid' => $uid];
    }

    /** @param array<string, mixed> $query */
    private static function text(array $query, string $key): string
    {
        $value = $query[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }
}
