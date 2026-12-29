<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Handlers;

use MinPin\Modules\Appointment\Rest\Settings\AbstractFieldGroupHandler;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingsGroupDescriptor;

/** "Set up with AI" in the list of settings, without fields: the section talks to minpin/v1/setup. */
final class SetupSettingsHandler extends AbstractFieldGroupHandler
{
    public function groupId(): string
    {
        return 'setup';
    }

    public function describe(): SettingsGroupDescriptor
    {
        return new SettingsGroupDescriptor('setup', __('Set up with AI', 'minpin'), __('Services, employees and hours from one file that an AI writes for you.', 'minpin'), false, []);
    }
}
