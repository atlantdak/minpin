<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Core\ValueObjects\Money;
use MinPin\Modules\Appointment\Entities\Service;
use MinPin\Modules\Appointment\Enums\DepositType;
use MinPin\Modules\Appointment\Rest\Shared\FieldRules;
use WP_Error;

/**
 * The booking rules, deposit, group and look of a service between REST and the entity.
 *
 * The one place where the names differ: REST says min_booking_advance, max_booking_advance and
 * time_step_override; the table and the entity say time_before_booking, max_advance_booking and
 * custom_time_step. All three are minutes on both sides. A null advance is "no limit"; a zero step
 * is "the step from the settings".
 */
final class ServiceFields
{
    private const DAY = 1440;

    /** @return array<string, mixed> REST names and values */
    public static function of(Service $service): array
    {
        return [
            'image_url'             => $service->getImageUrl(),
            'color'                 => $service->getColor(),
            'sort_order'            => $service->getSortOrder(),
            'deposit_type'          => $service->getDepositType()->value,
            'deposit_amount'        => $service->getDepositAmount()->getAmount(),
            'min_booking_advance'   => $service->getTimeBeforeBooking(),
            'max_booking_advance'   => $service->getMaxAdvanceBooking(),
            'time_step_override'    => $service->getCustomTimeStep(),
            'min_capacity'          => $service->getMinCapacity(),
            'max_capacity'          => $service->getMaxCapacity(),
            'multiply_price'        => $service->isMultiplyPrice(),
            'quantity_label'        => $service->getQuantityLabel(),
            'notification_notice_1' => $service->getNotificationNotice1(),
            'notification_notice_2' => $service->getNotificationNotice2(),
        ];
    }

    /**
     * Writes the fields that were sent; the others keep their value. A refused payload changes
     * nothing. Limits that depend on each other are checked together with the stored half.
     *
     * @param array<string, mixed> $payload
     */
    public static function apply(Service $service, array $payload, string $currency): ?WP_Error
    {
        $now  = self::of($service);
        $sent = [];
        foreach (array_intersect_key($payload, $now) as $field => $value) {
            $clean = self::clean($field, $value);
            if ($clean instanceof WP_Error) {
                return $clean;
            }
            $sent[$field] = $clean;
        }
        $refused = self::checkPairs($sent, $sent + $now);
        if ($refused !== null) {
            return $refused;
        }

        foreach ($sent as $field => $value) {
            match ($field) {
                'image_url'             => $service->setImageUrl($value === '' ? null : $value),
                'color'                 => $service->setColor($value),
                'sort_order'            => $service->setSortOrder($value),
                'deposit_type'          => $service->setDepositType(DepositType::from($value)),
                'deposit_amount'        => $service->setDepositAmount(Money::from($value, $currency)),
                'min_booking_advance'   => $service->setTimeBeforeBooking($value),
                'max_booking_advance'   => $service->setMaxAdvanceBooking($value),
                'time_step_override'    => $service->setCustomTimeStep($value),
                'min_capacity'          => $service->setMinCapacity($value),
                'max_capacity'          => $service->setMaxCapacity($value),
                'multiply_price'        => $service->setMultiplyPrice($value),
                'quantity_label'        => $service->setQuantityLabel($value),
                'notification_notice_1' => $service->setNotificationNotice1($value),
                'notification_notice_2' => $service->setNotificationNotice2($value),
                default                 => null,
            };
        }

        return null;
    }

    private static function clean(string $field, mixed $value): mixed
    {
        switch ($field) {
            case 'image_url':
                return FieldRules::imageUrl($value) ?? FieldRules::refuseImage($field);
            case 'color':
                return $value === '' ? '' : FieldRules::color($value) ?? FieldRules::refuseColor();
            case 'sort_order':
                return FieldRules::whole($value) ?? FieldRules::refuseOrder();
            case 'deposit_type':
                return DepositType::tryFrom(is_string($value) ? $value : '')?->value
                    ?? FieldRules::refuse($field, __('Choose no deposit, a fixed amount or a percentage.', 'minpin'));
            case 'deposit_amount':
                $amount = is_scalar($value) && $value !== '' ? (string) $value : '0';

                return preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $amount) === 1
                    ? $amount
                    : FieldRules::refuse($field, __('Enter the deposit as a number, for example 12.50.', 'minpin'));
            case 'min_booking_advance':
                return $value === null ? null : FieldRules::whole($value)
                    ?? FieldRules::refuse($field, __('“Book at least” must be a whole number of minutes, or empty.', 'minpin'));
            case 'max_booking_advance':
                return $value === null ? null : FieldRules::whole($value, 1)
                    ?? FieldRules::refuse($field, __('“Book up to” must be at least 1 minute, or empty for no limit.', 'minpin'));
            case 'time_step_override':
                return FieldRules::whole($value, 0, self::DAY)
                    ?? FieldRules::refuse($field, __('The step between free times must be 0 to 1440 minutes.', 'minpin'));
            case 'min_capacity':
            case 'max_capacity':
                return FieldRules::whole($value, 1)
                    ?? FieldRules::refuse($field, __('The number of people must be a whole number, 1 or more.', 'minpin'));
            case 'multiply_price':
                return FieldRules::flag($value) ?? FieldRules::refuse($field, __('“Price for each person” must be on or off.', 'minpin'));
            case 'quantity_label':
                return is_string($value) && mb_strlen($value) <= 100
                    ? $value
                    : FieldRules::refuse($field, __('The name for the people must be up to 100 characters.', 'minpin'));
            default:
                return is_string($value) ? $value : FieldRules::refuse($field, __('The note must be text.', 'minpin'));
        }
    }

    /**
     * @param array<string, mixed> $sent
     * @param array<string, mixed> $all the service as it would become
     */
    private static function checkPairs(array $sent, array $all): ?WP_Error
    {
        if (isset($sent['deposit_type']) || isset($sent['deposit_amount'])) {
            if ($all['deposit_type'] !== DepositType::Disabled->value && bccomp($all['deposit_amount'], '0', 2) <= 0) {
                return FieldRules::refuse('deposit_amount', __('Enter a deposit greater than 0, or choose “No deposit”.', 'minpin'));
            }
            if ($all['deposit_type'] === DepositType::Percentage->value && bccomp($all['deposit_amount'], '100', 2) > 0) {
                return FieldRules::refuse('deposit_amount', __('A deposit cannot be more than 100%.', 'minpin'));
            }
        }
        if (
            (isset($sent['min_booking_advance']) || isset($sent['max_booking_advance']))
            && $all['max_booking_advance'] !== null && $all['min_booking_advance'] > $all['max_booking_advance']
        ) {
            return FieldRules::refuse('max_booking_advance', __('“Book up to” must not be shorter than “Book at least”: nobody could book.', 'minpin'));
        }
        if ((isset($sent['min_capacity']) || isset($sent['max_capacity'])) && $all['min_capacity'] > $all['max_capacity']) {
            return FieldRules::refuse('max_capacity', __('“Most people” must not be less than “Fewest people”.', 'minpin'));
        }

        return null;
    }
}
