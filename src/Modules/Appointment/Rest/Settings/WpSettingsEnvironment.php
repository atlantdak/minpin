<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings;

use MinPin\Core\Payments\PublicGatewayPolicy;
use MinPin\Modules\Appointment\FormLayout\FormLayoutDefaults;
use MinPin\Modules\Appointment\Entities\FormPreset;
use MinPin\Modules\Appointment\Repositories\FormPresetRepository;
use MinPin\Plugin;
use MinPin\WordPress\Reference\Countries;
use MinPin\WordPress\Reference\Currencies;

/**
 * Lazy: nothing is touched until a method is called, so the REST controller
 * can be built without WordPress.
 */
final class WpSettingsEnvironment implements SettingsEnvironmentInterface
{
    /** Email apps do not show SVG. */
    private const LOGO_MIME_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    public function __construct(private readonly ?FormPresetRepository $presets = null)
    {
    }

    public function wpAdminEmail(): string
    {
        return (string) get_bloginfo('admin_email');
    }

    public function siteName(): string
    {
        return wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
    }

    public function isEmailLogoAttachment(int $id): bool
    {
        return $id > 0
            && wp_attachment_is_image($id)
            && in_array(get_post_mime_type($id), self::LOGO_MIME_TYPES, true);
    }

    public function attachmentUrl(int $id): string
    {
        return $id > 0 ? (string) wp_get_attachment_url($id) : '';
    }

    public function hasOnlinePayment(): bool
    {
        return (new PublicGatewayPolicy(Plugin::instance()->gateways(), (string) get_option('minpin_currency', 'EUR')))->hasAny();
    }

    public function webhookUrl(string $gatewayId): string
    {
        return rest_url('minpin/v1/webhooks/' . $gatewayId);
    }

    public function isSecureSite(): bool
    {
        return str_starts_with(home_url(), 'https://');
    }

    public function canManageSiteOptions(): bool
    {
        return current_user_can('manage_options');
    }

    public function currencies(): array
    {
        return self::decodeMap(Currencies::shared()->all());
    }

    public function countries(): array
    {
        return self::decodeMap(Countries::shared()->all());
    }

    public function currencyPositions(): array
    {
        return self::decodeMap(Currencies::shared()->positions());
    }

    public function currencySymbol(string $code): string
    {
        return self::decode(Currencies::shared()->symbol($code));
    }

    // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.WP.I18n.TextDomainMismatch -- The same lists, hooks and translations as on the General settings screen of WordPress.
    public function dateFormatPresets(): array
    {
        return self::formatList(apply_filters(
            'date_formats',
            [__('F j, Y', 'default'), 'j F Y', 'Y-m-d', 'm/d/Y', 'd/m/Y', 'd.m.Y'],
        ));
    }

    public function timeFormatPresets(): array
    {
        return self::formatList(apply_filters('time_formats', [__('g:i a', 'default'), 'g:i A', 'H:i']));
    }
    // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.WP.I18n.TextDomainMismatch

    public function formatNow(string $format): string
    {
        return (string) date_i18n($format);
    }

    public function formPresets(): array
    {
        if ($this->presets === null) {
            return [];
        }

        $out = [];
        foreach ($this->presets->findAll() as $preset) {
            if (!$preset instanceof FormPreset || $preset->getId() === null) {
                continue;
            }
            $out[(string) $preset->getId()] = [
                'label'       => $preset->getTitle(),
                'description' => self::presetSteps(FormLayoutDefaults::translateTitles($preset->getConfig())),
            ];
        }

        return $out;
    }

    public function pages(int $savedId): array
    {
        $pages = get_posts([
            'post_type'              => 'page',
            'post_status'            => 'publish',
            'numberposts'            => -1,
            'orderby'                => 'title',
            'order'                  => 'ASC',
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);

        $out = [];
        foreach ($pages as $page) {
            $out[(int) $page->ID] = self::pageOption($page, '/' . get_page_uri($page));
        }
        $saved = $savedId > 0 && !isset($out[$savedId]) ? get_post($savedId) : null;
        if ($saved instanceof \WP_Post) {
            $out[$savedId] = self::pageOption(
                $saved,
                $saved->post_status === 'private' ? __('Private page', 'minpin') : __('Not published', 'minpin'),
            );
        }

        return $out;
    }

    /** @return array{label: string, description: string} */
    private static function pageOption(\WP_Post $page, string $description): array
    {
        $title = trim(self::decode($page->post_title));

        return ['label' => $title !== '' ? $title : __('(no title)', 'minpin'), 'description' => $description];
    }

    public function inSiteLocale(\Closure $callback): mixed
    {
        $switched = switch_to_locale(get_locale());
        try {
            return $callback();
        } finally {
            if ($switched) {
                restore_previous_locale();
            }
        }
    }

    /**
     * "4 steps: Choose Service → Date & Time → Your Details → Confirm & Pay", null without steps.
     *
     * @param array<mixed, mixed> $config
     */
    private static function presetSteps(array $config): ?string
    {
        $titles = [];
        foreach ((array) ($config['steps'] ?? []) as $step) {
            $title = is_array($step) ? ($step['title'] ?? null) : null;
            if (is_string($title) && trim($title) !== '') {
                $titles[] = trim($title);
            }
        }
        if ($titles === []) {
            return null;
        }

        $count = count($titles);

        return sprintf(
            /* translators: 1: number of steps, 2: step titles joined with arrows. */
            _n('%1$d step: %2$s', '%1$d steps: %2$s', $count, 'minpin'),
            $count,
            implode(' → ', $titles),
        );
    }

    /**
     * @param array<mixed, mixed> $map
     * @return array<string, string>
     */
    private static function decodeMap(array $map): array
    {
        $out = [];
        foreach ($map as $key => $label) {
            $out[(string) $key] = self::decode((string) $label);
        }

        return $out;
    }

    private static function decode(string $text): string
    {
        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** @return list<string> */
    private static function formatList(mixed $formats): array
    {
        if (!is_array($formats)) {
            return [];
        }

        return array_values(array_unique(array_map(
            'strval',
            array_filter($formats, static fn ($f): bool => is_string($f) && $f !== ''),
        )));
    }
}
