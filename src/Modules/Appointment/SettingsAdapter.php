<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment;

use MinPin\Modules\Appointment\Enums\ConfirmationMode;
use MinPin\WordPress\Reference\Currencies;

class SettingsAdapter
{
    public function getTimeStep(): int
    {
        return (int) $this->getOption('minpin_default_time_step', 30);
    }

    public function getTimeStepAlignment(): string
    {
        return (string) $this->getOption('minpin_time_step_alignment', 'none');
    }

    public function getConfirmationMode(): ConfirmationMode
    {
        $value = (string) $this->getOption('minpin_confirmation_mode', 'auto');
        return ConfirmationMode::tryFrom($value) ?? ConfirmationMode::Auto;
    }

    /** How long an unpaid online booking holds its time: 5…1440 minutes, 60 by default. */
    public function getPendingPaymentMinutes(): int
    {
        $minutes = (int) $this->getOption('minpin_pending_payment_time', 60);

        return $minutes >= 5 && $minutes <= 1440 ? $minutes : 60;
    }

    /** The gateway offered first in the booking form; '' — the first active one. */
    public function getDefaultPaymentMethod(): string
    {
        $id = $this->getOption('minpin_default_payment_method', '');

        return is_string($id) ? $id : '';
    }

    /** Future visits not paid or approved yet: one customer, 0 for any number. */
    public function getOpenVisitsPerCustomer(): int
    {
        return max(0, (int) $this->getOption('minpin_open_visits_per_customer', 10));
    }

    /** The same from one network address, which a family or an office shares. */
    public function getOpenVisitsPerAddress(): int
    {
        return max(0, (int) $this->getOption('minpin_open_visits_per_address', 30));
    }

    public function isMultibookingEnabled(): bool
    {
        return (bool) $this->getOption('minpin_allow_multibooking', false);
    }

    public function isCouponsEnabled(): bool
    {
        return (bool) $this->getOption('minpin_allow_coupons', false);
    }

    public function isUserCanCancelBooking(): bool
    {
        return (bool) $this->getOption('minpin_user_can_cancel_booking', false);
    }

    /** Hours before the visit when online cancelling ends; 0 → when the visit starts. */
    public function getCancelNoticeHours(): int
    {
        return max(0, (int) $this->getOption('minpin_cancel_notice_hours', 0));
    }

    public function getCancellationPageId(): int
    {
        return (int) $this->getOption('minpin_booking_cancellation_page', 0);
    }

    public function getCancelledPageId(): int
    {
        return (int) $this->getOption('minpin_booking_cancelled_page', 0);
    }

    /** The page of [minpin_reservation_received]. */
    public function getReceivedPageId(): int
    {
        return (int) $this->getOption('minpin_payment_success_page', 0);
    }

    public function getTermsPageId(): int
    {
        return (int) $this->getOption('minpin_terms_page_id_for_acceptance', 0);
    }

    /** The page with the booking form, where the buttons of the catalogue blocks lead. */
    public function getBookingPageId(): int
    {
        return (int) $this->getOption('minpin_booking_page', 0);
    }

    /** Without it no block or shortcode can print the email and phone of the staff. */
    public function showsEmployeeContacts(): bool
    {
        return (bool) $this->getOption('minpin_show_employee_contacts', false);
    }

    public function getCustomerAccountCreationMode(): string
    {
        return (string) $this->getOption('minpin_customer_account_creation_mode', 'account_creation_disabled');
    }

    public function getCustomerAccountPageId(): int
    {
        return (int) $this->getOption('minpin_customer_account_page', 0);
    }

    public function getCurrency(): string
    {
        return (string) $this->getOption('minpin_currency', 'EUR');
    }

    /**
     * The display symbol of the configured currency (e.g. EUR → €); the ISO code when the
     * currency has none, so the value is never empty.
     */
    public function getCurrencySymbol(): string
    {
        $code   = $this->getCurrency();
        $symbol = Currencies::shared()->symbol($code);

        // Symbols are HTML-encoded (e.g. '&#36;', '&euro;'); JSON and JS need the real glyph.
        return $symbol !== '' ? \html_entity_decode($symbol, \ENT_QUOTES | \ENT_HTML5, 'UTF-8') : $code;
    }

    public function getCurrencyPosition(): string
    {
        return (string) $this->getOption('minpin_currency_position', 'before');
    }

    public function getDecimalSeparator(): string
    {
        return (string) $this->getOption('minpin_decimal_separator', '.');
    }

    public function getThousandSeparator(): string
    {
        return (string) $this->getOption('minpin_thousand_separator', ',');
    }

    public function getDecimalsCount(): int
    {
        return (int) $this->getOption('minpin_number_of_decimals', 2);
    }

    public function getCountry(): string
    {
        return (string) $this->getOption('minpin_country', '');
    }

    /** Off until the owner or a fresh install (Plugin::activateSite) turns it on. */
    public function isPhoneRequired(): bool
    {
        return (bool) $this->getOption('minpin_phone_required', false);
    }

    public function showsEndTime(): bool
    {
        return (bool) $this->getOption('minpin_form_show_end_time', false);
    }

    protected function getOption(string $key, mixed $default): mixed
    {
        if (function_exists('get_option')) {
            return get_option($key, $default);
        }
        return $default;
    }
}
