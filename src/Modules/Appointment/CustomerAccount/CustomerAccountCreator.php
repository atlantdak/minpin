<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerAccount;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Customers\Customer;
use MinPin\Core\Identity\EmailNormalizer;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\SettingsAdapter;

/**
 * Makes a WordPress account for the customer of a public booking and links the profile to it.
 *
 * Anyone may type any email and phone, so:
 *  - an address that already has an account is left alone, silently. Linking it would show the
 *    bookings of the profile to a person who proved nothing;
 *  - a profile whose bookings came with different emails is left alone: a phone number joins
 *    the bookings of several people in one profile;
 *  - the link to choose a password goes to the address of the profile only.
 */
final class CustomerAccountCreator
{
    private const LOCK_SECONDS = 10;

    /** @param \Closure(int, Customer, int, string): void $sendEmail booking id, customer, user id, link to choose a password */
    public function __construct(
        private readonly SettingsAdapter $settings,
        private readonly DataStoreInterface $store,
        private readonly WpCustomerAccounts $accounts,
        private readonly ActivityLogger $activity,
        private readonly \Closure $sendEmail,
        private readonly EmailNormalizer $emails = new EmailNormalizer(),
    ) {
    }

    /** @return int|null the new user */
    public function create(int $bookingId): ?int
    {
        // Switched off since the booking.
        if ($this->settings->getCustomerAccountCreationMode() === 'account_creation_disabled') {
            return null;
        }
        $booking = $this->store->get('minpin_bookings', $bookingId);
        $email   = $this->emails->normalize($booking['customer_email'] ?? null);
        if ($email === null || $booking['status'] === BookingStatus::Draft->value) {
            return null;
        }

        // WordPress looks for the address and adds the user in two steps.
        $lock = 'minpin_account_' . md5($this->store->tableName('') . $email);
        $rows = $this->store->rawQueryOrFail('SELECT GET_LOCK(%s, %d) AS locked', [$lock, self::LOCK_SECONDS]);
        if ((int) ($rows[0]['locked'] ?? 0) !== 1) {
            return null;
        }
        try {
            $made = $this->createLinked((int) $booking['customer_id'], $email);
        } finally {
            $this->store->rawQuery('SELECT RELEASE_LOCK(%s)', [$lock]);
        }
        if ($made === null) {
            return null;
        }
        [$customer, $userId] = $made;

        $this->activity->log('customer', (int) $customer->getId(), 'account_created', description: new ActivityNote('account_created'), newValues: ['wp_user_id' => $userId], moduleType: 'appointment');
        ($this->sendEmail)($bookingId, $customer, $userId, $this->accounts->setupUrl($userId));

        return $userId;
    }

    /** @return array{Customer, int}|null */
    private function createLinked(int $customerId, string $email): ?array
    {
        $row = $customerId > 0 ? $this->store->get('minpin_customers', $customerId) : null;
        if (
            $row === null
            || (int) ($row['wp_user_id'] ?? 0) !== 0
            || (int) ($row['is_erased'] ?? 0) !== 0
            || $this->emails->normalize($row['email'] ?? null) !== $email
            || !$this->isAlwaysBookedWith($customerId, $email)
            || $this->accounts->exists($email)
        ) {
            return null;
        }

        $customer = Customer::fromRow($row);
        $userId   = $this->accounts->create($email, $customer->getFirstName(), $customer->getLastName(), $customer->getDisplayName());
        try {
            // From now on the profile is found by its email only. Otherwise a later booking of
            // somebody else with this phone would land in this account. The number stays as text.
            $isLinked = $this->store->update(
                'minpin_customers',
                [
                    'wp_user_id' => $userId,
                    'phone'      => (string) ($row['phone'] ?? '') !== '' ? $row['phone'] : (string) ($row['phone_e164'] ?? ''),
                    'phone_e164' => null,
                ],
                ['id' => $customerId, 'wp_user_id' => $row['wp_user_id'] ?? null, 'email' => $row['email'], 'is_erased' => 0],
            ) === 1;
        } catch (\Throwable $e) {
            $this->accounts->delete($userId);
            throw $e;
        }
        if (!$isLinked) {
            $this->accounts->delete($userId);

            return null;
        }

        return [$customer, $userId];
    }

    private function isAlwaysBookedWith(int $customerId, string $email): bool
    {
        $table = $this->store->tableName('minpin_bookings');
        foreach ($this->store->rawQueryOrFail("SELECT DISTINCT customer_email FROM {$table} WHERE customer_id = %d", [$customerId]) as $row) {
            if ($this->emails->normalize($row['customer_email'] ?? null) !== $email) {
                return false;
            }
        }

        return true;
    }
}
