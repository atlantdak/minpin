<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

/**
 * The emails of MinPin and after them the owner's own notifications, in the order they are listed.
 */
final class EmailCatalog
{
    public const REMINDER = 'customer_reminder';

    public const REMINDER_2 = 'customer_reminder_2';

    public const REMINDER_3 = 'customer_reminder_3';

    public const FOLLOW_UP = 'customer_follow_up';

    /** The emails sent before or after a visit; off until the owner switches them on. */
    public const TIMED = [self::REMINDER, self::REMINDER_2, self::REMINDER_3, self::FOLLOW_UP];

    /** The time, service, employee or place of a visit is another one now. */
    public const CHANGED = 'customer_changed_booking';

    public const ACCOUNT = 'customer_account_creation';

    private const ALL_MODES = ['auto', 'manual', 'payment'];

    private const COMMON_PLACEHOLDERS = [
        'customer_name',
        'customer_email',
        'customer_phone',
        'customer_notes',
        'booking_id',
        'booking_date',
        'booking_total_price',
        'booking_already_paid',
        'booking_left_to_pay',
        'booking_coupon_code',
        'booking_coupon_discount',
        'reservations_details',
        'site_title',
        'site_link',
    ];

    /** An employee needs no money, contacts or answers of the customer; what add-ons know may have them. */
    private const EMPLOYEE_PLACEHOLDERS = [
        'customer_name',
        'booking_id',
        'booking_status',
        'reservations_details',
        'booking_edit_link',
        'site_title',
        'site_link',
    ];

    /** @return list<EmailDefinition> */
    public function all(): array
    {
        return [
            $this->customer('customer_new_booking', __('Booking confirmed', 'minpin'), self::ALL_MODES, [
                'auto'    => __('Right after a customer books on your site, or when you add a confirmed booking.', 'minpin'),
                'manual'  => __('When you add a confirmed booking.', 'minpin'),
                'payment' => __('When a customer books something with nothing to pay on your site, or when you add a confirmed booking.', 'minpin'),
            ]),
            $this->customer('customer_pending_booking', __('Booking received', 'minpin'), self::ALL_MODES, [
                'auto'    => __('When you add a booking that is not confirmed yet.', 'minpin'),
                'manual'  => __('Right after a customer books. Tells them you’ll confirm soon.', 'minpin'),
                'payment' => __('When a customer chooses to pay on site or by bank transfer, or when you add a booking that is not confirmed yet.', 'minpin'),
            ], ['cancelation_details', 'payment_instructions']),
            $this->customer('customer_approved_booking', __('Booking approved', 'minpin'), self::ALL_MODES, [
                'auto'    => __('When you confirm a booking that was waiting for you.', 'minpin'),
                'manual'  => __('When you confirm a booking request.', 'minpin'),
                'payment' => __('When you confirm a booking yourself, before it is paid.', 'minpin'),
            ]),
            $this->customer('customer_approved_payment', __('Payment received', 'minpin'), ['payment'], [
                'payment' => __('When the customer pays for a booking made on your site.', 'minpin'),
            ], ['cancelation_details', 'booking_payments']),
            $this->customer(self::CHANGED, __('Booking changed', 'minpin'), self::ALL_MODES, [
                'all' => __('When the time, service, employee or place of a visit changes.', 'minpin'),
            ]),
            $this->customer('customer_cancelled_booking', __('Booking cancelled', 'minpin'), self::ALL_MODES, [
                'all' => __('When a booking is cancelled — by you or with the customer’s cancel link.', 'minpin'),
            ], []),
            $this->timed(self::REMINDER, __('Reminder', 'minpin'), 'before', 24),
            $this->timed(self::REMINDER_2, __('Second reminder', 'minpin'), 'before', 2),
            $this->timed(self::REMINDER_3, __('Third reminder', 'minpin'), 'before', 168),
            $this->timed(self::FOLLOW_UP, __('After the visit', 'minpin'), 'after', 24),
            new EmailDefinition(
                self::ACCOUNT,
                self::ACCOUNT . '_email',
                'customer',
                __('Account created', 'minpin'),
                self::ALL_MODES,
                ['all' => __('When a booking on your site creates an account for the customer.', 'minpin')],
                'account_creation',
                [
                    'customer_name',
                    'customer_email',
                    'customer_phone',
                    ...array_column((new PlaceholderCatalog())->account(), 'tag'),
                    'site_title',
                    'site_link',
                ],
            ),
            $this->employee('employee_new_booking', __('New visit', 'minpin'), __('When an employee gets a visit: a new booking or one moved to them. Each employee hears only of their own visits.', 'minpin')),
            $this->employee('employee_changed_booking', __('Visit changed', 'minpin'), __('When the time, service, place, status or customer of their visit changes.', 'minpin')),
            $this->employee('employee_cancelled_booking', __('Visit cancelled', 'minpin'), __('When their visit is cancelled or goes to somebody else.', 'minpin')),
            $this->admin('admin_new_booking', __('New booking', 'minpin'), self::ALL_MODES, [
                'auto'    => __('When a customer books and the booking is confirmed right away.', 'minpin'),
                'manual'  => __('When somebody adds a confirmed booking in the admin.', 'minpin'),
                'payment' => __('When a customer books something with nothing to pay on your site, or when you add a confirmed booking.', 'minpin'),
            ]),
            $this->admin('admin_pending_booking', __('New booking to confirm', 'minpin'), self::ALL_MODES, [
                'auto'    => __('When you add a booking that is not confirmed yet.', 'minpin'),
                'manual'  => __('When a customer asks for a booking you need to confirm.', 'minpin'),
                'payment' => __('When a customer chooses to pay on site or by bank transfer, or when you add a booking that is not confirmed yet.', 'minpin'),
            ]),
            $this->admin('admin_approved_booking', __('Booking paid', 'minpin'), ['payment'], [
                'payment' => __('When a customer books and pays on your site.', 'minpin'),
            ], ['booking_payments', 'booking_edit_link']),
            $this->admin('admin_cancelled_booking', __('Booking cancelled by the customer', 'minpin'), self::ALL_MODES, [
                'all' => __('When a customer cancels with the link in their email.', 'minpin'),
            ], ['cancellation_reason', 'booking_payments', 'booking_edit_link'], 'online_cancel'),
            ...array_map($this->custom(...), (new CustomNotifications())->all()),
        ];
    }

