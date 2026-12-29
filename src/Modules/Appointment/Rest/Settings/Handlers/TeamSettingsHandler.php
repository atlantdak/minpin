<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Handlers;

use MinPin\Modules\Appointment\Rest\Settings\AbstractFieldGroupHandler;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingsGroupDescriptor;
use MinPin\WordPress\Brand\Brand;

/**
 * "Team and access" in the list of settings. It stores nothing: the section works with
 * minpin/v1/team (TeamController), and is described only to those who may use it.
 */
final class TeamSettingsHandler extends AbstractFieldGroupHandler
{
    public function groupId(): string
    {
        return 'team';
    }

    /** Both capabilities are needed, as in TeamController: the one still missing is the one asked for. */
    public function readCap(?string $childId = null): ?string
    {
        return $this->env->canManageSiteOptions() ? 'promote_users' : 'manage_options';
    }

    public function writeCap(?string $childId = null): string
    {
        return (string) $this->readCap($childId);
    }

    public function describe(): SettingsGroupDescriptor
    {
        return new SettingsGroupDescriptor(
            'team',
            __('Team and access', 'minpin'),
            sprintf(/* translators: %s: name of the product. */ __('Who works in %s and what each role can do.', 'minpin'), Brand::name()),
            false,
            [],
        );
    }
}
