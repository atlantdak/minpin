<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Handlers;

use MinPin\Modules\Appointment\Rest\Import\ImportController;
use MinPin\Modules\Appointment\Rest\Settings\AbstractFieldGroupHandler;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingsGroupDescriptor;

/** "Move from another plugin" in the list of settings, without fields: the records come from minpin/v1/import. */
final class ImportSettingsHandler extends AbstractFieldGroupHandler
{
    public function groupId(): string
    {
        return 'import';
    }

    public function readCap(?string $childId = null): ?string
    {
        return ImportController::CAP;
    }

    public function writeCap(?string $childId = null): string
    {
        return ImportController::CAP;
    }

    public function describe(): SettingsGroupDescriptor
    {
        return new SettingsGroupDescriptor('import', __('Move from another plugin', 'minpin'), __('Services, employees, customers and bookings of Amelia, Bookly, LatePoint and MotoPress Appointment.', 'minpin'), false, []);
    }
}