    public function get(string $key): ?EmailDefinition
    {
        foreach ($this->all() as $email) {
            if ($email->key === $key) {
                return $email;
            }
        }

        return null;
    }

    private function custom(CustomNotification $one): EmailDefinition
    {
        $visit = array_column((new PlaceholderCatalog())->visit(), 'tag');

        return new EmailDefinition(
            $one->key(),
            $one->optionName(),
            $one->audience,
            $one->name,
            self::ALL_MODES,
            [],
            null,
            match ($one->audience) {
                'employee' => [...self::EMPLOYEE_PLACEHOLDERS, ...$visit],
                default    => [
                    ...self::COMMON_PLACEHOLDERS,
                    ...$visit,
                    ...($one->audience === 'customer'
                        ? (in_array($one->event, ['cancelled', 'no_show', 'after'], true) ? [] : ['cancelation_details'])
                        : ['booking_status', 'booking_edit_link']),
                    ...array_column((new AddonEmailTags())->placeholders(), 'tag'),
                ],
            },
            $one->timed(),
            24,
            $one->channel,
            $one,
        );
    }

    /** @param 'before'|'after' $timed */
    private function timed(string $key, string $label, string $timed, int $hours): EmailDefinition
    {
        $isBefore = $timed === 'before';

        return $this->email($key, 'customer', $label, self::ALL_MODES, [
            'all' => $isBefore
                ? __('Before a confirmed visit, at the time you choose.', 'minpin')
                : __('Once after the last visit of a booking, at the time you choose. For example, to ask for a review.', 'minpin'),
        ], $isBefore ? ['cancelation_details'] : [], null, $timed, $hours);
    }

    private function employee(string $key, string $label, string $when): EmailDefinition
    {
        return new EmailDefinition($key, $key . '_email', 'employee', $label, self::ALL_MODES, ['all' => $when], null, [
            ...self::EMPLOYEE_PLACEHOLDERS,
            ...array_column((new PlaceholderCatalog())->visit(), 'tag'),
        ]);
    }

    /**
     * @param list<'auto'|'manual'|'payment'> $modes
     * @param array<string, string> $when
     * @param list<string> $extra placeholders besides the common ones
     */
    private function customer(
        string $key,
        string $label,
        array $modes,
        array $when,
        array $extra = ['cancelation_details'],
    ): EmailDefinition {
        return $this->email($key, 'customer', $label, $modes, $when, $extra, null);
    }

    /**
     * @param list<'auto'|'manual'|'payment'> $modes
     * @param array<string, string> $when
     * @param list<string> $extra placeholders besides the common ones
     */
    private function admin(
        string $key,
        string $label,
        array $modes,
        array $when,
        array $extra = ['booking_edit_link'],
        ?string $requires = null,
    ): EmailDefinition {
        return $this->email($key, 'admin', $label, $modes, $when, $extra, $requires);
    }

    /**
     * @param list<'auto'|'manual'|'payment'> $modes
     * @param array<string, string> $when
     * @param list<string> $extra
     */
    private function email(
        string $key,
        string $audience,
        string $label,
        array $modes,
        array $when,
        array $extra,
        ?string $requires,
        ?string $timed = null,
        int $hours = 0,
    ): EmailDefinition {
        return new EmailDefinition(
            $key,
            $key . '_email',
            $audience,
            $label,
            $modes,
            $when,
            $requires,
            [
                ...self::COMMON_PLACEHOLDERS,
                ...array_column((new PlaceholderCatalog())->visit(), 'tag'),
                ...$extra,
                ...array_column((new AddonEmailTags())->placeholders(), 'tag'),
            ],
            $timed,
            $hours,
        );
    }
}
