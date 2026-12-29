<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Catalog;

use MinPin\Modules\Appointment\SettingsAdapter;
use MinPin\WordPress\Format\PriceFormatter;

/**
 * The HTML of the catalogue, the same for the block and the shortcode. It is the same for every
 * visitor and holds no nonce, so a page cache may keep it.
 */
final class CatalogRenderer
{
    public function __construct(
        private readonly CatalogQuery $query,
        private readonly BookingLink $link,
        private readonly SettingsAdapter $settings,
    ) {
    }

    /**
     * @param array<string, mixed> $given settings of the block or the shortcode, not checked
     * @return array{html: string, classes: string, style: string}|null null when there is nothing to show
     */
    public function render(string $kind, array $given): ?array
    {
        $set = CatalogSchema::clean($kind, $given);
        [$cards, $after] = match ($kind) {
            CatalogSchema::SERVICES   => $this->services($set),
            CatalogSchema::CATEGORIES => $this->categories($set),
            CatalogSchema::EMPLOYEES  => $this->employees($set),
            CatalogSchema::LOCATIONS  => $this->locations($set),
            CatalogSchema::CARD       => $this->card($set),
        };
        if ($cards === []) {
            return null;
        }

        $layout = $set['layout'] ?? 'single';
        $html   = $kind === CatalogSchema::CARD
            ? '<div class="minpin-catalog__card">' . $cards[0] . '</div>'
            // The role comes back: without markers Safari does not call it a list.
            : '<ul class="minpin-catalog__list" role="list"><li class="minpin-catalog__card">'
                . implode('</li><li class="minpin-catalog__card">', $cards) . '</li></ul>';

        return [
            'html'    => $html . $after,
            'classes' => "minpin-catalog minpin-catalog--{$kind} minpin-catalog--{$layout} minpin-catalog--{$set['look']}",
            'style'   => $layout === 'grid' ? '--minpin-catalog-columns:' . $set['columns'] : '',
        ];
    }

    /**
     * @param array<string, mixed> $set
     * @return array{list<string>, string}
     */
    private function services(array $set): array
    {
        $rows  = $this->query->services(self::filter($set) + [
            'ids' => $set['services'], 'categories' => $set['categories'], 'employee' => $set['employee'],
        ]);
        $cards = array_map(fn (array $row): string => $this->serviceCard($row, $set, ['employee' => $set['employee']]), $rows);

        return [$cards, $set['structured_data']
            ? StructuredData::services($rows, html_entity_decode((string) get_bloginfo('name'), ENT_QUOTES), $this->settings->getCurrency())
            : ''];
    }

    /**
     * @param array<string, mixed> $set
     * @return array{list<string>, string}
     */
    private function categories(array $set): array
    {
        $rows     = $this->query->categories(self::filter($set) + ['ids' => $set['categories']]);
        $services = [];
        if ($set['show_services'] && $rows !== []) {
            foreach ($this->query->services(['categories' => array_map(static fn (array $row): int => (int) $row['id'], $rows)]) as $service) {
                $services[(int) $service['category_id']][] = (string) $service['title'];
            }
        }
        $cards = [];
        foreach ($rows as $row) {
            $id    = (int) $row['id'];
            $count = (int) $row['services'];
            $meta  = $set['show_count']
                /* translators: %d: number of services in the category. */
                ? [esc_html(sprintf(_n('%d service', '%d services', $count, 'minpin'), $count))]
                : [];
            $cards[] = self::body(
                self::heading($row['name'], $set) . self::meta($meta) . self::names($services[$id] ?? []),
                $this->button($row['name'], $set, ['category' => $id]),
            );
        }

        return [$cards, ''];
    }

    /**
     * @param array<string, mixed> $set
     * @return array{list<string>, string}
     */
    private function employees(array $set): array
    {
        return [$this->employeeCards(
            self::filter($set) + ['ids' => $set['employees'], 'service' => $set['service'], 'location' => $set['location']],
            $set,
            ['service' => $set['service'], 'location' => $set['location']],
        ), ''];
    }

