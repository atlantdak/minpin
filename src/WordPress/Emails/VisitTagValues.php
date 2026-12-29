<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

use MinPin\Modules\Appointment\Entities\Employee;
use MinPin\Modules\Appointment\Entities\Location;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Entities\Service;

/**
 * Values of the service, employee and location email tags for a reservation.
 *
 * Emails are HTML, so every value is escaped.
 */
final class VisitTagValues
{
    /**
     * Repositories return ?EntityInterface, so the closures (built in the module)
     * narrow the type; this class never touches a repository directly.
     *
     * @param \Closure(int): ?Service  $findService
     * @param \Closure(int): ?Employee $findEmployee
     * @param \Closure(int): ?Location $findLocation
     * @param (\Closure(int): string)|null $categoryName category id → name, '' when it is gone
     */
    public function __construct(
        private readonly \Closure $findService,
        private readonly \Closure $findEmployee,
        private readonly \Closure $findLocation,
        private readonly ?\Closure $categoryName = null,
    ) {
    }

    /**
     * @return array<string,string> '{service_name}' => 'Haircut', … — every tag of the
     *                              service, employee and location groups.
     */
    public function forReservation(Reservation $r): array
    {
        $service  = $this->find($this->findService, $r->getServiceId());
        $employee = $this->find($this->findEmployee, $r->getEmployeeId());
        $location = $this->find($this->findLocation, $r->getLocationId() ?? 0);

        $service  = $service instanceof Service ? $service : null;
        $employee = $employee instanceof Employee ? $employee : null;
        $location = $location instanceof Location ? $location : null;

        return [
            // Services have no public page.
            '{service_id}'            => $service ? esc_html((string) $service->getId()) : '',
            '{service_name}'          => $service ? esc_html($service->getTitle()) : '',
            '{service_description}'   => $service ? wp_kses_post($service->getDescription()) : '',
            '{service_categories}'    => esc_html($this->category($service)),
            '{service_link}'          => '',
            '{notification_notice_1}' => $service ? nl2br(wp_kses_post($service->getNotificationNotice1())) : '',
            '{notification_notice_2}' => $service ? nl2br(wp_kses_post($service->getNotificationNotice2())) : '',

            '{employee_id}'   => $employee ? esc_html((string) $employee->getId()) : '',
            '{employee_name}' => $employee ? esc_html($employee->getName()) : '',
            '{employee_bio}'  => $employee ? wp_kses_post($employee->getBio()) : '',
            '{employee_link}' => '',

            '{location_id}'          => $location ? esc_html((string) $location->getId()) : '',
            '{location_name}'        => $location ? esc_html($location->getName()) : '',
            '{location_description}' => $location ? wp_kses_post($location->getInfo()) : '',
            '{location_categories}'  => '',
            '{location_link}'        => '',
        ];
    }

    /** The address of the visit's location, escaped; '' when there is none. */
    public function addressOf(Reservation $r): string
    {
        $location = $this->find($this->findLocation, $r->getLocationId() ?? 0);

        return $location instanceof Location ? esc_html((string) $location->getAddress()) : '';
    }

    private function category(?Service $service): string
    {
        $id = (int) $service?->getCategoryId();

        return $id > 0 && $this->categoryName !== null ? ($this->categoryName)($id) : '';
    }

    /** A non-positive id means "none": no lookup, no database query. */
    private function find(\Closure $finder, int $id): mixed
    {
        return $id > 0 ? $finder($id) : null;
    }
}
