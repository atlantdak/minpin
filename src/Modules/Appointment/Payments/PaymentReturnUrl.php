<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Payments;

/**
 * Where a customer comes back to after paying on another page: the page with the booking form.
 *
 * The browser names the page, and only a page of this site is taken, without its other parameters.
 * The address goes to a payment service, so the key of the booking (its uid) is not in it: only the
 * number of the payment, by which the form finds the uid it has kept in the browser.
 */
final class PaymentReturnUrl
{
    /** Read by components/PaymentReturn.jsx. */
    public const PARAM = 'minpin_payment';

    /** What WordPress needs to find a page without permalinks, and its language. */
    private const KEPT = ['p', 'page_id', 'pagename', 'post_type', 'lang'];

    /** @return ?string null when the page is not of this site */
    public static function build(string $page, int $paymentId): ?string
    {
        $home = wp_parse_url(home_url('/'));
        $url  = strlen($page) <= 2000 && preg_match('/[\x00-\x20\x7f\\\\]/', $page) !== 1 ? wp_parse_url($page) : false;
        if (
            !is_array($home) || !is_array($url)
            || !in_array($url['scheme'] ?? '', ['http', 'https'], true)
            || strtolower($url['host'] ?? '') !== strtolower($home['host'] ?? '')
            || ($url['port'] ?? null) !== ($home['port'] ?? null)
            || isset($url['user']) || isset($url['pass'])
            || !str_starts_with($url['path'] ?? '/', $home['path'] ?? '/')
        ) {
            return null;
        }

        parse_str($url['query'] ?? '', $query);
        $kept = array_filter(array_intersect_key($query, array_flip(self::KEPT)), is_string(...));

        return $url['scheme'] . '://' . $url['host'] . (isset($url['port']) ? ':' . $url['port'] : '') . ($url['path'] ?? '/')
            . '?' . http_build_query($kept + [self::PARAM => $paymentId]);
    }
}