    /**
     * @param array<string, mixed> $set
     * @return array{list<string>, string}
     */
    private function locations(array $set): array
    {
        $rows  = $this->query->locations(self::filter($set) + ['ids' => $set['locations']]);
        $cards = [];
        foreach ($rows as $row) {
            $address = $set['show_address']
                ? implode(', ', array_filter([$row['address'], trim($row['postcode'] . ' ' . $row['city'])], static fn (?string $part): bool => trim((string) $part) !== ''))
                : '';
            $cards[] = self::body(
                self::heading($row['name'], $set)
                . ($address !== '' ? '<p class="minpin-catalog__address">' . nl2br(esc_html($address)) . '</p>' : '')
                . ($set['show_contacts'] ? self::contacts($row) : '')
                . self::description($row['info'], $set),
                $this->button($row['name'], $set, ['location' => (int) $row['id']]),
            );
        }

        return [$cards, $set['structured_data'] ? StructuredData::locations($rows) : ''];
    }

    /**
     * @param array<string, mixed> $set
     * @return array{list<string>, string}
     */
    private function card(array $set): array
    {
        $id = $set[$set['show']];
        if ($id === 0) {
            return [[], ''];
        }
        if ($set['show'] === 'employee') {
            return [$this->employeeCards(['ids' => [$id]], $set, []), ''];
        }

        return [array_map(fn (array $row): string => $this->serviceCard($row, $set, []), $this->query->services(['ids' => [$id]])), ''];
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $set
     * @param array<string, int>   $choice what the block already narrows the catalogue to
     */
    private function serviceCard(array $row, array $set, array $choice): string
    {
        $meta = [];
        if ($set['show_category'] && (string) $row['category_name'] !== '') {
            $meta[] = esc_html((string) $row['category_name']);
        }
        if ($set['show_duration'] && (int) $row['duration_from'] > 0) {
            $meta[] = esc_html(self::duration((int) $row['duration_from'], (int) $row['duration_to']));
        }
        if ($set['show_price']) {
            $meta[] = '<strong class="minpin-catalog__price">' . self::price((float) $row['price_from'], (float) $row['price_to']) . '</strong>';
        }

        return self::picture($row['image_url'] ?? null, $set) . self::body(
            self::heading($row['title'], $set) . self::meta($meta) . self::description($row['description'], $set),
            $this->button($row['title'], $set, $choice + ['service' => (int) $row['id']]),
        );
    }

    /**
     * @param array<string, mixed> $filter
     * @param array<string, mixed> $set
     * @param array<string, int>   $choice
     * @return list<string>
     */
    private function employeeCards(array $filter, array $set, array $choice): array
    {
        $contacts = $set['show_contacts'] && $this->settings->showsEmployeeContacts();
        $rows     = $this->query->employees($filter, $contacts);
        $services = $set['show_services'] ? $this->query->serviceNames(array_map(static fn (array $row): int => (int) $row['id'], $rows)) : [];
        $pictured = array_filter(array_column($rows, 'avatar_url')) !== [];
        $cards    = [];
        foreach ($rows as $row) {
            $id      = (int) $row['id'];
            $cards[] = self::picture($row['avatar_url'], $set, $pictured ? (string) $row['name'] : '') . self::body(
                self::heading($row['name'], $set)
                . self::description($row['bio'], $set)
                . self::names($services[$id] ?? [])
                . ($contacts ? self::contacts($row) : ''),
                $this->button($row['name'], $set, $choice + ['employee' => $id]),
            );
        }

        return $cards;
    }

    /**
     * @param array<string, mixed> $set
     * @param array<string, int>   $choice
     */
    private function button(string $name, array $set, array $choice): string
    {
        $url = $set['show_button'] ? $this->link->to($choice) : '';
        if ($url === '') {
            return '';
        }
        $text = $set['button_text'] !== '' ? $set['button_text'] : __('Book now', 'minpin');

        // Classes of the core button block: themes style it by them.
        return '<div class="minpin-catalog__action wp-block-button"><a class="minpin-catalog__button wp-block-button__link wp-element-button" data-minpin-book href="' . esc_url($url)
            . '" aria-label="' . esc_attr("{$text}: {$name}") . '">' . esc_html($text) . '</a></div>';
    }

    private static function body(string $content, string $button): string
    {
        return '<div class="minpin-catalog__body"><div class="minpin-catalog__content">' . $content . '</div>' . $button . '</div>';
    }

    /** @param array<string, mixed> $set */
    private static function heading(string $name, array $set): string
    {
        return "<{$set['heading']} class=\"minpin-catalog__name\">" . esc_html($name) . "</{$set['heading']}>";
    }

    /** @param list<string> $parts HTML */
    private static function meta(array $parts): string
    {
        return $parts !== [] ? '<p class="minpin-catalog__meta"><span>' . implode('</span> <span>', $parts) . '</span></p>' : '';
    }

    /** @param array<string, mixed> $set */
    private static function description(?string $text, array $set): string
    {
        $text = $set['show_description'] ? trim((string) $text) : '';

        return $text !== '' ? '<div class="minpin-catalog__text">' . wpautop(esc_html($text)) . '</div>' : '';
    }

    /** @param list<string> $names */
    private static function names(array $names): string
    {
        return $names !== []
            ? '<ul class="minpin-catalog__services"><li>' . implode('</li><li>', array_map('esc_html', $names)) . '</li></ul>'
            : '';
    }

    /** @param array<string, mixed> $row */
    private static function contacts(array $row): string
    {
        $phone = trim((string) $row['phone']);
        $email = (string) sanitize_email((string) $row['email']);
        $links = [];
        if ($phone !== '') {
            $links[] = '<a href="' . esc_url('tel:' . preg_replace('/[^\d+]/', '', $phone), ['tel']) . '">' . esc_html($phone) . '</a>';
        }
        if ($email !== '') {
            $links[] = '<a href="' . esc_url('mailto:' . $email, ['mailto']) . '">' . esc_html($email) . '</a>';
        }

        return $links !== [] ? '<p class="minpin-catalog__contacts">' . implode('<br>', $links) . '</p>' : '';
    }

    /**
     * The name is next to the picture, so the picture itself is not described.
     *
     * @param array<string, mixed> $set
     * @param string               $instead whose first letter stands for a missing photo; '' → nothing does
     */
    private static function picture(?string $url, array $set, string $instead = ''): string
    {
        $url = $set['show_image'] ? esc_url((string) $url) : '';
        if ($url !== '') {
            return '<div class="minpin-catalog__picture"><img src="' . $url . '" alt="" loading="lazy" decoding="async"></div>';
        }

        return $set['show_image'] && $instead !== ''
            ? '<div class="minpin-catalog__picture" aria-hidden="true"><span>' . esc_html(mb_strtoupper(mb_substr(trim($instead), 0, 1))) . '</span></div>'
            : '';
    }

    private static function price(float $from, float $to): string
    {
        if ($to <= 0.0) {
            return esc_html__('Free', 'minpin');
        }
        $price = PriceFormatter::html($from);

        return $from < $to
            /* translators: %s: the lowest price. */
            ? sprintf(esc_html_x('from %s', 'Lowest price', 'minpin'), $price)
            : $price;
    }

    private static function duration(int $from, int $to): string
    {
        return $from < $to
            /* translators: 1: the shortest duration, 2: the longest one, in minutes. */
            ? sprintf(__('%1$d–%2$d min', 'minpin'), $from, $to)
            /* translators: %d: minutes. */
            : sprintf(__('%d min', 'minpin'), $from);
    }

    /**
     * @param array<string, mixed> $set
     * @return array{orderby: string, order: string, limit: int}
     */
    private static function filter(array $set): array
    {
        return ['orderby' => $set['orderby'], 'order' => $set['order'], 'limit' => $set['limit']];
    }
}
