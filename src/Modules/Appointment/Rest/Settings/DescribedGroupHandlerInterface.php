<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings;

use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingsGroupDescriptor;

/**
 * A settings group that describes its own fields, so the SPA can build a
 * typed form from the server's description.
 */
interface DescribedGroupHandlerInterface extends GroupHandlerInterface
{
    public function describe(): SettingsGroupDescriptor;

    /**
     * describe()->toArray() with read_only set for the current user.
     * This is what the controller returns from get_index.
     *
     * @return array<string, mixed>
     */
    public function describeArray(): array;
}
