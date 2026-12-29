<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Handlers;

use MinPin\Modules\Appointment\Rest\Addons\AddonsController;
use MinPin\Modules\Appointment\Rest\Settings\AbstractFieldGroupHandler;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingsGroupDescriptor;
use MinPin\WordPress\Brand\Brand;

/** "Add-ons" in the list of settings, without fields: the add-ons and licenses come from minpin/v1/addons. */
final class AddonsSettingsHandler extends AbstractFieldGroupHandler
{
    public function groupId(): string
    {
        return 'addons';
    }

    public function readCap(?string $childId = null): ?string
    {
        return AddonsController::CAP;
    }

    public function writeCap(?string $childId = null): string
    {
        return AddonsController::CAP;
    }

    public function describe(): SettingsGroupDescriptor
    {
        return new SettingsGroupDescriptor('addons', __('Add-ons', 'minpin'), sprintf(/* translators: %s: name of the product. */ __('Separate plugins that add features to %s.', 'minpin'), Brand::name()), false, []);
    }
}
