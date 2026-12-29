<?php

declare(strict_types=1);

namespace MinPin\WordPress\Addons;

/**
 * Where the add-ons are bought and for how much: docs/addons/shop.md. The website answers through
 * AddonFeed; these addresses are for when it does not. An empty address is not shown.
 */
final class AddonShop
{
    private const LINKS = [
        // All add-ons together.
        'bundle'             => '',
        // Where customers find their keys, files and renewals.
        'account'            => '',
        'checkout_fields'    => '',
        'google_analytics'   => '',
        'invoices'           => '',
        'monobank'           => '',
        'square_payments'    => '',
        'twilio_sms'         => '',
        'video_conferencing' => '',
        'woocommerce'        => '',
    ];

    /** @param array<string, string> $links */
    public function __construct(private readonly array $links = self::LINKS, private readonly AddonFeed $feed = new AddonFeed())
    {
    }

    /** Asks the website, on the wish of a person only. */
    public function refresh(): bool
    {
        return $this->feed->refresh();
    }

    public function isKnown(): bool
    {
        return $this->feed->isKept();
    }

    public function link(string $name): ?string
    {
        $feed = $this->feed->read();
        $own  = $this->links[$name] ?? '';

        return match ($name) {
            'bundle'  => $feed['bundle_url'],
            'account' => $feed['account_url'],
            default   => $feed['addons'][$name]['url'] ?? null,
        } ?? (str_starts_with($own, 'https://') ? $own : null);
    }

    /** For a year; null: not known, so it is not shown. */
    public function price(string $name): ?float
    {
        $feed = $this->feed->read();

        return $name === 'bundle' ? $feed['bundle_price'] : $feed['addons'][$name]['price'] ?? null;
    }

    public function currency(): string
    {
        return $this->feed->read()['currency'];
    }

    /** @return array{version: ?string, requires: ?string} the newest one there is, and the MinPin it needs */
    public function latest(string $id): array
    {
        $entry = $this->feed->read()['addons'][$id] ?? [];

        return ['version' => $entry['version'] ?? null, 'requires' => $entry['requires'] ?? null];
    }

    /** @return list<string> no longer offered: shown only where they are installed */
    public function hidden(): array
    {
        return array_keys(array_filter($this->feed->read()['addons'], static fn (array $entry): bool => $entry['hidden']));
    }

    /** @return array<string, array{name: string, description: string}> made after this version of MinPin */
    public function newer(): array
    {
        $new = [];
        foreach ($this->feed->read()['addons'] as $id => $entry) {
            if ($entry['name'] !== null && $entry['url'] !== null) {
                $new[$id] = ['name' => $entry['name'], 'description' => $entry['description'] ?? ''];
            }
        }

        return $new;
    }
}
