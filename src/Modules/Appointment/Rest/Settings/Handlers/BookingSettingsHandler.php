<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Handlers;

use MinPin\Modules\Appointment\Rest\Settings\AbstractFieldGroupHandler;
use MinPin\Modules\Appointment\Rest\Settings\Fields\FieldOption;
use MinPin\Modules\Appointment\Rest\Settings\Fields\InvalidSetting;
use MinPin\Modules\Appointment\Rest\Settings\Fields\OptionFieldStorage;
use MinPin\Modules\Appointment\Rest\Settings\Fields\PaymentDeadlineField;
use MinPin\Modules\Appointment\Rest\Settings\Fields\ProtectionSection;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingField;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingSection;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingsGroupDescriptor;
use MinPin\Modules\Appointment\Rest\Settings\Fields\WpTimezoneStorage;

/**
 * "Booking" settings in the minpin_* options, plus the WordPress
 * site time zone and date/time formats.
 */
final class BookingSettingsHandler extends AbstractFieldGroupHandler
{
    /** Example working hours start used in the alignment hints: 9:15. */
    private const EXAMPLE_START_MINUTES = 9 * 60 + 15;

    private const RECEIVED_PAGE_OPTION = 'minpin_payment_success_page';

    public function groupId(): string
    {
        return 'booking';
    }

    public function describe(): SettingsGroupDescriptor
    {
        return new SettingsGroupDescriptor(
            'booking',
            _x('Booking', 'a section of the settings', 'minpin'),
            __('How bookings are confirmed, and how times and prices look.', 'minpin'),
            false,
            [
                new SettingSection(
                    'confirmation',
                    __('Confirming bookings', 'minpin'),
                    __('What happens after a customer books on your website.', 'minpin'),
                    [$this->confirmationModeField()],
                ),
                ...($this->env->hasOnlinePayment() || $this->isPaymentModeSaved() ? [$this->paymentDeadlineSection()] : []),
                new SettingSection(
                    'after_booking',
                    __('After booking', 'minpin'),
                    null,
                    [$this->receivedPageField()],
                ),
                new SettingSection(
                    'cancelling',
                    __('Online cancelling', 'minpin'),
                    null,
                    [
                        new SettingField(
                            key: 'user_can_cancel_booking',
                            type: 'toggle',
                            label: __('Customers can cancel online', 'minpin'),
                            storage: new OptionFieldStorage('minpin_user_can_cancel_booking'),
                            default: false,
                            help: __('Emails to customers get a Cancel booking button.', 'minpin'),
                        ),
                        new SettingField(
                            key: 'cancel_notice_hours',
                            type: 'number',
                            label: __('Stop online cancelling before the visit', 'minpin'),
                            storage: new OptionFieldStorage('minpin_cancel_notice_hours'),
                            default: 0,
                            help: __('For example, 24: later than a day before the visit customers have to contact you. Enter 0 to let them cancel until the visit starts.', 'minpin'),
                            min: 0,
                            max: 720,
                            unit: __('hours', 'minpin'),
                        ),
                        $this->cancelPageField(
                            'booking_cancellation_page',
                            __('Page to confirm cancelling', 'minpin'),
                            sprintf(
                                /* translators: %s: a shortcode. */
                                __('The cancel link in emails opens this page. Add the text %s to it to show the booking; the button to cancel is added by itself. Visitors can’t open the page any other way. Without a page, customers see a simple built-in one.', 'minpin'),
                                '[minpin_booking_details]',
                            ),
                        ),
                        $this->cancelPageField(
                            'booking_cancelled_page',
                            __('Page after cancelling', 'minpin'),
                            __('Customers come here once their booking is cancelled. Visitors can’t open the page any other way. Without a page, they see a short built-in message.', 'minpin'),
                        ),
                    ],
                ),
                new SettingSection(
                    'accounts',
                    __('Customer accounts', 'minpin'),
                    __('With an account, customers sign in on your site and see their bookings.', 'minpin'),
                    [
                        $this->accountCreationField(),
                        $this->accountPageField(),
                    ],
                ),
                new SettingSection(
                    'slots',
                    __('Time slots', 'minpin'),
                    __('How often customers see a free start time in the booking form.', 'minpin'),
                    [
                        $this->timeStepField(),
                        $this->timeStepAlignmentField(),
                    ],
                ),
                ProtectionSection::create(),
                new SettingSection(
                    'money',
                    __('Prices', 'minpin'),
                    __('Used for service prices, the booking form, emails and this admin.', 'minpin'),
                    [
                        $this->currencyField(),
                        $this->currencyPositionField(),
                        // A list, not free text: sanitize_text_field() would turn
                        // a space into nothing. Empty ("None") is allowed — PHP
                        // number_format, the admin, emails and the public form
                        // all print no separator then.
                        $this->separatorField(
                            'decimal_separator',
                            __('Decimal separator', 'minpin'),
                            '.',
                            [
                                '.' => __('Dot', 'minpin'),
                                ',' => __('Comma', 'minpin'),
                            ],
                        ),
                        $this->separatorField(
                            'thousand_separator',
                            __('Thousands separator', 'minpin'),
                            ',',
                            [
                                ','  => __('Comma', 'minpin'),
                                '.'  => __('Dot', 'minpin'),
                                ' '  => __('Space', 'minpin'),
                                "'"  => __('Apostrophe', 'minpin'),
                                ''   => __('None', 'minpin'),
                            ],
                        ),
                        new SettingField(
                            key: 'number_of_decimals',
                            type: 'number',
                            label: __('Digits after the decimal point', 'minpin'),
                            storage: new OptionFieldStorage('minpin_number_of_decimals'),
                            default: 2,
                            min: 0,
                            max: 4,
                        ),
                    ],
                ),
                new SettingSection(
                    'site',
                    __('Date and time', 'minpin'),
                    __('Booking times, opening hours and emails use these.', 'minpin'),
                    [
                        $this->timezoneField(),
                        $this->formatField(
                            'date_format',
                            __('Date format', 'minpin'),
                            'F j, Y',
                            $this->env->dateFormatPresets(),
                        ),
                        $this->formatField(
                            'time_format',
                            __('Time format', 'minpin'),
                            'g:i a',
                            $this->env->timeFormatPresets(),
                        ),
                    ],
                ),
            ],
        );
    }

