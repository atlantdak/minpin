<?php

declare(strict_types=1);

namespace MinPin\Core\Customers;

use MinPin\Core\Addons\AddonHook;

/**
 * The add-ons whose data goes with a customer: into the export, and away with an erase or a hard delete.
 * A broken add-on stops none of these, but the result names it.
 */
final class CustomerDataParticipants
{
    /**
     * Filter: array<string, array{
     *     label: string,
     *     export: callable(Customer): list<array<string, string|int|float|bool|null>>,
     *     erase: callable(Customer): mixed
     * }> by the name of the add-on. An exception, a WP_Error or false from erase() is a failure.
     */
    public const FILTER = 'minpin_customer_data_participants';

    /** @return array<string, array{label: string, records: list<array<string, string|int|float|bool|null>>, failed: bool}> */
    public function export(Customer $customer): array
    {
        $out = [];
        foreach ($this->all() as $name => $participant) {
            $records = null;
            try {
                $records = $this->records($participant['export'](clone $customer));
            } catch (\Throwable $e) {
                AddonHook::report(self::FILTER . " export of {$name}", $e);
            }
            $out[$name] = ['label' => $participant['label'], 'records' => $records ?? [], 'failed' => $records === null];
        }

        return $out;
    }

    /** @return list<string> labels of the add-ons that did not erase their data */
    public function erase(Customer $customer): array
    {
        $failed = [];
        foreach ($this->all() as $name => $participant) {
            try {
                $answer = $participant['erase'](clone $customer);
                if ($answer === false || $answer instanceof \WP_Error) {
                    throw new \RuntimeException('The add-on answered with an error.');
                }
            } catch (\Throwable $e) {
                AddonHook::report(self::FILTER . " erase of {$name}", $e);
                $failed[] = $participant['label'];
            }
        }

        return $failed;
    }

    /**
     * A wrong entry stays in the list and fails when it is called: skipped, it would leave
     * personal data behind unnoticed.
     *
     * @return array<string, array{label: string, export: callable, erase: callable}>
     */
    private function all(): array
    {
        $broken  = static function (): never { // PHP 8.1 refuses "never" on an arrow function
            throw new \UnexpectedValueException('The add-on is registered wrongly.');
        };
        $entries = AddonHook::read(self::FILTER);
        if ($entries === null) {
            return ['unknown' => ['label' => __('Unknown add-on', 'minpin'), 'export' => $broken, 'erase' => $broken]];
        }

        $out = [];
        foreach ($entries as $name => $entry) {
            $entry = is_array($entry) && AddonHook::isName($name) ? $entry : [];
            $label = $entry['label'] ?? null;
            $out[(string) $name] = [
                'label'  => is_string($label) && $label !== '' ? $label : (string) $name,
                'export' => is_callable($entry['export'] ?? null) ? $entry['export'] : $broken,
                'erase'  => is_callable($entry['erase'] ?? null) ? $entry['erase'] : $broken,
            ];
        }

        return $out;
    }

    /** @return list<array<string, string|int|float|bool|null>> */
    private function records(mixed $records): array
    {
        if (!is_array($records)) {
            throw new \UnexpectedValueException('Not a list of records.');
        }
        foreach ($records as $record) {
            if (!is_array($record) || array_filter($record, static fn (mixed $value): bool => $value !== null && !is_scalar($value)) !== []) {
                throw new \UnexpectedValueException('Not a record of plain values.');
            }
        }

        return array_values($records);
    }
}
