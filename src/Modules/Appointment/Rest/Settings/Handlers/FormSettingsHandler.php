<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Handlers;

use MinPin\Core\Identity\CallingCode;
use MinPin\Modules\Appointment\Rest\Settings\AbstractFieldGroupHandler;
use MinPin\Modules\Appointment\Rest\Settings\Fields\FieldOption;
use MinPin\Modules\Appointment\Rest\Settings\Fields\OptionFieldStorage;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingField;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingSection;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingsGroupDescriptor;

/**
 * "Booking form" settings: what customers see in the public booking form.
 *
 * allow_coupons lives here, not in "Booking" as spec D15 has it: the only
 * thing it does is hide the coupon field in the form (PrefillReconciler).
 *
 * default_form_preset_id is the layout FormPresetRepository::findDefault()
 * gives the form block and shortcode when a page does not pick one.
 */
final class FormSettingsHandler extends AbstractFieldGroupHandler
{
    private const PRESET_OPTION = 'minpin_default_form_preset_id';

    public function groupId(): string
    {
        return 'form';
    }

    public function describe(): SettingsGroupDescriptor
    {
        $sections = [
            new SettingSection('services', __('Services', 'minpin'), null, [
                new SettingField(
                    key: 'allow_multibooking',
                    type: 'toggle',
                    label: __('Let customers book several services at once', 'minpin'),
                    storage: new OptionFieldStorage('minpin_allow_multibooking'),
                    default: false,
                    help: __('Customers can add up to 10 services to one booking, each with its own time, and pay for them together.', 'minpin'),
                ),
            ]),
            new SettingSection('time', __('Time', 'minpin'), __('Times look the way “Date and time” is set in the booking settings.', 'minpin'), [
                new SettingField(
                    key: 'form_show_end_time',
                    type: 'toggle',
                    label: __('Show when the visit ends', 'minpin'),
                    storage: new OptionFieldStorage('minpin_form_show_end_time'),
                    default: false,
                    help: __('Customers see “10:00 – 11:00” instead of “10:00”.', 'minpin'),
                ),
            ]),
            new SettingSection('details', __('Customer details', 'minpin'), null, [
                new SettingField(
                    key: 'phone_required',
                    type: 'toggle',
                    label: __('Ask for a phone number', 'minpin'),
                    storage: new OptionFieldStorage('minpin_phone_required'),
                    default: false,
                    help: __('Customers cannot book without a phone number. When this is off, they may leave it empty.', 'minpin'),
                ),
                $this->countryField(),
                $this->termsPageField(),
            ]),
            new SettingSection('form', __('Coupons', 'minpin'), null, [
                new SettingField(
                    key: 'allow_coupons',
                    type: 'toggle',
                    label: __('Let customers enter a coupon code', 'minpin'),
                    storage: new OptionFieldStorage('minpin_allow_coupons'),
                    default: false,
                    help: __('Adds a “Coupon code” field to the “Your details” step of the booking form.', 'minpin'),
                ),
            ]),
        ];

        $sections[] = new SettingSection(
            'website',
            __('Services and team on your website', 'minpin'),
            __('For the blocks and shortcodes that show services, staff and locations.', 'minpin'),
            [
                $this->bookingPageField(),
                new SettingField(
                    key: 'show_employee_contacts',
                    type: 'toggle',
                    label: __('Show staff email and phone on the website', 'minpin'),
                    storage: new OptionFieldStorage('minpin_show_employee_contacts'),
                    default: false,
                    help: __('Only in the blocks where “Email and phone” is turned on. When this is off, no page shows them.', 'minpin'),
                ),
            ],
        );

        // A select needs options: with no layout to choose there is no card.
        $presetField = $this->defaultPresetField();
        if ($presetField !== null) {
            $sections[] = new SettingSection(
                'layout',
                __('Form layout', 'minpin'),
                __('The booking form block and shortcode use this layout unless a page picks another one.', 'minpin'),
                [$presetField],
            );
        }

        return new SettingsGroupDescriptor(
            'form',
            __('Booking form', 'minpin'),
            __('What the booking form on your website offers.', 'minpin'),
            false,
            $sections,
        );
    }

