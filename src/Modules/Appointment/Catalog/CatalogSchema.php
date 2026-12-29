<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Catalog;

use MinPin\WordPress\Brand\Brand;

/**
 * The catalogue blocks and all their settings. A block "minpin/<kind>" and a shortcode
 * [minpin_<kind>] (dashes become underscores) take the same settings under the same names.
 */
final class CatalogSchema
{
    public const SERVICES   = 'services';
    public const CATEGORIES = 'service-categories';
    public const EMPLOYEES  = 'employees';
    public const LOCATIONS  = 'locations';
    public const CARD       = 'card';

    public const KINDS = [self::SERVICES, self::CATEGORIES, self::EMPLOYEES, self::LOCATIONS, self::CARD];

    public static function blockName(string $kind): string
    {
        return 'minpin/' . $kind;
    }

    public static function shortcode(string $kind): string
    {
        return 'minpin_' . str_replace('-', '_', $kind);
    }

    /** @return array{title: string, description: string, icon: string} */
    public static function about(string $kind): array
    {
        [$title, $description, $icon] = match ($kind) {
            self::SERVICES   => [/* translators: %s: name of the product. */ __('%s Services', 'minpin'), __('Your services with prices and a button to book.', 'minpin'), 'tag'],
            self::CATEGORIES => [/* translators: %s: name of the product. */ __('%s Service Categories', 'minpin'), __('Categories of services with a button to book.', 'minpin'), 'category'],
            self::EMPLOYEES  => [/* translators: %s: name of the product. */ __('%s Team', 'minpin'), __('Your staff with photos and a button to book.', 'minpin'), 'groups'],
            self::LOCATIONS  => [/* translators: %s: name of the product. */ __('%s Locations', 'minpin'), __('Your addresses and contacts with a button to book.', 'minpin'), 'location'],
            self::CARD       => [/* translators: %s: name of the product. */ __('%s Card', 'minpin'), __('One service or one employee with a button to book.', 'minpin'), 'id'],
        };

        return ['title' => sprintf($title, Brand::name()), 'description' => $description, 'icon' => $icon];
    }

    /** @return array<string, string> */
    public static function panels(): array
    {
        return [
            'choice'  => __('What to show', 'minpin'),
            'details' => __('On the card', 'minpin'),
            'look'    => __('Look', 'minpin'),
        ];
    }

    /** @return list<CatalogField> */
    public static function fields(string $kind): array
    {
        $image       = self::toggle('show_image', __('Picture', 'minpin'), true);
        $description = self::toggle('show_description', __('Description', 'minpin'), true);
        $price       = self::toggle('show_price', __('Price', 'minpin'), true);
        $duration    = self::toggle('show_duration', __('Duration', 'minpin'), true);
        $category    = self::toggle('show_category', __('Category', 'minpin'), false);
        $services    = self::toggle('show_services', __('List of services', 'minpin'), false);
        $contacts    = self::toggle(
            'show_contacts',
            __('Email and phone', 'minpin'),
            false,
            __('Shown only if “Show staff email and phone on the website” is on in Settings → Booking form.', 'minpin'),
        );
        $markup = self::toggle(
            'structured_data',
            __('Describe for search engines', 'minpin'),
            false,
            __('Adds schema.org data that visitors do not see. Turn it on in one block per page.', 'minpin'),
        );

        return match ($kind) {
            self::SERVICES => [
                self::records('services', __('Only these services', 'minpin'), 'services'),
                self::records('categories', __('Only these categories', 'minpin'), 'categories'),
                self::record('employee', __('Services of the employee', 'minpin'), 'employees'),
                ...self::order(['price' => __('Price', 'minpin'), 'duration' => __('Duration', 'minpin')]),
                $image, $description, $price, $duration, $category, ...self::button(), $markup, ...self::look(true),
            ],
            self::CATEGORIES => [
                self::records('categories', __('Only these categories', 'minpin'), 'categories'),
                ...self::order(),
                self::toggle('show_count', __('Number of services', 'minpin'), true),
                $services, ...self::button(), ...self::look(true),
            ],
            self::EMPLOYEES => [
                self::records('employees', __('Only these employees', 'minpin'), 'employees'),
                self::record('service', __('Who does the service', 'minpin'), 'services'),
                self::record('location', __('Who works at the location', 'minpin'), 'locations'),
                ...self::order(),
                $image, $description, $services, $contacts, ...self::button(), ...self::look(true),
            ],
            self::LOCATIONS => [
                self::records('locations', __('Only these locations', 'minpin'), 'locations'),
                ...self::order(),
                self::toggle('show_address', __('Address', 'minpin'), true),
                $description,
                self::toggle('show_contacts', __('Email and phone', 'minpin'), true),
                ...self::button(), $markup, ...self::look(true),
            ],
            self::CARD => [
                new CatalogField('show', CatalogField::SELECT, 'choice', __('Card of', 'minpin'), 'service', [
                    'service' => __('Service', 'minpin'), 'employee' => __('Employee', 'minpin'),
                ]),
                self::record('service', __('Service', 'minpin'), 'services', ['show' => ['service']]),
                self::record('employee', __('Employee', 'minpin'), 'employees', ['show' => ['employee']]),
                $image, $description,
                self::toggle('show_price', __('Price', 'minpin'), true, null, ['show' => ['service']]),
                self::toggle('show_duration', __('Duration', 'minpin'), true, null, ['show' => ['service']]),
                self::toggle('show_category', __('Category', 'minpin'), false, null, ['show' => ['service']]),
                self::toggle('show_services', __('List of services', 'minpin'), false, null, ['show' => ['employee']]),
                self::toggle('show_contacts', $contacts->label, false, $contacts->help, ['show' => ['employee']]),
                ...self::button(), ...self::look(false),
            ],
        };
    }

