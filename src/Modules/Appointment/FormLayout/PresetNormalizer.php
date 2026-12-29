<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Modules\Appointment\FormLayout;

class PresetNormalizer
{
    /**
     * Validates a preset config array and returns a FormLayoutConfig.
     *
     * @throws \InvalidArgumentException on validation errors
     */
    public function normalize(array $data): FormLayoutConfig
    {
        $version = $data['version'] ?? 1;
        if (!is_int($version) || $version < 1 || $version > FormLayoutConfig::VERSION) {
            throw new \InvalidArgumentException('Preset config has a version this plugin does not know.');
        }

        $steps = $data['steps'] ?? [];
        if (!is_array($steps) || $steps === []) {
            throw new \InvalidArgumentException('Preset config must have at least one step.');
        }

        $this->validateShape($steps);
        $this->validateFieldGroups($steps);
        $this->validateNoDuplicates($steps);
        $this->validateRequiredGroups($steps);
        $this->validatePositionConstraints($steps);
        $this->validateDependencies($steps);

        $design = $data['design'] ?? [];
        if (!is_array($design)) {
            throw new \InvalidArgumentException('Preset design must be an object.');
        }
        $data['design'] = FormDesign::checked($design)->toArray();

        return FormLayoutConfig::fromArray($data);
    }

    /** @param array<mixed> $steps */
    private function validateShape(array $steps): void
    {
        foreach ($steps as $step) {
            $groups = is_array($step) ? $step['fieldGroups'] ?? [] : null;
            if (!is_array($groups) || !is_string($step['title'] ?? '') || array_filter($groups, 'is_string') !== $groups) {
                throw new \InvalidArgumentException('Every step needs a title and a list of field groups.');
            }
        }
    }

    private function validateFieldGroups(array $steps): void
    {
        foreach ($steps as $step) {
            foreach ($step['fieldGroups'] ?? [] as $groupId) {
                if (!FieldGroupRegistry::has($groupId)) {
                    throw new \InvalidArgumentException("Unknown field group: '{$groupId}'.");
                }
            }
        }
    }

    private function validateNoDuplicates(array $steps): void
    {
        $seen = [];
        foreach ($steps as $step) {
            foreach ($step['fieldGroups'] ?? [] as $groupId) {
                if (isset($seen[$groupId])) {
                    throw new \InvalidArgumentException("Duplicate field group: '{$groupId}'.");
                }
                $seen[$groupId] = true;
            }
        }
    }

    private function validateRequiredGroups(array $steps): void
    {
        $allGroups = [];
        foreach ($steps as $step) {
            foreach ($step['fieldGroups'] ?? [] as $groupId) {
                $allGroups[$groupId] = true;
            }
        }

        foreach (FieldGroupRegistry::getRequiredGroupIds() as $requiredId) {
            if (!isset($allGroups[$requiredId])) {
                throw new \InvalidArgumentException("Required field group missing: '{$requiredId}'.");
            }
        }
    }

    private function validateDependencies(array $steps): void
    {
        // Build map: groupId -> step index
        $groupStepIndex = [];
        foreach ($steps as $stepIdx => $step) {
            foreach ($step['fieldGroups'] ?? [] as $groupId) {
                $groupStepIndex[$groupId] = $stepIdx;
            }
        }

        foreach ($groupStepIndex as $groupId => $stepIdx) {
            $def = FieldGroupRegistry::get($groupId);
            if ($def === null) {
                continue;
            }
            foreach ($def['dependsOn'] as $depId) {
                if (!isset($groupStepIndex[$depId])) {
                    // Dependency not in config — skip (may be system-controlled/optional)
                    continue;
                }
                if ($groupStepIndex[$depId] > $stepIdx) {
                    throw new \InvalidArgumentException(
                        "Field group '{$groupId}' depends on '{$depId}', but '{$depId}' appears in a later step."
                    );
                }
            }
        }
    }

    private function validatePositionConstraints(array $steps): void
    {
        $totalSteps = count($steps);
        $lastIdx = $totalSteps - 1;

        foreach ($steps as $stepIdx => $step) {
            foreach ($step['fieldGroups'] ?? [] as $groupId) {
                $def = FieldGroupRegistry::get($groupId);
                if ($def === null || $def['positionConstraint'] === null) {
                    continue;
                }

                $constraint = $def['positionConstraint'];
                if ($constraint === 'last' && $stepIdx !== $lastIdx) {
                    throw new \InvalidArgumentException(
                        "Field group '{$groupId}' has position constraint 'last' but is in step "
                        . ($stepIdx + 1) . " of {$totalSteps}."
                    );
                }
                if ($constraint === 'last_or_penultimate' && $stepIdx < $lastIdx - 1) {
                    throw new \InvalidArgumentException(
                        "Field group '{$groupId}' has position constraint 'last_or_penultimate' but is in step "
                        . ($stepIdx + 1) . " of {$totalSteps}."
                    );
                }
            }
        }
    }
}