    protected function validateField(SettingField $field, mixed $raw): mixed
    {
        // Any id WordPress accepts (ALL_WITH_BC), not only the listed ones.
        // Etc/GMT±N becomes the equal manual offset so it reads back equal.
        if ($field->key === 'timezone') {
            $value = is_string($raw) ? WpTimezoneStorage::normalize($raw) : null;

            return $value ?? new InvalidSetting(__('Choose a time zone from the list.', 'minpin'));
        }

        return parent::validateField($field, $raw);
    }

    protected function crossValidate(array $merged): array
    {
        // Reported on the decimal separator whichever of the two changed, like the screen does.
        if (($merged['decimal_separator'] ?? null) === ($merged['thousand_separator'] ?? null)) {
            return ['decimal_separator' => __('The decimal and thousands separators must be different.', 'minpin')];
        }
        if ((($merged['turnstile_site_key'] ?? '') === '') !== (($merged['turnstile_secret_key'] ?? '') === '')) {
            $missing = ($merged['turnstile_site_key'] ?? '') === '' ? 'turnstile_site_key' : 'turnstile_secret_key';

            return [$missing => __('Turnstile needs both keys.', 'minpin')];
        }

        return $this->cancelPageConflicts($merged);
    }

    /**
     * WordPress hides the pages of the cancel link from visitors, so none of them may have
     * another job. Pages already saved like that do not stand in the way of other settings.
     *
     * @param array<string, mixed> $merged
     * @return array<string, string>
     */
    private function cancelPageConflicts(array $merged): array
    {
        $taken  = [(int) ($merged['customer_account_page'] ?? 0), (int) ($merged['booking_received_page'] ?? 0)];
        $errors = [];
        foreach (['booking_cancellation_page', 'booking_cancelled_page'] as $key) {
            $page = (int) ($merged[$key] ?? 0);
            if ($page > 0 && in_array($page, $taken, true)) {
                $errors[$key] = __('This page is already used for something else. Choose another one.', 'minpin');
            }
            $taken[] = $page;
        }

        $changed = false;
        foreach ([
            'customer_account_page'     => 'minpin_customer_account_page',
            'booking_received_page'     => self::RECEIVED_PAGE_OPTION,
            'booking_cancellation_page' => 'minpin_booking_cancellation_page',
            'booking_cancelled_page'    => 'minpin_booking_cancelled_page',
        ] as $key => $option) {
            $changed = $changed || (int) ($merged[$key] ?? 0) !== (int) $this->options->get($option, 0);
        }

        return $changed ? $errors : [];
    }

