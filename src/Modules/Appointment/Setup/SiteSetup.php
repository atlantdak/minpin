<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Setup;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Contracts\EntityInterface;
use MinPin\Core\Contracts\RepositoryInterface;
use MinPin\Core\Database\TransactionRunner;
use MinPin\Core\Log;
use MinPin\Modules\Appointment\Entities\Employee;
use MinPin\Modules\Appointment\Entities\FormPreset;
use MinPin\Modules\Appointment\Entities\Location;
use MinPin\Modules\Appointment\Entities\Service;
use MinPin\Modules\Appointment\FormLayout\FormLayoutDefaults;
use MinPin\Modules\Appointment\FormLayout\FormLooks;
use MinPin\Modules\Appointment\FormLayout\PresetNormalizer;
use MinPin\Modules\Appointment\Repositories\EmployeeRepository;
use MinPin\Modules\Appointment\Repositories\FormPresetRepository;
use MinPin\Modules\Appointment\Repositories\LocationRepository;
use MinPin\Modules\Appointment\Repositories\ScheduleRepository;
use MinPin\Modules\Appointment\Repositories\ServiceCategoryRepository;
use MinPin\Modules\Appointment\Repositories\ServiceEmployeeRepository;
use MinPin\Modules\Appointment\Repositories\ServiceRepository;
use MinPin\WordPress\Reference\Currencies;
use WP_Error;

/**
 * Sets the site up from a file (SetupFile): what would be made, and making it. The admin page, WP-CLI,
 * REST and the abilities all come here.
 *
 * Records are matched by name. What is on the site already is never changed or deleted, so the same
 * file can be used again: only what is missing is made. All of it is one transaction.
 *
 * @phpstan-type Item array{kind: string, name: string, details: string, action: string, note: string}
 * @phpstan-type Plan array{ok: bool, errors: list<string>, items: list<Item>, notes: list<string>, create: int}
 */
final class SiteSetup
{
    private const CURRENCY = 'minpin_currency';
    private const PRESET   = 'minpin_default_form_preset_id';
    private const COLOR    = '#3858e9';

    /** @param \Closure(): string $currency the one the site uses now */
    public function __construct(
        private readonly DataStoreInterface $store,
        private readonly TransactionRunner $tx,
        private readonly LocationRepository $locations,
        private readonly ServiceCategoryRepository $categories,
        private readonly EmployeeRepository $employees,
        private readonly ServiceRepository $services,
        private readonly ServiceEmployeeRepository $links,
        private readonly ScheduleRepository $schedules,
        private readonly FormPresetRepository $presets,
        private readonly ActivityLogger $log,
        private readonly \Closure $currency,
        private readonly string $siteName,
        private readonly string $timezone,
    ) {
    }

    /**
     * Changes nothing.
     *
     * @param mixed $given the text of the file, or what was already read from it
     * @return Plan
     */
    public function plan(mixed $given): array
    {
        $file = SetupFile::read($given);

        return $this->planOf($file, $this->known());
    }

