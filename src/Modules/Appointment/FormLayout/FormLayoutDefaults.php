<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\FormLayout;

class FormLayoutDefaults
{
    /**
     * Returns the default 4-step wizard preset config array.
     *
     * @return array<string, mixed>
     */
    public static function fourStep(): array
    {
        return [
            'version' => FormLayoutConfig::VERSION,
            'mode' => 'wizard',
            'steps' => [
                [
                    'id' => 'step_1',
                    'title' => 'Choose Service',
                    'fieldGroups' => ['service_selection', 'employee_selection', 'location_selection'],
                ],
                [
                    'id' => 'step_2',
                    'title' => 'Date & Time',
                    'fieldGroups' => ['date_time'],
                ],
                [
                    'id' => 'step_3',
                    'title' => 'Your Details',
                    'fieldGroups' => ['customer_info', 'coupon'],
                ],
                [
                    'id' => 'step_4',
                    'title' => 'Confirm & Pay',
                    'fieldGroups' => ['payment', 'confirmation'],
                ],
            ],
            'design' => [],
        ];
    }

    /**
     * Presets keep the titles above in English, so they are translated when shown. A title the
     * owner wrote is left as it is.
     *
     * @param array<string, mixed> $layout
     * @return array<string, mixed>
     */
    public static function translateTitles(array $layout): array
    {
        foreach ($layout['steps'] ?? [] as $i => $step) {
            $layout['steps'][$i]['title'] = match ($step['title'] ?? '') {
                'Choose Service' => __('Choose Service', 'minpin'),
                'Date & Time'    => __('Date & Time', 'minpin'),
                'Your Details'   => __('Your Details', 'minpin'),
                'Confirm & Pay'  => __('Confirm & Pay', 'minpin'),
                default          => $step['title'] ?? '',
            };
        }

        return $layout;
    }
}
