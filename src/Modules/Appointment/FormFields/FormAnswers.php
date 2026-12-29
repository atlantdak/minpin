<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\FormFields;

use MinPin\Core\Addons\AddonHook;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;

/** Checked answers of one booking, waiting for the add-ons to save them. */
final class FormAnswers
{
    /** @param array<string, array{answers: array<string, string|bool|list<string>|null>, save: callable}> $byAddon */
    public function __construct(private readonly array $byAddon)
    {
    }

    /**
     * Called inside the transaction of the booking: the error it returns takes the booking back.
     * An exception, a WP_Error or false from the add-on is a failure.
     */
    public function save(Booking $booking): ?WP_Error
    {
        foreach ($this->byAddon as $addon => ['answers' => $answers, 'save' => $save]) {
            try {
                $result = $save(clone $booking, $answers);
                if ($result === false || $result instanceof WP_Error) {
                    throw new \RuntimeException('The add-on answered with an error.');
                }
            } catch (\Throwable $e) {
                AddonHook::report(FormFields::FILTER . " save of {$addon}", $e);

                return ErrorFactory::custom(
                    'minpin_form_fields_not_saved',
                    __('Your answers could not be saved, so the booking was not made. Please try again.', 'minpin'),
                    500,
                );
            }
        }

        return null;
    }
}