    private function isPaymentModeSaved(): bool
    {
        return $this->options->get('minpin_confirmation_mode', 'auto') === 'payment';
    }

    /** Spec D15. Shown only where a booking can wait for its payment. */
    private function paymentDeadlineSection(): SettingSection
    {
        return new SettingSection('payment_deadline', __('Waiting for payment', 'minpin'), null, [
            PaymentDeadlineField::create(),
        ]);
    }

    private function confirmationModeField(): SettingField
    {
        $options = [
            new FieldOption(
                'auto',
                __('Confirm immediately', 'minpin'),
                __('The customer gets a “Booking confirmed” email right after booking. Good when any free time in your schedule works for you.', 'minpin'),
            ),
            new FieldOption(
                'manual',
                __('I confirm manually', 'minpin'),
                __('The customer gets a “Request received” email. You look at each booking and confirm it; then they get “Booking approved”.', 'minpin'),
            ),
        ];
        $warning = null;

        // Without a working online payment "after payment" cannot be chosen, only shown while it is saved.
        if ($this->env->hasOnlinePayment()) {
            $options[] = new FieldOption(
                'payment',
                __('Confirm after payment', 'minpin'),
                __('The customer pays online right after booking, and the payment confirms the booking. Free bookings are confirmed at once. A booking that is not paid in time is cancelled and its time is free again.', 'minpin'),
            );
        } elseif ($this->isPaymentModeSaved()) {
            $options[] = new FieldOption('payment', __('Confirm after payment', 'minpin'));
            $warning   = __('Online payment isn’t set up on your site, so no payment will ever confirm a booking: new website bookings wait for you. Choose one of the options above.', 'minpin');
        }

        return new SettingField(
            key: 'confirmation_mode',
            type: 'radio',
            label: __('Confirmation', 'minpin'),
            storage: new OptionFieldStorage('minpin_confirmation_mode'),
            default: 'auto',
            help: __('Decides which emails go out when a booking is made and whether the booking form asks for payment.', 'minpin'),
            options: $options,
            warning: $warning,
        );
    }

    private function accountCreationField(): SettingField
    {
        return new SettingField(
            key: 'customer_account_creation_mode',
            type: 'radio',
            label: __('Create accounts for customers', 'minpin'),
            storage: new OptionFieldStorage('minpin_customer_account_creation_mode'),
            default: 'account_creation_disabled',
            options: [
                new FieldOption(
                    'account_creation_disabled',
                    __('Don’t create accounts', 'minpin'),
                    __('Customers book without an account.', 'minpin'),
                ),
                new FieldOption(
                    'create_by_customer_request',
                    __('When the customer asks for it', 'minpin'),
                    __('The booking form gets a checkbox “Create an account for me”. It is off until the customer ticks it.', 'minpin'),
                ),
                new FieldOption(
                    'create_automatically',
                    __('For every new customer', 'minpin'),
                    __('After a booking on your site. Every new customer gets an email about the account, even without asking for one.', 'minpin'),
                ),
            ],
        );
    }

    private function accountPageField(): SettingField
    {
        return new SettingField(
            key: 'customer_account_page',
            type: 'select',
            label: __('Account page', 'minpin'),
            storage: new OptionFieldStorage('minpin_customer_account_page'),
            default: '0',
            help: sprintf(
                /* translators: %s: a shortcode. */
                __('Customers sign in and see their bookings here. The page needs the text %s. Without a page, emails link to your home page.', 'minpin'),
                '[minpin_customer_account]',
            ),
            options: $this->pageOptions('minpin_customer_account_page', __('No page', 'minpin')),
            searchable: true,
        );
    }

