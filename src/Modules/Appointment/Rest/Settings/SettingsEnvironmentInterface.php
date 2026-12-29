<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings;

/**
 * Everything the settings handlers need from WordPress that is not an
 * option value. Kept behind an interface so handlers are unit-tested without
 * a WordPress install.
 */
interface SettingsEnvironmentInterface
{
    /** get_bloginfo('admin_email') */
    public function wpAdminEmail(): string;

    /** get_bloginfo('name') */
    public function siteName(): string;

    /** Whether the id is a picture of the Media Library that email apps can show (PNG, JPG, GIF, WebP). */
    public function isEmailLogoAttachment(int $id): bool;

    /** Address of a Media Library file, '' when there is none. */
    public function attachmentUrl(int $id): string;

    /** Whether a customer can pay online: a gateway is on and has its keys. */
    public function hasOnlinePayment(): bool;

    /** The public address of minpin/v1/webhooks/{gateway}. */
    public function webhookUrl(string $gatewayId): string;

    /** Whether visitors open the site on https. */
    public function isSecureSite(): bool;

    /** current_user_can('manage_options') */
    public function canManageSiteOptions(): bool;

    /** @return array<string, string> code => label, HTML entities decoded ('Euro (€)') */
    public function currencies(): array;

    /** @return array<string, string> code => name, in the language of the request */
    public function countries(): array;

    /** @return array<string, string> 'before' => 'Before', … */
    public function currencyPositions(): array;

    /** Decoded symbol, '' for an unknown code. */
    public function currencySymbol(string $code): string;

    /** @return list<string> apply_filters('date_formats', …) as on Settings > General */
    public function dateFormatPresets(): array;

    /** @return list<string> apply_filters('time_formats', …) as on Settings > General */
    public function timeFormatPresets(): array;

    /** date_i18n($format): the example shown next to a format option. */
    public function formatNow(string $format): string;

    /**
     * The booking form layouts of the site (minpin_form_presets), keyed by id.
     * description lists the steps: "4 steps: Choose Service → Date & Time → …".
     *
     * @return array<string, array{label: string, description: ?string}>
     */
    public function formPresets(): array;

    /**
     * The published pages of the site by title, and the saved one also when it is not published
     * (any more). description is the address of the page.
     *
     * @return array<int, array{label: string, description: ?string}> page id => page
     */
    public function pages(int $savedId): array;

    /**
     * Runs the callback in the language of the site: emails are sent in it,
     * while REST requests of the admin run in the language of the user.
     *
     * @template T
     * @param \Closure(): T $callback
     * @return T
     */
    public function inSiteLocale(\Closure $callback): mixed;
}