    /**
     * Makes what plan() says, or nothing at all.
     *
     * @return Plan|WP_Error
     */
    public function apply(mixed $given): array|WP_Error
    {
        $file = SetupFile::read($given);
        $plan = $this->planOf($file, $this->known());
        if (!$plan['ok']) {
            return self::refusal($plan['errors']);
        }
        // Two at a time would make everything twice. A database without locks (SQLite) answers with nothing.
        $lock = 'minpin_setup_' . md5((defined('DB_NAME') ? (string) DB_NAME : '') . '|' . $this->store->tableName(''));
        if ((string) ($this->store->rawQuery('SELECT GET_LOCK(%s, 0) AS locked', [$lock])[0]['locked'] ?? '') === '0') {
            return new WP_Error('minpin_setup_busy', __('The site is being set up already, maybe in another window. Wait a little and check again.', 'minpin'), ['status' => 409]);
        }
        try {
            return $this->tx->runUnlessError(function () use ($file): array|WP_Error {
                // Once more: the site may have changed since.
                $known = $this->known();
                $plan  = $this->planOf($file, $known);
                if (!$plan['ok']) {
                    return self::refusal($plan['errors']);
                }
                if ($plan['create'] > 0) {
                    $this->make($file, $known, array_column(array_filter($plan['items'], static fn (array $item): bool => $item['action'] === 'create'), 'kind'));
                    $count = static fn (string $kind): int => count(array_filter($plan['items'], static fn (array $item): bool => $item['kind'] === $kind && $item['action'] === 'create'));
                    $this->log->log('setup', 0, 'set_up', new ActivityNote('set_up', [
                        'services' => $count('service'), 'employees' => $count('employee'), 'locations' => $count('location'),
                    ]), actorType: get_current_user_id() > 0 ? 'user' : 'system');
                }

                return $plan;
            });
        } catch (\Throwable $e) {
            Log::error('MinPin setup: ' . $e->getMessage());
            // The options were rolled back in the database, but not in the cache.
            foreach (['alloptions', 'notoptions', self::CURRENCY, self::PRESET] as $key) {
                wp_cache_delete($key, 'options');
            }

            return new WP_Error('minpin_setup_failed', __('Something went wrong and nothing was created. Please try again.', 'minpin'), ['status' => 500]);
        } finally {
            $this->store->rawQuery('SELECT RELEASE_LOCK(%s)', [$lock]);
        }
    }

    /** @param list<string> $errors */
    private static function refusal(array $errors): WP_Error
    {
        return new WP_Error('minpin_setup_invalid', $errors[0], ['status' => 422, 'errors' => $errors]);
    }

    /**
     * What is on the site, the trash left out: name as SetupFile::key() => record.
     *
     * @return array{locations: array<string, Location>, categories: array<string, int>, employees: array<string, Employee>, services: array<string, Service>}
     */
    private function known(): array
    {
        /** @var array<string, Location> $locations */
        $locations = self::byName($this->locations);
        /** @var array<string, Employee> $employees */
        $employees = self::byName($this->employees);
        /** @var array<string, Service> $services */
        $services   = self::byName($this->services);
        $categories = [];
        foreach ($this->categories->findAll() as $category) {
            $categories[SetupFile::key($category->name)] ??= $category->id;
        }

        return ['locations' => $locations, 'categories' => $categories, 'employees' => $employees, 'services' => $services];
    }

    /** @return array<string, EntityInterface> */
    private static function byName(RepositoryInterface $records): array
    {
        $found = [];
        foreach ($records->findAll(['orderby' => 'sort_order ASC']) as $record) {
            if (!($record instanceof Location || $record instanceof Employee || $record instanceof Service) || $record->getStatus() === 'trashed') {
                continue;
            }
            $found[SetupFile::key($record instanceof Service ? $record->getTitle() : $record->getName())] ??= $record;
        }

        return $found;
    }

