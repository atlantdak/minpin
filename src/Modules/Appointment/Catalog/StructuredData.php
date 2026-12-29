<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Catalog;

/** schema.org descriptions made only of what is filled in and shown to everyone. */
final class StructuredData
{
    /**
     * @param list<array<string, mixed>> $rows of CatalogQuery::services()
     */
    public static function services(array $rows, string $provider, string $currency): string
    {
        $items = [];
        foreach ($rows as $row) {
            $from = (float) $row['price_from'];
            $to   = (float) $row['price_to'];
            // Free and "no price set" look the same in the catalogue, so zero is not called a price.
            $offer = $from > 0 && $currency !== ''
                ? ['offers' => $from === $to
                    ? ['@type' => 'Offer', 'price' => self::amount($from), 'priceCurrency' => $currency]
                    : ['@type' => 'AggregateOffer', 'lowPrice' => self::amount($from), 'highPrice' => self::amount($to), 'priceCurrency' => $currency]]
                : [];
            $items[] = array_filter([
                '@type'       => 'Service',
                'name'        => self::text($row['title']),
                'description' => self::text($row['description'] ?? ''),
                'category'    => self::text($row['category_name'] ?? ''),
                'image'       => esc_url_raw((string) ($row['image_url'] ?? '')),
                'provider'    => $provider !== '' ? ['@type' => 'Organization', 'name' => $provider, 'url' => home_url('/')] : null,
            ]) + $offer;
        }

        return self::script($items);
    }

    /**
     * A business without an address is not described: search engines require it.
     *
     * @param list<array<string, mixed>> $rows of CatalogQuery::locations()
     */
    public static function locations(array $rows): string
    {
        $items = [];
        foreach ($rows as $row) {
            if (self::text($row['address']) === '') {
                continue;
            }
            $items[] = array_filter([
                '@type'       => 'LocalBusiness',
                'name'        => self::text($row['name']),
                'description' => self::text($row['info'] ?? ''),
                'telephone'   => self::text($row['phone']),
                'email'       => self::text($row['email']),
                'address'     => ['@type' => 'PostalAddress'] + array_filter([
                    'streetAddress'   => self::text($row['address']),
                    'addressLocality' => self::text($row['city']),
                    'postalCode'      => self::text($row['postcode']),
                    'addressCountry'  => self::text($row['country']),
                ]),
                'geo'         => $row['lat'] !== null && $row['lng'] !== null
                    ? ['@type' => 'GeoCoordinates', 'latitude' => (float) $row['lat'], 'longitude' => (float) $row['lng']]
                    : null,
            ]);
        }

        return self::script($items);
    }

    /** @param list<array<string, mixed>> $items */
    private static function script(array $items): string
    {
        if ($items === []) {
            return '';
        }

        return '<script type="application/ld+json">'
            . wp_json_encode(['@context' => 'https://schema.org', '@graph' => $items], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            . '</script>';
    }

    private static function text(mixed $value): string
    {
        return trim(wp_strip_all_tags((string) $value));
    }

    private static function amount(float $price): string
    {
        return number_format($price, 2, '.', '');
    }
}
