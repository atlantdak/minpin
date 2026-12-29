<?php

declare(strict_types=1);

namespace MinPin\WordPress\Addons;

use MinPin\Core\Addons\Addon;

/** Settings → Add-ons: the planned add-ons and those that declared themselves, with the state of each. */
final class AddonList
{
    /** @return array<string, array{name: string, description: string, points: list<string>}> id => add-on; its folder is "minpin-" and the id with dashes */
    public static function catalog(): array
    {
        return [
            'checkout_fields' => [
                'name'        => __('Checkout Fields', 'minpin'),
                'description' => __('Ask what you need to know before the visit.', 'minpin'),
                'points'      => [
                    __('Text, choices, checkboxes, dates, files and photos', 'minpin'),
                    __('Questions for all services or only for some', 'minpin'),
                    __('Answers in the booking and in emails', 'minpin'),
                ],
            ],
            'invoices' => [
                'name'        => __('Invoices', 'minpin'),
                'description' => __('PDF invoices for bookings, without a separate program.', 'minpin'),
                'points'      => [
                    __('By hand, on confirmation or after the payment', 'minpin'),
                    __('In emails to customers and by a link', 'minpin'),
                    __('Your logo, numbering and tax details', 'minpin'),
                ],
            ],
            'twilio_sms' => [
                'name'        => __('SMS with Twilio', 'minpin'),
                'description' => __('Text messages that remind customers to come.', 'minpin'),
                'points'      => [
                    __('Confirmations, reminders and cancellations', 'minpin'),
                    __('Messages to employees too', 'minpin'),
                    __('Consent and STOP are taken care of', 'minpin'),
                ],
            ],
            'google_analytics' => [
                'name'        => __('Booking tracking for Google Analytics', 'minpin'),
                'description' => __('See where visitors leave the booking form.', 'minpin'),
                'points'      => [
                    __('Every step of the form and the value of bookings', 'minpin'),
                    __('Works with Tag Manager or your own Google tag', 'minpin'),
                    __('Waits for the consent of the visitor', 'minpin'),
                ],
            ],
            'woocommerce' => [
                'name'        => __('Checkout for WooCommerce', 'minpin'),
                'description' => __('Take payments the way your store already does.', 'minpin'),
                'points'      => [
                    __('Any online payment method of your store', 'minpin'),
                    __('Deposits and full payments', 'minpin'),
                    __('The order and the booking keep in step', 'minpin'),
                ],
            ],
            'video_conferencing' => [
                'name'        => __('Video Conferencing', 'minpin'),
                'description' => __('A video meeting for every online visit, made for you.', 'minpin'),
                'points'      => [
                    __('Zoom or Google Meet', 'minpin'),
                    __('The link in emails and on the page of the booking', 'minpin'),
                    __('The meeting follows the booking when it moves', 'minpin'),
                ],
            ],
            'square_payments' => [
                'name'        => __('Payments with Square', 'minpin'),
                'description' => __('Card payments through Square, right in the booking form.', 'minpin'),
                'points'      => [
                    __('Customers do not leave your website', 'minpin'),
                    __('Deposits and refunds', 'minpin'),
                    __('Gift cards of Square', 'minpin'),
                ],
            ],
            'monobank' => [
                'name'        => __('Payments with monobank', 'minpin'),
                'description' => __('Payments in hryvnia through plata by mono.', 'minpin'),
                'points'      => [
                    __('Card, Apple Pay and Google Pay', 'minpin'),
                    __('Money on hold until the visit', 'minpin'),
                    __('Deposits and refunds', 'minpin'),
                ],
            ],
        ];
    }

    /**
     * The plugin of an add-on on this site.
     *
     * @param array<string, Addon> $declared AddonRegistry::all()
     * @param array<string, array<string, mixed>> $plugins get_plugins()
     */
    public static function plugin(string $id, array $declared, array $plugins): ?string
    {
        $file = $declared[$id]->plugin ?? self::files($plugins)['minpin-' . str_replace('_', '-', $id)] ?? null;

        return $file !== null && isset($plugins[$file]) ? $file : null;
    }

    /**
     * @param array<string, array<string, mixed>> $plugins
     * @return array<string, string> folder => file
     */
    private static function files(array $plugins): array
    {
        $files = [];
        foreach (array_keys($plugins) as $file) {
            $files[dirname($file)] = $file;
        }

        return $files;
    }

    /**
     * @param array<string, Addon> $declared AddonRegistry::all()
     * @param array<string, array<string, mixed>> $plugins get_plugins()
     * @param \Closure(string): bool $isActive is_plugin_active()
     * @param AddonShop|null $shop null: licenses are not for this user
     * @return list<array{id: string, name: string, description: string, points: list<string>, status: string, version: ?string, requires: ?string, settings_url: ?string, plugins_url: ?string, license: ?array{state: string, expires: ?string, bundle: bool, manage_url: string}, buy_url: ?string, price: ?float, latest: ?string, latest_requires: ?string}>
     */
    public static function build(array $declared, array $plugins, \Closure $isActive, ?AddonShop $shop = null): array
    {
        $files = self::files($plugins);

        $catalog = self::catalog();
        $known   = $catalog + ($shop?->newer() ?? []);
        $hidden  = $shop?->hidden() ?? [];
        $rows    = [];
        foreach (array_keys($known + $declared) as $id) {
            $addon  = $declared[$id] ?? null;
            $file   = $addon->plugin ?? $files['minpin-' . str_replace('_', '-', $id)] ?? null;
            $header = $plugins[$file] ?? [];
            $status = match (true) {
                $file === null    => 'planned',
                $addon !== null   => $addon->isCompatible() ? 'active' : 'incompatible',
                // Switched on and silent: made for some other MinPin.
                $isActive($file)  => 'incompatible',
                default           => 'inactive',
            };
            if ($file === null && in_array($id, $hidden, true)) {
                continue;
            }
            $version = $addon->version ?? (isset($header['Version']) ? (string) $header['Version'] : null);
            $latest  = $shop?->latest($id) ?? ['version' => null, 'requires' => null];
            $isNewer = $latest['version'] !== null && ($version === null || version_compare($latest['version'], $version, '>'));
            $rows[]  = [
                'id'           => $id,
                'name'         => $known[$id]['name'] ?? $addon->name ?? '',
                'description'  => $known[$id]['description'] ?? wp_strip_all_tags((string) ($header['Description'] ?? '')),
                'points'       => $catalog[$id]['points'] ?? [],
                'status'       => $status,
                'version'      => $version,
                'requires'     => $addon?->requires,
                'settings_url' => $status === 'active' ? $addon?->settingsUrl : null,
                // Found there by the name in the header of the plugin, which is not translated.
                'plugins_url'  => $file === null ? null : admin_url('plugins.php?plugin_status=all&s=' . rawurlencode((string) ($header['Name'] ?? ''))),
                'license'      => $shop === null ? null : $addon?->license(),
                'buy_url'      => $shop?->link($id),
                'price'        => $shop?->price($id),
                // A version newer than the one on the site, or the one to buy; and the MinPin it needs when this one is too old.
                'latest'          => $isNewer ? $latest['version'] : null,
                'latest_requires' => $isNewer && $latest['requires'] !== null && version_compare(\MinPin\VERSION, $latest['requires'], '<') ? $latest['requires'] : null,
            ];
        }
        // Those on the site come first; the order stays otherwise.
        usort($rows, static fn (array $a, array $b): int => ($a['status'] === 'planned') <=> ($b['status'] === 'planned'));

        return $rows;
    }
}