    /**
     * @param array{locations: array<string, Location>, categories: array<string, int>, employees: array<string, Employee>, services: array<string, Service>} $known
     * @return Plan
     */
    private function planOf(SetupFile $file, array $known): array
    {
        $this->checkReferences($file, $known);
        if ($file->errors() !== []) {
            return ['ok' => false, 'errors' => $file->errors(), 'items' => [], 'notes' => [], 'create' => 0];
        }

        $items = [];
        $notes = [];
        // The details are those of the file: a record that stays may have others.
        $add   = static function (string $kind, string $name, string $details, bool $isNew, string $note = '') use (&$items): void {
            $items[] = ['kind' => $kind, 'name' => $name, 'details' => $isNew ? $details : '', 'action' => $isNew ? 'create' : 'keep', 'note' => $note];
        };

        $currency = ($this->currency)();
        if ($file->currency !== null) {
            $isNew    = $this->mayChangeCurrency($file, $known);
            $currency = $isNew ? $file->currency : $currency;
            $add('currency', $currency, html_entity_decode(Currencies::shared()->symbols()[$currency] ?? ''), $isNew);
            if ($file->currency !== $currency) {
                /* translators: %1$s: currency of the site, %2$s: currency of the file. */
                $notes[] = sprintf(__('This site already uses %1$s, and the file has %2$s. New prices will be saved in %1$s with the same numbers.', 'minpin'), $currency, $file->currency);
            }
        }

        foreach ($file->locations as $row) {
            $add('location', $row['name'], implode(', ', array_filter([$row['address'], $row['city'], $row['phone']])), !isset($known['locations'][SetupFile::key($row['name'])]));
        }
        if ($this->needsOwnLocation($file, $known)) {
            $add('location', $this->siteName, '', true, __('The file has no location, so one gets the name of the site.', 'minpin'));
        }
        foreach ($file->categories as $name) {
            $add('category', $name, '', !isset($known['categories'][SetupFile::key($name)]));
        }

        $busy = [];
        foreach ($file->services as $row) {
            foreach ($row['employees'] as $name) {
                $busy[SetupFile::key($name)] = true;
            }
        }
        $hasNewHours = false;
        foreach ($file->employees as $row) {
            $isNew       = !isset($known['employees'][SetupFile::key($row['name'])]);
            $hasNewHours = $hasNewHours || $isNew;
            $add('employee', $row['name'], $this->hoursText($row['hours']), $isNew, $isNew && !isset($busy[SetupFile::key($row['name'])])
                ? __('Does no service in this file, so customers cannot book them yet.', 'minpin')
                : '');
        }

        $hasDeposit = false;
        foreach ($file->services as $row) {
            $isNew      = !isset($known['services'][SetupFile::key($row['name'])]);
            $newPeople  = array_filter($row['employees'], static fn (string $name): bool => !isset($known['employees'][SetupFile::key($name)]));
            $hasDeposit = $hasDeposit || ($isNew && $row['deposit'] !== null);
            $add('service', $row['name'], $this->serviceText($row, $currency), $isNew, !$isNew && $newPeople !== []
                /* translators: %s: names of employees. */
                ? sprintf(__('Stays as it is, and these new employees will do it too: %s.', 'minpin'), implode(', ', $newPeople))
                : '');
        }

        if ($file->form !== []) {
            $look    = FormLooks::all()[$file->form['look'] ?? FormLooks::DEFAULT]['label'] ?? '';
            $details = implode(', ', array_filter([$look, $file->form['color'] ?? '']));
            $isNew   = $this->hasUntouchedForm();
            $add('form', __('Booking form', 'minpin'), $details, $isNew, $isNew ? '' : __('The form already has its own settings, so its look stays.', 'minpin'));
        }

        if ($hasNewHours) {
            /* translators: %s: time zone, like Europe/Kyiv. */
            $notes[] = sprintf(__('Working hours are in the time zone of this site: %s. You can change it in the general settings of WordPress.', 'minpin'), $this->timezone);
        }
        if ($hasDeposit) {
            $notes[] = __('Deposits are paid online, so switch on a payment method in Settings, Payments.', 'minpin');
        }

        return [
            'ok'     => true,
            'errors' => [],
            'items'  => $items,
            'notes'  => $notes,
            'create' => count(array_filter($items, static fn (array $item): bool => $item['action'] === 'create')),
        ];
    }

