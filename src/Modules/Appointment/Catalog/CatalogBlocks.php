<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Catalog;

use MinPin\Modules\Appointment\Repositories\ServiceCategoryRepository;
use MinPin\WordPress\Brand\Brand;

/** Registers the catalogue blocks, the shortcodes with the same settings and the ready-made patterns. */
final class CatalogBlocks
{
    private const STYLE  = 'minpin-catalog';
    /** Of the core button block. */
    private const BUTTON = 'wp-block-button';
    private const EDITOR = 'minpin-catalog-editor';

    public function __construct(
        private readonly CatalogRenderer $renderer,
        private readonly BookingLink $link,
        private readonly ServiceCategoryRepository $categories,
    ) {
    }

    public function register(): void
    {
        wp_register_style(self::STYLE, plugins_url('assets/css/catalog.css', \MinPin\PLUGIN_FILE), [], \MinPin\VERSION);
        wp_register_script(
            self::EDITOR,
            plugins_url('assets/js/blocks/catalog/editor.js', \MinPin\PLUGIN_FILE),
            // The form's script brings the lists of services, employees and locations.
            ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'minpin-appointment-form-editor'],
            \MinPin\VERSION,
            true,
        );
        add_action('enqueue_block_editor_assets', function (): void {
            wp_add_inline_script(self::EDITOR, 'window.minpinCatalog = ' . (string) wp_json_encode($this->editorData(), JSON_HEX_TAG) . ';', 'before');
        });

        foreach (CatalogSchema::KINDS as $kind) {
            add_shortcode(CatalogSchema::shortcode($kind), fn (mixed $given): string => $this->shortcode($kind, is_array($given) ? $given : []));
            register_block_type(CatalogSchema::blockName($kind), CatalogSchema::about($kind) + [
                'api_version'           => 3,
                'category'              => 'minpin',
                'attributes'            => array_column(array_map(
                    static fn (CatalogField $field): array => ['name' => $field->name, 'attribute' => $field->attribute()],
                    CatalogSchema::fields($kind),
                ), 'attribute', 'name'),
                'supports'              => [
                    'html'       => false,
                    'align'      => ['wide', 'full'],
                    'color'      => ['link' => true],
                    'spacing'    => ['margin' => true, 'padding' => true],
                    'typography' => ['fontSize' => true],
                ],
                'style_handles'         => [self::BUTTON, self::STYLE],
                'editor_script_handles' => [self::EDITOR],
                'render_callback'       => fn (array $given): string => $this->block($kind, $given),
            ]);
        }
        $this->registerPatterns();
    }

    /** @param array<string, mixed> $given */
    private function block(string $kind, array $given): string
    {
        $out = $this->renderer->render($kind, $given);

        return $out === null
            ? ''
            : '<div ' . get_block_wrapper_attributes(array_filter(['class' => $out['classes'], 'style' => $out['style']])) . '>' . $out['html'] . '</div>';
    }

    /** @param array<string, mixed> $given */
    private function shortcode(string $kind, array $given): string
    {
        $out = $this->renderer->render($kind, $given);
        if ($out === null) {
            return '';
        }
        wp_enqueue_style(self::BUTTON);
        wp_enqueue_style(self::STYLE);
        $id    = (string) ($given['html_id'] ?? '');
        $class = trim($out['classes'] . ' ' . ($given['html_class'] ?? ''));

        return '<div' . ($id !== '' ? ' id="' . esc_attr($id) . '"' : '') . ' class="' . esc_attr($class) . '"'
            . ($out['style'] !== '' ? ' style="' . esc_attr($out['style']) . '"' : '') . '>' . $out['html'] . '</div>';
    }

    /** @return array<string, mixed> */
    private function editorData(): array
    {
        return [
            'blocks'     => array_map(
                static fn (string $kind): array => [
                    'name'   => CatalogSchema::blockName($kind),
                    'fields' => array_map(static fn (CatalogField $field): array => $field->toArray(), CatalogSchema::fields($kind)),
                ],
                CatalogSchema::KINDS,
            ),
            'panels'     => CatalogSchema::panels(),
            'categories' => array_map(
                static fn ($category): array => ['value' => (int) $category->id, 'label' => $category->name],
                $this->categories->findAll(),
            ),
            'hasPage'    => $this->link->chosenPage() !== '',
            'brand'      => Brand::name(),
            'texts'      => [
                'none'    => __('Not chosen', 'minpin'),
                /* translators: %s: id of a record that is gone or not published. */
                'missing' => __('#%s (not available)', 'minpin'),
                'empty'   => __('Nothing to show. Choose a published service or employee: a service needs an employee, and an employee needs a service.', 'minpin'),
                'noPage'  => __('To show the button to book, choose the page with the booking form in Settings → Booking form, or put the form on this page and save it.', 'minpin'),
            ],
        ];
    }

    private function registerPatterns(): void
    {
        register_block_pattern_category('minpin', ['label' => Brand::name()]);

        $title = static fn (string $text): string => '<!-- wp:heading --><h2 class="wp-block-heading">' . esc_html($text) . '</h2><!-- /wp:heading -->';
        $group = static fn (string $inside): string => '<!-- wp:group {"align":"wide","layout":{"type":"default"}} --><div class="wp-block-group alignwide">'
            . $inside . '</div><!-- /wp:group -->';
        $patterns = [
            'services' => [
                __('Our services', 'minpin'),
                $group($title(__('Our services', 'minpin')) . '<!-- wp:minpin/services /-->'),
            ],
            'team'     => [
                __('Team', 'minpin'),
                $group($title(__('Our team', 'minpin')) . '<!-- wp:minpin/employees {"show_services":true} /-->'),
            ],
            'contacts' => [
                __('Contacts and booking', 'minpin'),
                $group(
                    '<!-- wp:columns --><div class="wp-block-columns"><!-- wp:column {"width":"40%"} --><div class="wp-block-column" style="flex-basis:40%">'
                    . $title(__('Contacts', 'minpin')) . '<!-- wp:minpin/locations {"columns":1,"look":"plain"} /-->'
                    . '</div><!-- /wp:column --><!-- wp:column {"width":"60%"} --><div class="wp-block-column" style="flex-basis:60%">'
                    . $title(__('Book a visit', 'minpin')) . '<!-- wp:minpin/appointment-form /-->'
                    . '</div><!-- /wp:column --></div><!-- /wp:columns -->',
                ),
            ],
        ];
        foreach ($patterns as $name => [$label, $content]) {
            register_block_pattern('minpin/' . $name, ['title' => $label, 'categories' => ['minpin'], 'content' => $content]);
        }
    }
}