    private function receivedPageField(): SettingField
    {
        return new SettingField(
            key: 'booking_received_page',
            type: 'select',
            label: __('Page after booking', 'minpin'),
            storage: new OptionFieldStorage(self::RECEIVED_PAGE_OPTION),
            default: '0',
            help: sprintf(
                /* translators: %s: a shortcode. */
                __('Customers come here after booking or paying on your site. Add the text %s to the page to show their booking. Without a page, they stay in the booking form and see a short message there.', 'minpin'),
                '[minpin_reservation_received]',
            ),
            options: $this->pageOptions(self::RECEIVED_PAGE_OPTION, __('Stay in the booking form', 'minpin')),
            searchable: true,
        );
    }

    /** The chosen page is shown only to whoever comes by the link from an email. */
    private function cancelPageField(string $key, string $label, string $help): SettingField
    {
        $option = 'minpin_' . $key;
        // The home page and the blog must stay open.
        $busy = [(int) $this->options->get('page_on_front', 0), (int) $this->options->get('page_for_posts', 0)];

        return new SettingField(
            key: $key,
            type: 'select',
            label: $label,
            storage: new OptionFieldStorage($option),
            default: '0',
            help: $help,
            options: $this->pageOptions($option, __('Built-in page', 'minpin'), $busy),
            searchable: true,
            requiresSiteAdmin: true,
        );
    }

    private function timeStepField(): SettingField
    {
        return new SettingField(
            key: 'default_time_step',
            type: 'number',
            label: __('Show a free time every', 'minpin'),
            storage: new OptionFieldStorage('minpin_default_time_step'),
            default: 30,
            help: __('Services with their own step keep it.', 'minpin'),
            min: 1,
            max: 720,
            unit: __('min', 'minpin'),
        );
    }

    private function timeStepAlignmentField(): SettingField
    {
        $stepField = $this->timeStepField();
        $step      = (int) $stepField->storage->read($this->options, $stepField);
        $step      = max(1, $step);

        $start   = self::EXAMPLE_START_MINUTES;
        $onHour  = (int) (ceil($start / 60) * 60);

        return new SettingField(
            key: 'time_step_alignment',
            type: 'radio',
            label: __('Start of each free period', 'minpin'),
            storage: new OptionFieldStorage('minpin_time_step_alignment'),
            default: 'none',
            options: [
                new FieldOption(
                    'none',
                    __('Right away', 'minpin'),
                    sprintf(
                        /* translators: 1: example start time, 2: first slot, 3: second slot. */
                        __('Working hours from %1$s give %2$s, %3$s…', 'minpin'),
                        self::clock($start),
                        self::clock($start),
                        self::clock($start + $step),
                    ),
                ),
                new FieldOption(
                    'hour',
                    __('At the next full hour', 'minpin'),
                    sprintf(
                        /* translators: 1: example start time, 2: first slot, 3: second slot. */
                        __('Working hours from %1$s give %2$s, %3$s…', 'minpin'),
                        self::clock($start),
                        self::clock($onHour),
                        self::clock($onHour + $step),
                    ),
                ),
            ],
        );
    }

    private function currencyField(): SettingField
    {
        // The bundle labels read "US Dollar ($)"; the screen shows the name and
        // the symbol apart ("USD — US Dollar ($)", "Change the currency to Euro (€)?").
        $options = [];
        foreach ($this->env->currencies() as $code => $label) {
            $code   = (string) $code;
            $symbol = $this->env->currencySymbol($code);
            if ($symbol !== '') {
                // Only the exact trailing symbol, so "(2000–2016)" stays.
                $label = (string) preg_replace('/\s*\(' . preg_quote($symbol, '/') . '\)$/u', '', $label);
            }
            $options[] = new FieldOption($code, $label, $symbol !== '' ? $symbol : $code);
        }

        return new SettingField(
            key: 'currency',
            type: 'select',
            label: __('Currency', 'minpin'),
            storage: new OptionFieldStorage('minpin_currency'),
            default: 'EUR',
            options: $options,
            searchable: true,
            changeWarning: __('Service prices will show the new currency. Existing bookings keep the currency they were made in.', 'minpin'),
        );
    }