    private function countryField(): SettingField
    {
        $current = $this->options->get('minpin_country', '');
        $options = [new FieldOption('', __('No country', 'minpin'))];
        foreach ($this->env->countries() as $code => $name) {
            $prefix = CallingCode::of((string) $code);
            if ($prefix !== '' || $code === $current) {
                $options[] = new FieldOption((string) $code, $name, $prefix !== '' ? $prefix : null);
            }
        }

        return new SettingField(
            key: 'country',
            type: 'select',
            label: __('Default country for phone numbers', 'minpin'),
            storage: new OptionFieldStorage('minpin_country'),
            default: '',
            help: __('This country is chosen in the phone field from the start. Customers from elsewhere can pick their own.', 'minpin'),
            options: $options,
            searchable: true,
        );
    }

    private function termsPageField(): SettingField
    {
        return new SettingField(
            key: 'terms_page_id_for_acceptance',
            type: 'select',
            label: __('Terms page', 'minpin'),
            storage: new OptionFieldStorage('minpin_terms_page_id_for_acceptance'),
            default: '0',
            help: __('Customers must tick that they accept this page before they can book. The page has to be published: a draft or a private page is not asked about.', 'minpin'),
            options: $this->pageOptions('minpin_terms_page_id_for_acceptance', __('Don’t ask', 'minpin')),
            searchable: true,
        );
    }

    private function bookingPageField(): SettingField
    {
        // Visitors open these pages only by a link from an email.
        $closed = [
            (int) $this->options->get('minpin_booking_cancellation_page', 0),
            (int) $this->options->get('minpin_booking_cancelled_page', 0),
        ];

        return new SettingField(
            key: 'booking_page',
            type: 'select',
            label: __('Page with the booking form', 'minpin'),
            storage: new OptionFieldStorage('minpin_booking_page'),
            default: '0',
            help: __('The “Book now” buttons open this page with the service, employee or location already chosen. Without a page, the buttons are shown only next to the form itself.', 'minpin'),
            options: $this->pageOptions('minpin_booking_page', __('No page', 'minpin'), $closed),
            searchable: true,
        );
    }

    private function defaultPresetField(): ?SettingField
    {
        $options = [];
        foreach ($this->env->formPresets() as $id => $preset) {
            $options[] = new FieldOption((string) $id, $preset['label'], $preset['description']);
        }

        if ($options === []) {
            return null;
        }

        $current = $this->options->get(self::PRESET_OPTION, '');
        $current = is_scalar($current) ? (string) $current : '';

        if ($current === '' || $current === '0') {
            // Never saved (or saved as 0): nothing is actually pinned —
            // findDefault() falls back to the first preset. Show that truth
            // with an explicit option instead of silently pre-selecting a
            // real preset as if it were already the saved choice, which
            // would make picking that same preset look like no change at all.
            array_unshift($options, new FieldOption('', __('Built-in layout', 'minpin')));
        } elseif (
            ctype_digit($current)
            && (int) $current > 0
            && !in_array($current, array_map(static fn (FieldOption $o): string => $o->value, $options), true)
        ) {
            // A saved id whose layout is gone stays choosable, so the screen
            // shows what is stored instead of silently picking another layout.
            $options[] = new FieldOption($current, sprintf(
                /* translators: %s: id of a form layout that no longer exists. */
                __('Preset #%s', 'minpin'),
                $current,
            ));
        }

        return new SettingField(
            key: 'default_form_preset_id',
            type: 'select',
            label: __('Form used on your website', 'minpin'),
            // Stored as a string id; findDefault() casts it to int.
            storage: new OptionFieldStorage(self::PRESET_OPTION),
            default: '',
            help: null,
            options: $options,
        );
    }
}
