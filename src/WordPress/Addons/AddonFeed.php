<?php

declare(strict_types=1);

namespace MinPin\WordPress\Addons;

/**
 * What the shop says about the add-ons now: versions, prices, new names. A file on the website of the
 * product (docs/addons/shop.md), asked only when an administrator presses the button in Settings → Add-ons
 * (rule 7 of the WordPress.org directory: no request without consent) and kept for half a day.
 * Without an answer the screen works from what the plugin knows.
 *
 * @phpstan-type Entry array{version: ?string, requires: ?string, price: ?float, url: ?string, name: ?string, description: ?string, hidden: bool}
 */
final class AddonFeed
{
    private const URL = 'https://minpin.kishkin.dev/wp-json/wpminpin/v1/addons';

    public const KEPT = 'minpin_addon_feed';

    private const MAX_BYTES = 65536;

    private const NOTHING = ['addons' => [], 'bundle_price' => null, 'bundle_url' => null, 'account_url' => null, 'currency' => 'USD'];

    public function __construct(private readonly string $url = self::URL)
    {
    }

    /** @return array{addons: array<string, Entry>, bundle_price: ?float, bundle_url: ?string, account_url: ?string, currency: string} what was asked before; asks nobody */
    public function read(): array
    {
        return $this->kept() ?? self::NOTHING;
    }

    public function isKept(): bool
    {
        return $this->kept() !== null;
    }

    /** Only on the wish of a person. False: no usable answer, and what was known stays. */
    public function refresh(): bool
    {
        $feed = str_starts_with($this->url, 'https://') ? $this->ask() : null;
        if ($feed === null) {
            return false;
        }
        set_transient(self::KEPT, ['from' => $this->from(), 'feed' => $feed], 12 * HOUR_IN_SECONDS);

        return true;
    }

    /** @return array{addons: array<string, Entry>, bundle_price: ?float, bundle_url: ?string, account_url: ?string, currency: string}|null */
    private function kept(): ?array
    {
        $kept = get_transient(self::KEPT);

        return is_array($kept) && ($kept['from'] ?? '') === $this->from() && is_array($kept['feed'] ?? null) ? $kept['feed'] : null;
    }

    private function from(): string
    {
        return $this->url . ' ' . \MinPin\VERSION;
    }

    /** @return array{addons: array<string, Entry>, bundle_price: ?float, bundle_url: ?string, account_url: ?string, currency: string}|null null: no usable answer */
    private function ask(): ?array
    {
        $response = wp_safe_remote_get($this->url, [
            'timeout'             => 5,
            'redirection'         => 0,
            'limit_response_size' => self::MAX_BYTES,
            // WordPress would put the address of the site here.
            'user-agent'          => 'MinPin/' . \MinPin\VERSION,
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data) || !is_array($data['addons'] ?? null)) {
            return null;
        }
        $addons = [];
        foreach ($data['addons'] as $id => $entry) {
            if (is_array($entry) && preg_match('/^[a-z][a-z0-9_]{0,59}$/D', (string) $id) === 1) {
                $addons[(string) $id] = [
                    'version'     => self::version($entry['version'] ?? null),
                    'requires'    => self::version($entry['requires'] ?? null),
                    'price'       => self::price($entry['price'] ?? null),
                    'url'         => $this->link($entry['url'] ?? null),
                    'name'        => self::text($entry['name'] ?? null, 80),
                    'description' => self::text($entry['description'] ?? null, 300),
                    'hidden'      => ($entry['hidden'] ?? false) === true,
                ];
            }
        }
        $currency = $data['currency'] ?? null;

        return [
            'addons'       => $addons,
            'bundle_price' => self::price($data['bundle']['price'] ?? null),
            'bundle_url'   => $this->link($data['bundle']['url'] ?? null),
            'account_url'  => $this->link($data['account'] ?? null),
            'currency'     => is_string($currency) && preg_match('/^[A-Z]{3}$/D', $currency) === 1 ? $currency : 'USD',
        ];
    }

    /** Only pages of the same website: a changed file cannot lead people elsewhere. */
    private function link(mixed $url): ?string
    {
        if (!is_string($url) || strlen($url) > 500 || preg_match('#^https://[^\s"\'<>\\\\@]+$#D', $url) !== 1) {
            return null;
        }

        return wp_parse_url($url, PHP_URL_HOST) === wp_parse_url($this->url, PHP_URL_HOST) ? $url : null;
    }

    private static function version(mixed $version): ?string
    {
        return is_string($version) && preg_match('/^\d+(\.\d+){1,3}$/D', $version) === 1 ? $version : null;
    }

    private static function price(mixed $price): ?float
    {
        return (is_int($price) || is_float($price)) && $price > 0 && $price < 100000 ? (float) $price : null;
    }

    private static function text(mixed $text, int $length): ?string
    {
        $clean = is_string($text) ? mb_substr(trim(wp_strip_all_tags($text)), 0, $length) : '';

        return $clean !== '' ? $clean : null;
    }
}