    /**
     * Every setting of the block, whatever it was given.
     *
     * @param array<string, mixed> $given
     * @return array<string, mixed>
     */
    public static function clean(string $kind, array $given): array
    {
        $clean = [];
        foreach (self::fields($kind) as $field) {
            $clean[$field->name] = array_key_exists($field->name, $given) ? $field->clean($given[$field->name]) : $field->default;
        }

        return $clean;
    }

    /** @param array<string, list<mixed>> $when */
    private static function toggle(string $name, string $label, bool $default, ?string $help = null, array $when = []): CatalogField
    {
        return new CatalogField($name, CatalogField::TOGGLE, 'details', $label, $default, help: $help, when: $when);
    }

    private static function records(string $name, string $label, string $source): CatalogField
    {
        return new CatalogField($name, CatalogField::RECORDS, 'choice', $label, [], source: $source, help: __('Nothing chosen: all of them.', 'minpin'));
    }

    /** @param array<string, list<mixed>> $when */
    private static function record(string $name, string $label, string $source, array $when = []): CatalogField
    {
        return new CatalogField($name, CatalogField::RECORD, 'choice', $label, 0, source: $source, when: $when);
    }

    /**
     * @param array<string, string> $more
     * @return list<CatalogField>
     */
    private static function order(array $more = []): array
    {
        return [
            new CatalogField('orderby', CatalogField::SELECT, 'choice', __('Order', 'minpin'), 'catalog', [
                'catalog' => __('As in the admin', 'minpin'), 'name' => __('By name', 'minpin'),
            ] + $more),
            new CatalogField('order', CatalogField::SELECT, 'choice', __('Direction', 'minpin'), 'asc', [
                'asc' => __('Ascending', 'minpin'), 'desc' => __('Descending', 'minpin'),
            ]),
            new CatalogField('limit', CatalogField::NUMBER, 'choice', __('How many at most', 'minpin'), 50, min: 1, max: 100),
        ];
    }

    /** @return list<CatalogField> */
    private static function button(): array
    {
        return [
            self::toggle('show_button', __('Button to book', 'minpin'), true),
            new CatalogField('button_text', CatalogField::TEXT, 'details', __('Text of the button', 'minpin'), '', when: ['show_button' => [true]]),
        ];
    }

    /** @return list<CatalogField> */
    private static function look(bool $isList): array
    {
        $fields = [
            new CatalogField('look', CatalogField::SELECT, 'look', __('Cards', 'minpin'), 'outline', [
                'outline' => __('With a border', 'minpin'), 'filled' => __('With a background', 'minpin'), 'plain' => __('Plain', 'minpin'),
            ]),
            new CatalogField('heading', CatalogField::SELECT, 'look', __('Heading level', 'minpin'), 'h3', [
                'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4',
            ]),
        ];
        if (!$isList) {
            return $fields;
        }

        return [
            new CatalogField('layout', CatalogField::SELECT, 'look', __('Layout', 'minpin'), 'grid', [
                'grid' => __('Grid', 'minpin'), 'list' => __('List', 'minpin'),
            ]),
            new CatalogField(
                'columns',
                CatalogField::NUMBER,
                'look',
                __('Columns', 'minpin'),
                3,
                min: 1,
                max: 4,
                help: __('Fewer on a narrow screen.', 'minpin'),
                when: ['layout' => ['grid']],
            ),
            ...$fields,
        ];
    }
}
