<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\FormLayout;

use MinPin\Modules\Appointment\Enums\ConfirmationMode;
use MinPin\Modules\Appointment\Repositories\EmployeeRepository;
use MinPin\Modules\Appointment\Repositories\LocationRepository;
use MinPin\Modules\Appointment\Repositories\ServiceCategoryRepository;
use MinPin\Modules\Appointment\Repositories\ServiceRepository;
use MinPin\Modules\Appointment\SettingsAdapter;

class PrefillReconciler
{
    public function __construct(
        private readonly ServiceRepository $serviceRepo,
        private readonly EmployeeRepository $employeeRepo,
        private readonly LocationRepository $locationRepo,
        private readonly ServiceCategoryRepository $categoryRepo,
    ) {
    }

    /**
     * Validates that prefilled entity IDs exist. Removes invalid ones.
     *
     * @param array<string, mixed> $prefills
     * @return array<string, mixed>
     */
    public function reconcile(array $prefills): array
    {
        if (isset($prefills['service_id'])) {
            $entity = $this->serviceRepo->findById((int) $prefills['service_id']);
            if ($entity === null) {
                unset($prefills['service_id']);
            } else {
                $prefills['service_id'] = $entity->getId();
            }
        }

        if (isset($prefills['employee_id'])) {
            $entity = $this->employeeRepo->findById((int) $prefills['employee_id']);
            if ($entity === null) {
                unset($prefills['employee_id']);
            } else {
                $prefills['employee_id'] = $entity->getId();
            }
        }

        if (isset($prefills['location_id'])) {
            $entity = $this->locationRepo->findById((int) $prefills['location_id']);
            if ($entity === null) {
                unset($prefills['location_id']);
            } else {
                $prefills['location_id'] = $entity->getId();
            }
        }

        if (isset($prefills['category_id']) && $this->categoryRepo->findById((int) $prefills['category_id']) === null) {
            unset($prefills['category_id']);
        }

        return $prefills;
    }

    /**
     * Applies system-controlled visibility and removes empty steps.
     *
     * @param list<string> $hidden choices this form does not show: service, employee, location
     */
    public function resolveLayout(
        FormLayoutConfig $config,
        SettingsAdapter $settings,
        array $hidden = [],
    ): FormLayoutConfig {
        $removedGroups = $this->getSystemRemovedGroups($settings);
        foreach ($hidden as $name) {
            $removedGroups[$name . '_selection'] = true;
        }

        $steps = [];
        foreach ($config->getSteps() as $step) {
            $filteredGroups = array_values(array_filter(
                $step['fieldGroups'] ?? [],
                fn (string $id): bool => !isset($removedGroups[$id]),
            ));

            if (!empty($filteredGroups)) {
                $step['fieldGroups'] = $filteredGroups;
                $steps[] = $step;
            }
        }

        return $config->withSteps($steps);
    }

    private function getSystemRemovedGroups(SettingsAdapter $settings): array
    {
        $removed = [];

        if (!$settings->isCouponsEnabled()) {
            $removed['coupon'] = true;
        }

        if ($settings->getConfirmationMode() !== ConfirmationMode::Payment) {
            $removed['payment'] = true;
        }

        return $removed;
    }
}
