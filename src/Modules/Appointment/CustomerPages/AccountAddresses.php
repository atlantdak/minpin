<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerPages;

use MinPin\WordPress\Admin\Standalone\AppAddress;

/**
 * The addresses of the customer account: /page/, /page/bookings/ and /page/booking/<id>/. The last
 * two exist for the top-level page chosen in the settings; on another page, or without permalinks,
 * the same names go as URL parameters.
 */
final class AccountAddresses
{
    private const BOOKINGS   = 'minpin_bookings';
    private const BOOKING    = 'minpin_booking';
    private const BOOKING_ID = 'minpin_booking_id';

    /** Shows "wrong password" above our own login form. */
    public const LOGIN_FAILED = 'minpin_login_failed';

    /** @param \Closure(): int $pageId the page of the settings; 0 = none */
    public function __construct(private readonly \Closure $pageId)
    {
    }

    public function register(): void
    {
        add_filter('query_vars', static fn (array $vars): array => [...$vars, self::BOOKINGS, self::BOOKING, self::BOOKING_ID]);
        add_action('init', function (): void {
            foreach ($this->rules() as $pattern => $query) {
                add_rewrite_rule($pattern, $query, 'top');
            }
        });
        // After every plugin has added its own rules.
        add_action('wp_loaded', $this->saveNewRules(...));
        add_action('wp_login_failed', $this->returnAfterFailedLogin(...));
    }

    /** @return array<string, string> */
    public function rules(): array
    {
        $page = $this->page();
        if ($page === null || $page->post_parent !== 0 || $page->post_name === '') {
            return [];
        }
        $slug = preg_quote($page->post_name);

        return [
            "^({$slug})/bookings/?$"      => 'index.php?pagename=$matches[1]&' . self::BOOKINGS . '=1',
            "^({$slug})/booking/(\d+)/?$" => 'index.php?pagename=$matches[1]&' . self::BOOKING . '=1&' . self::BOOKING_ID . '=$matches[2]',
        ];
    }

    /** @return 'account'|'bookings'|'booking' */
    public function view(): string
    {
        return match (true) {
            $this->number(self::BOOKINGS) > 0 => 'bookings',
            $this->number(self::BOOKING) > 0  => 'booking',
            default                           => 'account',
        };
    }

    public function bookingId(): int
    {
        return $this->number(self::BOOKING_ID);
    }

    /** @param 'upcoming'|'past' $list */
    public function listPage(string $list): int
    {
        return $this->number("minpin_{$list}_page");
    }

    public function account(): string
    {
        return (string) get_permalink();
    }

    public function bookings(int $upcomingPage = 1, int $pastPage = 1): string
    {
        $pages = array_filter(
            ['minpin_upcoming_page' => $upcomingPage, 'minpin_past_page' => $pastPage],
            static fn (int $page): bool => $page > 1,
        );
        $url = $this->hasOwnAddresses()
            ? trailingslashit($this->account()) . user_trailingslashit('bookings')
            : add_query_arg([self::BOOKINGS => 1], $this->account());

        return $pages === [] ? $url : add_query_arg($pages, $url);
    }

    public function booking(int $id): string
    {
        return $this->hasOwnAddresses()
            ? trailingslashit($this->account()) . 'booking/' . user_trailingslashit((string) $id)
            : add_query_arg([self::BOOKING => 1, self::BOOKING_ID => $id], $this->account());
    }

    private function hasOwnAddresses(): bool
    {
        $page = $this->page();

        return $page !== null
            && $page->ID === (int) get_the_ID()
            && $page->post_parent === 0
            && get_option('permalink_structure')
            // A plugin of languages may add its parameter to the permalink.
            && !str_contains($this->account(), '?');
    }

    private function page(): ?\WP_Post
    {
        $id = ($this->pageId)();

        return $id > 0 ? get_post($id) : null;
    }

    private function saveNewRules(): void
    {
        $saved = get_option('rewrite_rules');
        // Empty rules are built by WordPress itself.
        if (get_option('permalink_structure') && is_array($saved) && array_diff_key($this->rules(), $saved) !== []) {
            flush_rewrite_rules(false);
        }
    }

    /** wp-login.php would leave the customer on the login screen of the administrator. */
    private function returnAfterFailedLogin(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification -- Reads which page this is, changes nothing.
        if (AppAddress::match(esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'] ?? '')), $_GET) !== null) {
            // With the account on the front page every address of the site starts like it.
            return;
        }
        $from = wp_get_referer();
        $page = $this->page();
        $home = $page !== null ? (string) get_permalink($page) : '';
        if ($from === false || $home === '' || !str_starts_with($from, $home)) {
            return;
        }

        wp_safe_redirect(add_query_arg([self::LOGIN_FAILED => 1], $home));
        exit;
    }

    private function number(string $name): int
    {
        $value = get_query_var($name);
        if ($value === '') {
            // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- A page number to show: a number below.
            $value = $_GET[$name] ?? 0;
        }

        return is_scalar($value) ? absint($value) : 0;
    }
}