    /**
     * Categories, employees and locations may be in the file or on the site.
     *
     * @param array{locations: array<string, mixed>, categories: array<string, mixed>, employees: array<string, mixed>, services: array<string, mixed>} $known
     */
    private function checkReferences(SetupFile $file, array $known): void
    {
        $names = static function (array $names, array $here): array {
            return array_fill_keys(array_map(SetupFile::key(...), $names), true) + $here;
        };
        $locations  = $names(array_column($file->locations, 'name'), $known['locations']);
        $categories = $names($file->categories, $known['categories']);
        $employees  = $names(array_column($file->employees, 'name'), $known['employees']);

        foreach ($file->employees as $i => $row) {
            if ($row['location'] === '') {
                if (count($file->locations) > 1) {
                    $file->failAt('employees', $i, __('“location” is missing: the file has more than one location, so say where this person works.', 'minpin'));
                }
            } elseif (!isset($locations[SetupFile::key($row['location'])])) {
                /* translators: %1$s: name of a record, %2$s: name of a list in the file. */
                $file->failAt('employees', $i, sprintf(__('“%1$s” is not in “%2$s” of the file and not on the site.', 'minpin'), $row['location'], 'locations'));
            }
        }
        foreach ($file->services as $i => $row) {
            if ($row['category'] !== '' && !isset($categories[SetupFile::key($row['category'])])) {
                /* translators: %1$s: name of a record, %2$s: name of a list in the file. */
                $file->failAt('services', $i, sprintf(__('“%1$s” is not in “%2$s” of the file and not on the site.', 'minpin'), $row['category'], 'categories'));
            }
            foreach ($row['employees'] as $name) {
                if ($name !== '' && !isset($employees[SetupFile::key($name)])) {
                    /* translators: %1$s: name of a record, %2$s: name of a list in the file. */
                    $file->failAt('services', $i, sprintf(__('“%1$s” is not in “%2$s” of the file and not on the site.', 'minpin'), $name, 'employees'));
                }
            }
        }
    }

    /**
     * Prices are plain numbers, so the currency is set only while there are none and nobody chose one.
     *
     * @param array{services: array<string, mixed>, ...} $known
     */
    private function mayChangeCurrency(SetupFile $file, array $known): bool
    {
        return $file->currency !== null && $known['services'] === [] && get_option(self::CURRENCY, null) === null;
    }

    /** @param array{locations: array<string, mixed>, employees: array<string, mixed>, ...} $known */
    private function needsOwnLocation(SetupFile $file, array $known): bool
    {
        return $file->locations === [] && $known['locations'] === []
            && array_filter($file->employees, static fn (array $row): bool => !isset($known['employees'][SetupFile::key($row['name'])])) !== [];
    }

