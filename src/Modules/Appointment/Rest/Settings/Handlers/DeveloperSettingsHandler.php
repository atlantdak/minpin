<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Handlers;

use MinPin\Core\Security\TrustedProxies;
use MinPin\Modules\Appointment\Rest\Settings\AbstractFieldGroupHandler;
use MinPin\Modules\Appointment\Rest\Settings\Fields\OptionFieldStorage;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingField;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingSection;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingsGroupDescriptor;
use MinPin\WordPress\Admin\Standalone\AppAddress;
use MinPin\WordPress\Admin\Standalone\WordPressAccess;
use MinPin\WordPress\Audit\AuditLogCleanup;
use MinPin\WordPress\Brand\Brand;
use MinPin\WordPress\Uninstall\SiteDataEraser;

/**
 * "Developer" settings: technical options the owner rarely needs.
 *
 * trusted_proxies keeps its existing option (TrustedProxies::OPTION, read by
 * TrustedProxies on every client IP resolution).
 *
 * Erasing the data with the plugin (read by uninstall.php) is described only to a site
 * administrator: nobody else sees the setting or can send it.
 */
final class DeveloperSettingsHandler extends AbstractFieldGroupHandler
{
    /** IPv4/IPv6 CIDR notation. */
    public const CIDR_PATTERN = '/^(?:(?:\d{1,3}\.){3}\d{1,3}\/(?:\d|[12]\d|3[0-2])|(?:[0-9a-fA-F:]+)\/(?:\d|[1-9]\d|1[01]\d|12[0-8]))$/';

    public function groupId(): string
    {
        return 'developer';
    }

    public function describe(): SettingsGroupDescriptor
    {
        return new SettingsGroupDescriptor(
            'developer',
            __('Developer', 'minpin'),
            __('Technical settings. You can usually leave these alone.', 'minpin'),
            true,
            [
                new SettingSection('network', __('Network', 'minpin'), null, [
                    new SettingField(
                        key: 'trusted_proxies',
                        type: 'list',
                        label: __('Trusted proxies', 'minpin'),
                        storage: new OptionFieldStorage(TrustedProxies::OPTION),
                        default: [],
                        help: sprintf(/* translators: %s: name of the product. */ __('If your site sits behind Cloudflare, a load balancer or a hosting proxy, add their addresses here. %s then sees each visitor’s real address — it uses it to stop too many booking attempts from one visitor. Not sure? Leave the list empty — nothing breaks.', 'minpin'), Brand::name()),
                        maxItems: 50,
                        itemLabel: __('Add an address or range', 'minpin'),
                        itemPattern: self::CIDR_PATTERN,
                        placeholder: __('203.0.113.10 or 203.0.113.0/24', 'minpin'),
                    ),
                ]),
                ...($this->env->canManageSiteOptions() ? [$this->addressSection(), $this->auditSection(), $this->uninstallSection()] : []),
            ],
        );
    }

    private function addressSection(): SettingSection
    {
        $off = AppAddress::isEnabled()
            ? null
            /* translators: %s: name of a constant. */
            : sprintf(__('Switched off now by %s in wp-config.php: everybody works in WordPress.', 'minpin'), AppAddress::OFF_CONSTANT);

        return new SettingSection('address', sprintf(/* translators: %s: name of the product. */ __('Address of %s', 'minpin'), Brand::name()), null, [
            new SettingField(
                key: 'app_slug',
                type: 'text',
                label: __('Address', 'minpin'),
                storage: new OptionFieldStorage(AppAddress::SLUG_OPTION),
                default: AppAddress::DEFAULT_SLUG,
                /* translators: 1: name of the product, 2: web address. */
                help: sprintf(__('%1$s opens at %2$s, with its own sign-in page and without WordPress around it. Links with the old address keep working after a change.', 'minpin'), Brand::name(), AppAddress::url())
                    . (AppAddress::hasPath() ? '' : ' ' . __('The word you choose here is used once the site has permalinks (Settings → Permalinks in WordPress) and no page of its own at this address.', 'minpin')),
                maxLength: 40,
                allowEmpty: false,
                warning: $off,
                requiresSiteAdmin: true,
            ),
            new SettingField(
                key: 'keep_staff_out_of_wordpress',
                type: 'toggle',
                label: __('Keep staff out of WordPress', 'minpin'),
                storage: new OptionFieldStorage(WordPressAccess::OPTION),
                default: true,
                /* translators: %s: name of the product. */
                help: sprintf(__('People who only have %s roles work at the address above and can’t open the WordPress admin. Administrators and people with other WordPress roles, such as Editor, keep their access.', 'minpin'), Brand::name()),
                requiresSiteAdmin: true,
            ),
        ]);
    }

    protected function crossValidate(array $merged): array
    {
        $slug = $merged['app_slug'] ?? null;
        if (!is_string($slug) || $slug === $this->options->get(AppAddress::SLUG_OPTION, AppAddress::DEFAULT_SLUG)) {
            return [];
        }
        $problem = AppAddress::problemWith($slug);

        return $problem === null ? [] : ['app_slug' => $problem];
    }

    /** For a site administrator only, like the log itself: nobody else may shorten it. */
    private function auditSection(): SettingSection
    {
        return new SettingSection('audit', __('Audit log', 'minpin'), null, [
            new SettingField(
                key: 'audit_retention_days',
                type: 'number',
                label: __('Keep audit log records for', 'minpin'),
                storage: new OptionFieldStorage(AuditLogCleanup::OPTION),
                default: AuditLogCleanup::DEFAULT_DAYS,
                help: __('The audit log shows who changed what on this site. Older records are deleted once a day and can’t be restored.', 'minpin'),
                min: AuditLogCleanup::MIN_DAYS,
                max: AuditLogCleanup::MAX_DAYS,
                unit: __('days', 'minpin'),
                requiresSiteAdmin: true,
            ),
        ]);
    }

    private function uninstallSection(): SettingSection
    {
        return new SettingSection('uninstall', __('Deleting the plugin', 'minpin'), null, [
            new SettingField(
                key: 'erase_data_on_uninstall',
                type: 'toggle',
                label: sprintf(/* translators: %s: name of the product. */ __('Erase all %s data when the plugin is deleted', 'minpin'), Brand::name()),
                storage: new OptionFieldStorage(SiteDataEraser::OPTION),
                default: false,
                help: sprintf(/* translators: %s: name of the product. */ __('Deleting %1$s on the Plugins screen will then also erase everything it stores on this site: bookings, customers, payments, services, employees, schedules, coupons and settings. This can’t be undone, so make a backup first. While this is off, your data stays and is there again if you reinstall %1$s. Deactivating the plugin never erases anything.', 'minpin'), Brand::name()),
                warning: $this->options->get(SiteDataEraser::OPTION, false)
                    ? sprintf(/* translators: %s: name of the product. */ __('This is on: deleting the plugin will permanently erase all %s data on this site.', 'minpin'), Brand::name())
                    : null,
                requiresSiteAdmin: true,
            ),
        ]);
    }
}