    private function currencyPositionField(): SettingField
    {
        $currencyField = $this->currencyField();
        $code          = (string) $currencyField->storage->read($this->options, $currencyField);
        $symbol        = $this->env->currencySymbol($code);
        $symbol        = $symbol !== '' ? $symbol : $code;

        $examples = [
            'before'            => $symbol . '99.99',
            'after'             => '99.99' . $symbol,
            'before_with_space' => $symbol . ' 99.99',
            'after_with_space'  => '99.99 ' . $symbol,
        ];

        $labels = [
            'before'            => __('Before the amount', 'minpin'),
            'after'             => __('After the amount', 'minpin'),
            'before_with_space' => __('Before, with a space', 'minpin'),
            'after_with_space'  => __('After, with a space', 'minpin'),
        ];

        // Values and their order stay the bundle's; only the words are ours.
        $options = [];
        foreach ($this->env->currencyPositions() as $value => $label) {
            $value     = (string) $value;
            $options[] = new FieldOption($value, $labels[$value] ?? $label, $examples[$value] ?? null);
        }

        return new SettingField(
            key: 'currency_position',
            type: 'select',
            label: __('Symbol position', 'minpin'),
            storage: new OptionFieldStorage('minpin_currency_position'),
            default: 'before',
            options: $options,
        );
    }

    /**
     * A money separator chosen from a list. A saved value that is not listed
     * (typed on the old settings page) stays choosable, shown in quotes.
     *
     * @param array<string, string> $choices value => label
     */
    private function separatorField(string $key, string $label, string $default, array $choices): SettingField
    {
        $option  = 'minpin_' . $key;
        $current = $this->options->get($option, $default);

        $options = [];
        foreach ($choices as $value => $choiceLabel) {
            $options[] = new FieldOption((string) $value, $choiceLabel);
        }
        if (is_scalar($current) && !array_key_exists((string) $current, $choices)) {
            $options[] = new FieldOption((string) $current, sprintf(
                /* translators: %s: a separator saved on the old settings page. */
                __('“%s”', 'minpin'),
                (string) $current,
            ));
        }

        return new SettingField(
            key: $key,
            type: 'select',
            label: $label,
            storage: new OptionFieldStorage($option),
            default: $default,
            options: $options,
        );
    }

    private function timezoneField(): SettingField
    {
        $storage = new WpTimezoneStorage();
        $zones   = array_map(self::zoneOption(...), timezone_identifiers_list());
        $offsets = WpTimezoneStorage::offsetOptions();

        $field   = $this->timezoneFieldWith($storage, [...$zones, ...$offsets]);
        $current = (string) $storage->read($this->options, $field);

        // An old id (US/Eastern) that is saved but no longer listed stays choosable.
        if (!in_array($current, $field->optionValues(), true)) {
            $field = $this->timezoneFieldWith($storage, [...$zones, self::zoneOption($current), ...$offsets]);
        }

        return $field;
    }

    /** @param list<FieldOption> $options */
    private function timezoneFieldWith(WpTimezoneStorage $storage, array $options): SettingField
    {
        return new SettingField(
            key: 'timezone',
            type: 'select',
            label: __('Time zone', 'minpin'),
            storage: $storage,
            default: 'UTC+0',
            options: $options,
            searchable: true,
            changeWarning: __('Working hours and free times are read in this time zone.', 'minpin'),
            scope: 'site',
        );
    }

    /** @param list<string> $presets */
    private function formatField(string $option, string $label, string $default, array $presets): SettingField
    {
        $storage = new OptionFieldStorage($option);
        $current = $this->options->get($option, $default);
        $current = is_string($current) && $current !== '' ? $current : $default;

        if (!in_array($current, $presets, true)) {
            $presets[] = $current;
        }

        $options = [];
        foreach ($presets as $format) {
            $options[] = new FieldOption($format, $this->env->formatNow($format), $format);
        }

        return new SettingField(
            key: $option,
            type: 'select',
            label: $label,
            storage: $storage,
            default: $default,
            options: $options,
            allowCustom: true,
            scope: 'site',
        );
    }

    private static function zoneOption(string $id): FieldOption
    {
        return new FieldOption($id, str_replace('_', ' ', $id), null, explode('/', $id, 2)[0]);
    }

    private static function clock(int $minutes): string
    {
        $minutes %= 24 * 60;

        return sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
