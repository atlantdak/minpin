<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Setup;

use MinPin\WordPress\Brand\Brand;
use MinPin\WordPress\Rest\CapChecker;
use WP_Error;

/**
 * The same setup for agents that use the Abilities API of WordPress (6.9 and newer):
 * minpin/setup-plan checks a file and changes nothing, minpin/setup-apply creates what is in it.
 */
final class SetupAbilities
{
    private const CATEGORY = 'minpin';

    /** @param \Closure(): SiteSetup $setup */
    public function __construct(
        private readonly CapChecker $capChecker,
        private readonly string $capability,
        private readonly \Closure $setup,
    ) {
    }

    /** Older WordPress never runs these hooks. */
    public function register(): void
    {
        add_action('wp_abilities_api_categories_init', [$this, 'registerCategory']);
        add_action('wp_abilities_api_init', [$this, 'registerAbilities']);
    }

    public function registerCategory(): void
    {
        if (function_exists('wp_register_ability_category')) {
            wp_register_ability_category(self::CATEGORY, [
                'label'       => Brand::name(),
                'description' => __('Online booking: services, employees and hours.', 'minpin'),
            ]);
        }
    }

    public function registerAbilities(): void
    {
        if (!function_exists('wp_register_ability')) {
            return;
        }
        $input = json_decode(SetupDocs::schema(), true);
        unset($input['$schema']);
        $texts  = ['type' => 'array', 'items' => ['type' => 'string']];
        $common = [
            'category'            => self::CATEGORY,
            'input_schema'        => $input,
            'output_schema'       => [
                'type'       => 'object',
                'properties' => [
                    'ok'     => ['type' => 'boolean'],
                    'errors' => $texts,
                    'items'  => [
                        'type'  => 'array',
                        'items' => [
                            'type'       => 'object',
                            'properties' => array_fill_keys(['kind', 'name', 'details', 'note'], ['type' => 'string']) + [
                                'action' => ['type' => 'string', 'enum' => ['create', 'keep']],
                            ],
                        ],
                    ],
                    'notes'  => $texts,
                    'create' => ['type' => 'integer'],
                ],
            ],
            'permission_callback' => fn (): bool => $this->capChecker->can($this->capability),
        ];
        wp_register_ability('minpin/setup-plan', $common + [
            'label'            => __('Check a booking setup file', 'minpin'),
            'description'      => __('Checks services, employees and hours and says what would be created and what is on the site already. Changes nothing.', 'minpin'),
            'execute_callback' => fn (mixed $file = null): array => ($this->setup)()->plan($file),
            'meta'             => ['show_in_rest' => true, 'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true]],
        ]);
        wp_register_ability('minpin/setup-apply', $common + [
            'label'            => __('Set up booking from a file', 'minpin'),
            'description'      => __('Creates the services, employees and hours that are not on the site yet. Existing records are not changed.', 'minpin'),
            'execute_callback' => fn (mixed $file = null): array|WP_Error => ($this->setup)()->apply($file),
            'meta'             => ['show_in_rest' => true, 'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true]],
        ]);
    }
}
