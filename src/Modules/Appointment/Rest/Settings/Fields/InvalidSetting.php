<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

/**
 * Result of FieldValidator::validate() when the value is rejected.
 * The message is user-facing: English, one sentence, no option name.
 */
final class InvalidSetting
{
    public function __construct(public readonly string $message)
    {
    }
}
