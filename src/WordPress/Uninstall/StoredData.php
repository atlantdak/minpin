<?php

declare(strict_types=1);

namespace MinPin\WordPress\Uninstall;

use MinPin\Core\Capabilities\CapabilitiesManager;
use MinPin\Core\Capabilities\SeededRoles;
use MinPin\Core\Database\DatabaseRequirements;
use MinPin\Core\Security\TrustedProxies;
use MinPin\Modules\Appointment\GoogleCalendar\CalendarCron;
use MinPin\Modules\Appointment\GoogleCalendar\EventText;
use MinPin\Modules\Appointment\GoogleCalendar\GoogleClient;
use MinPin\Modules\Appointment\Payments\Methods\PaymentMethods;
use MinPin\Modules\Appointment\Payments\UnpaidBookingExpiry;
use MinPin\Modules\Appointment\Rest\Payments\WebhookController;
use MinPin\WordPress\Admin\Standalone\AppAddress;
use MinPin\WordPress\Admin\Standalone\WordPressAccess;
use MinPin\WordPress\Audit\AuditLogCleanup;
use MinPin\WordPress\Addons\AddonFeed;
use MinPin\WordPress\BotCheck\Turnstile;
use MinPin\WordPress\Maintenance\ExpiredRowsCleanup;
use MinPin\WordPress\Emails\Design\EmailDesignOption;
use MinPin\WordPress\Emails\CustomNotifications;
use MinPin\WordPress\Emails\EmailOptions;

/**
 * Exact names of what MinPin stores outside its own tables. Never a pattern: MinPin add-ons and
 * other plugins may use the minpin_ prefix too. StoredDataTest compares the lists with the code.
 */
final class StoredData
{
    public const CRON_HOOKS = [
        'minpin_send_reminders_cron', 'minpin_customer_account_cron',
        UnpaidBookingExpiry::HOOK, AuditLogCleanup::HOOK, ExpiredRowsCleanup::HOOK, CalendarCron::HOOK,
    ];

    /** Shared by every site of a network. */
    public const USER_META = ['minpin_user_preferences', 'minpin_activity_state'];

    private const SETTINGS = [
        // Booking
        'minpin_default_time_step', 'minpin_time_step_alignment', 'minpin_confirmation_mode',
        'minpin_terms_page_id_for_acceptance', 'minpin_allow_multibooking', 'minpin_allow_coupons',
        'minpin_user_can_cancel_booking', 'minpin_cancel_notice_hours', 'minpin_booking_cancellation_page', 'minpin_booking_cancelled_page',
        'minpin_customer_account_creation_mode', 'minpin_customer_account_page',
        'minpin_country', 'minpin_currency', 'minpin_currency_position',
        'minpin_decimal_separator', 'minpin_thousand_separator', 'minpin_number_of_decimals',
        'minpin_open_visits_per_customer', 'minpin_open_visits_per_address', Turnstile::SITE_KEY, Turnstile::SECRET,
        // Emails and notifications
        'minpin_admin_email', 'minpin_from_email', 'minpin_from_name', 'minpin_email_logo_url', 'minpin_email_footer_text',
        'minpin_email_base_color', 'minpin_email_bg_color', 'minpin_email_body_bg_color', 'minpin_email_text_color',
        EmailDesignOption::NAME,
        // Payments
        'minpin_pending_payment_time', 'minpin_default_payment_method', 'minpin_payment_success_page',
        // Google Calendar
        GoogleClient::ID_OPTION, GoogleClient::SECRET_OPTION,
        EventText::NAME_OPTION, EventText::PHONE_OPTION, EventText::EMAIL_OPTION,
        // Booking form
        'minpin_default_form_preset_id', 'minpin_phone_required', 'minpin_form_show_end_time', 'minpin_booking_page', 'minpin_show_employee_contacts',
        // Developer
        TrustedProxies::OPTION, AuditLogCleanup::OPTION, AppAddress::SLUG_OPTION, WordPressAccess::OPTION,
    ];

    private const INTERNAL = [
        'minpin_hmac_secret',
        DatabaseRequirements::ERROR_OPTION,
        SeededRoles::VERSION_OPTION,
        CapabilitiesManager::GRANTED_OPTION,
        AppAddress::OLD_SLUGS_OPTION,
    ];

    private const ADMIN_EMAILS = [
        'admin_new_booking_email', 'admin_pending_booking_email', 'admin_approved_booking_email', 'admin_cancelled_booking_email',
    ];

    private const EMPLOYEE_EMAILS = [
        'employee_new_booking_email', 'employee_changed_booking_email', 'employee_cancelled_booking_email',
    ];

    private const CUSTOMER_EMAILS = [
        'customer_new_booking_email', 'customer_pending_booking_email', 'customer_approved_booking_email',
        'customer_changed_booking_email', 'customer_cancelled_booking_email', 'customer_approved_payment_email', 'customer_account_creation_email',
    ];

    private const TIMED_EMAILS = [
        'customer_reminder_email', 'customer_reminder_2_email', 'customer_reminder_3_email', 'customer_follow_up_email',
    ];

    /**
     * Without the tables' minpin_table_version_* options, which SchemaManager::dropAll() deletes,
     * and without the erase setting itself.
     *
     * @return list<string>
     */
    public static function options(): array
    {
        $names = [...self::SETTINGS, ...self::INTERNAL];
        foreach (PaymentMethods::core() as $method) {
            array_push($names, ...$method->options());
        }
        foreach ([...self::ADMIN_EMAILS, ...self::EMPLOYEE_EMAILS, ...self::CUSTOMER_EMAILS, ...self::TIMED_EMAILS] as $email) {
            foreach (['enable', 'subject', 'header', 'message'] as $field) {
                $names[] = EmailOptions::name($email, $field);
            }
            // Nobody else gets the email about a new account.
            if ($email !== 'customer_account_creation_email') {
                $names[] = EmailOptions::name($email, 'recipients');
            }
        }
        foreach (self::TIMED_EMAILS as $email) {
            foreach (['lead_hours', 'send_at', 'since'] as $field) {
                $names[] = EmailOptions::name($email, $field);
            }
        }
        $names[] = CustomNotifications::OPTION;
        foreach ((new CustomNotifications())->all() as $own) {
            array_push($names, ...CustomNotifications::optionsOf($own));
        }

        return $names;
    }

    /** @return list<string> */
    public static function transients(): array
    {
        $names = [Turnstile::PROBLEM, AddonFeed::KEPT];
        foreach (PaymentMethods::core() as $method) {
            array_push($names, ...$method->transients());
            $names[] = WebhookController::REJECTION_TRANSIENT . md5($method->id());
        }

        return $names;
    }
}
