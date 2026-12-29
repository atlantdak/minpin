<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Block;

use MinPin\Modules\Appointment\Entities\Employee;
use MinPin\Modules\Appointment\Entities\FormPreset;
use MinPin\Modules\Appointment\Entities\Location;
use MinPin\Modules\Appointment\Entities\Service;
use MinPin\Modules\Appointment\FormLayout\FormDesign;
use MinPin\Modules\Appointment\FormLayout\FormLayoutConfig;
use MinPin\Modules\Appointment\Repositories\EmployeeRepository;
use MinPin\Modules\Appointment\Repositories\FormPresetRepository;
use MinPin\Modules\Appointment\Repositories\LocationRepository;
use MinPin\Modules\Appointment\Repositories\ServiceCategoryRepository;
use MinPin\Modules\Appointment\Repositories\ServiceRepository;

/**
 * The option lists the booking block's settings panel offers in the block editor:
 * form presets (by slug, the attribute the renderer reads) and the published services,
 * employees and locations a form can be pre-filled with (by id).
 *
 * Handed to the editor script inline instead of fetched over REST: anyone who can
 * edit a post may place the block, but not every such user holds the minpin_* caps
 * the catalogue's edit context needs. Only ids and display names leave the server —
 * the same names the public booking form already shows to anonymous visitors.
 */
final class BookingBlockEditorData
{
    public const SCRIPT_GLOBAL = 'minpinBookingBlock';

    public function __construct(
        private readonly FormPresetRepository $presetRepo,
        private readonly ServiceRepository $serviceRepo,
        private readonly EmployeeRepository $employeeRepo,
        private readonly LocationRepository $locationRepo,
        private readonly ServiceCategoryRepository $categoryRepo,
    ) {
    }

    /**
     * @return array{
     *     presets: list<array{value: string, label: string, design: object}>,
     *     defaultPreset: string,
     *     defaultDesign: object,
     *     design: list<array<string, mixed>>,
     *     script: string,
     *     categories: list<array{value: int, label: string}>,
     *     services: list<array{value: int, label: string}>,
     *     employees: list<array{value: int, label: string}>,
     *     locations: list<array{value: int, label: string}>
     * }
     */
    public function build(): array
    {
        $default = $this->presetRepo->findDefault();

        return [
            'presets'       => array_map(
                static fn (FormPreset $p): array => ['value' => $p->getSlug(), 'label' => $p->getTitle() !== '' ? $p->getTitle() : $p->getSlug(), 'design' => self::design($p)],
                $this->presetRepo->findAll(['orderby' => 'title', 'order' => 'ASC']),
            ),
            'defaultPreset' => $default !== null ? $default->getTitle() : '',
            'defaultDesign' => self::design($default),
            'design'        => FormDesign::describe(),
            // The form itself, for the preview (preview.js).
            'script'        => plugins_url('assets/js/appointment-form/appointment-form.js', \MinPin\PLUGIN_FILE) . '?ver=' . \MinPin\VERSION,
            'categories'    => array_map(
                static fn (array $c): array => ['value' => $c['id'], 'label' => $c['name']],
                $this->categoryRepo->namesInUse(),
            ),
            'services'      => array_map(
                static fn (Service $s): array => ['value' => (int) $s->getId(), 'label' => $s->getTitle()],
                $this->serviceRepo->findAll(['status' => 'published', 'orderby' => 'title', 'order' => 'ASC']),
            ),
            'employees'     => array_map(
                static fn (Employee $e): array => ['value' => (int) $e->getId(), 'label' => $e->getName()],
                $this->employeeRepo->findAll(['status' => 'published', 'orderby' => 'name', 'order' => 'ASC']),
            ),
            'locations'     => array_map(
                static fn (Location $l): array => ['value' => (int) $l->getId(), 'label' => $l->getName()],
                $this->locationRepo->findAll(['status' => 'published', 'orderby' => 'name', 'order' => 'ASC']),
            ),
        ];
    }

    /** What the block starts from, so its panel can show it. */
    private static function design(?FormPreset $preset): object
    {
        return (object) FormLayoutConfig::fromArray($preset?->getConfig() ?? [])->getDesign()->toArray();
    }

    /** The inline script that exposes build() to the editor script as window.minpinBookingBlock. */
    public function inlineScript(): string
    {
        return 'window.' . self::SCRIPT_GLOBAL . ' = ' . (string) wp_json_encode($this->build(), JSON_HEX_TAG | JSON_HEX_AMP) . ';';
    }
}