    /** The form nobody has changed since the plugin was installed. */
    private function hasUntouchedForm(): bool
    {
        $preset = $this->presets->findDefault();
        if ($preset === null) {
            return true;
        }
        try {
            $normalizer = new PresetNormalizer();

            return $normalizer->normalize($preset->getConfig())->toArray() == $normalizer->normalize(FormLayoutDefaults::fourStep())->toArray();
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    /**
     * @param array{locations: array<string, Location>, categories: array<string, int>, employees: array<string, Employee>, services: array<string, Service>} $known
     * @param list<string> $kinds what the plan has to create
     */
    private function make(SetupFile $file, array $known, array $kinds): void
    {
        $now      = gmdate('Y-m-d H:i:s');
        $currency = $this->mayChangeCurrency($file, $known) ? (string) $file->currency : ($this->currency)();

        $locationIds = array_map(static fn (Location $location): int => (int) $location->getId(), $known['locations']);
        $places      = $file->locations;
        if ($this->needsOwnLocation($file, $known)) {
            $places[] = ['name' => $this->siteName, 'address' => '', 'city' => '', 'phone' => ''];
        }
        foreach ($places as $row) {
            $key = SetupFile::key($row['name']);
            if (!isset($locationIds[$key])) {
                $location = Location::fromRow($row + ['sort_order' => count($locationIds), 'created_at' => $now, 'updated_at' => $now]);
                $this->locations->save($location);
                $locationIds[$key] = (int) $location->getId();
            }
        }

        $categoryIds = $known['categories'];
        foreach ($file->categories as $name) {
            $categoryIds[SetupFile::key($name)] ??= $this->categories->create($name)->id;
        }

        $employeeIds = array_map(static fn (Employee $employee): int => (int) $employee->getId(), $known['employees']);
        $newPeople   = [];
        foreach ($file->employees as $row) {
            $key = SetupFile::key($row['name']);
            if (isset($employeeIds[$key])) {
                continue;
            }
            $locationId = $this->locationOf($row['location'], $file, $known, $locationIds);
            $employee   = Employee::fromRow([
                'name'                => $row['name'],
                'email'               => $row['email'] !== '' ? $row['email'] : null,
                'color'               => self::COLOR,
                'default_location_id' => $locationId,
                'sort_order'          => count($employeeIds),
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
            $this->employees->save($employee);
            $employeeIds[$key] = $newPeople[$key] = (int) $employee->getId();
            $this->schedules->saveSchedule($employeeIds[$key], self::week($row['hours'], $locationId));
        }

        $worksOn = [];
        $order   = count($known['services']);
        foreach ($file->services as $row) {
            $service = $known['services'][SetupFile::key($row['name'])] ?? null;
            $isNew   = $service === null;
            if ($isNew) {
                $service = Service::fromRow($this->serviceRow($row, $categoryIds) + ['sort_order' => $order++, 'created_at' => $now, 'updated_at' => $now], $currency);
                $this->services->save($service);
                $this->links->syncForService((int) $service->getId(), array_map(static fn (string $name): int => $employeeIds[SetupFile::key($name)], $row['employees']));
            }
            foreach ($row['employees'] as $name) {
                $worksOn[SetupFile::key($name)][] = (int) $service->getId();
            }
        }
        // Services that were here before get the new employees; the ones they have stay.
        foreach ($newPeople as $key => $id) {
            $this->links->syncForEmployee($id, $worksOn[$key] ?? []);
        }

        if (in_array('form', $kinds, true)) {
            $this->makeForm($file->form);
        }
        if (in_array('currency', $kinds, true)) {
            update_option(self::CURRENCY, $currency);
        }
    }

    /**
     * @param array{locations: array<string, Location>, ...} $known
     * @param array<string, int> $ids
     */
    private function locationOf(string $name, SetupFile $file, array $known, array $ids): int
    {
        if ($name !== '') {
            return $ids[SetupFile::key($name)];
        }
        if ($file->locations !== []) {
            return $ids[SetupFile::key($file->locations[0]['name'])];
        }
        foreach ($known['locations'] as $location) {
            if ($location->getStatus() === 'published') {
                return (int) $location->getId();
            }
        }

        return (int) reset($ids);
    }

    /**
     * @param list<array{days: list<int>, start: int, end: int, breaks: list<array{int, int}>}> $hours
     * @return list<array<string, mixed>>
     */
    private static function week(array $hours, int $locationId): array
    {
        $entries = [];
        foreach ($hours as $shift) {
            foreach ($shift['days'] as $day) {
                foreach ([['work', $shift['start'], $shift['end']], ...array_map(static fn (array $break): array => ['break', ...$break], $shift['breaks'])] as [$type, $start, $end]) {
                    $entries[] = [
                        'day_of_week' => $day,
                        'location_id' => $locationId,
                        'start_time'  => self::time($start) . ':00',
                        'end_time'    => self::time($end) . ':00',
                        'type'        => $type,
                    ];
                }
            }
        }

        return $entries;
    }

    /**
     * @param array{name: string, category: string, description: string, duration: int, price: string, deposit: array{type: string, amount: string}|null, capacity: int, before: int, after: int, employees: list<string>} $row
     * @param array<string, int> $categoryIds
     * @return array<string, mixed>
     */
    private function serviceRow(array $row, array $categoryIds): array
    {
        return [
            'title'              => $row['name'],
            'description'        => $row['description'],
            'category_id'        => $row['category'] === '' ? null : $categoryIds[SetupFile::key($row['category'])],
            'duration'           => $row['duration'],
            'price'              => $row['price'],
            'buffer_time_before' => $row['before'],
            'buffer_time_after'  => $row['after'],
            'min_capacity'       => 1,
            'max_capacity'       => $row['capacity'],
            'is_group_service'   => $row['capacity'] > 1,
            'multiply_price'     => $row['capacity'] > 1,
            'deposit_type'       => $row['deposit']['type'] ?? 'disabled',
            'deposit_amount'     => $row['deposit']['amount'] ?? '0.00',
        ];
    }

    /**
     * A form of its own next to the first one, which stays as a way back.
     *
     * @param array{look?: string, color?: string} $design
     */
    private function makeForm(array $design): void
    {
        for ($slug = 'setup', $n = 2; $this->presets->findBySlug($slug) !== null; $n++) {
            $slug = "setup-{$n}";
        }
        $preset = new FormPreset();
        $preset->setSlug($slug);
        $preset->setTitle(__('My booking form', 'minpin'));
        $preset->setConfig((new PresetNormalizer())->normalize(['design' => $design] + FormLayoutDefaults::fourStep())->toArray());
        $this->presets->save($preset);
        update_option(self::PRESET, (int) $preset->getId());
    }

    /** @param list<array{days: list<int>, start: int, end: int, breaks: list<array{int, int}>}> $hours */
    private function hoursText(array $hours): string
    {
        global $wp_locale;
        $names = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
        if (isset($wp_locale) && is_object($wp_locale)) {
            $names = array_map(static fn (int $day): string => $wp_locale->get_weekday_abbrev($wp_locale->get_weekday($day)), range(0, 6));
        }
        $text = [];
        foreach ($hours as $shift) {
            // From Monday, and neighbours together: Mon–Fri.
            $days = array_map(static fn (int $day): int => ($day + 6) % 7, $shift['days']);
            sort($days);
            $runs = [];
            foreach ($days as $day) {
                $last = array_key_last($runs);
                if ($last !== null && $runs[$last][1] === $day - 1) {
                    $runs[$last][1] = $day;
                } else {
                    $runs[] = [$day, $day];
                }
            }
            $name = static fn (int $day): string => $names[($day + 1) % 7];
            $line = implode(', ', array_map(static fn (array $run): string => $run[0] === $run[1] ? $name($run[0]) : $name($run[0]) . '–' . $name($run[1]), $runs))
                . ' ' . self::time($shift['start']) . '–' . self::time($shift['end']);
            if ($shift['breaks'] !== []) {
                /* translators: %s: times of the breaks, like "13:00–14:00". */
                $line .= ' ' . sprintf(__('(break %s)', 'minpin'), implode(', ', array_map(static fn (array $break): string => self::time($break[0]) . '–' . self::time($break[1]), $shift['breaks'])));
            }
            $text[] = $line;
        }

        return implode('; ', $text);
    }

    /** @param array{category: string, duration: int, price: string, deposit: array{type: string, amount: string}|null, capacity: int, before: int, after: int, employees: list<string>, ...} $row */
    private function serviceText(array $row, string $currency): string
    {
        $parts = [
            $row['category'],
            /* translators: %d: number of minutes. */
            sprintf(__('%d min', 'minpin'), $row['duration']),
            bccomp($row['price'], '0', 2) === 0 ? __('Free', 'minpin') : "{$row['price']} {$currency}",
        ];
        if ($row['deposit'] !== null) {
            /* translators: %s: amount or percentage. */
            $parts[] = sprintf(__('deposit %s', 'minpin'), $row['deposit']['type'] === 'fixed'
                ? "{$row['deposit']['amount']} {$currency}"
                : preg_replace('/\.?0+$/', '', $row['deposit']['amount']) . '%');
        }
        if ($row['capacity'] > 1) {
            /* translators: %d: number of people. */
            $parts[] = sprintf(__('up to %d people, price for each', 'minpin'), $row['capacity']);
        }
        if ($row['before'] > 0) {
            /* translators: %d: number of minutes. */
            $parts[] = sprintf(__('%d min free before', 'minpin'), $row['before']);
        }
        if ($row['after'] > 0) {
            /* translators: %d: number of minutes. */
            $parts[] = sprintf(__('%d min free after', 'minpin'), $row['after']);
        }

        return implode(' · ', array_filter([...$parts, implode(', ', $row['employees'])]));
    }

    private static function time(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
