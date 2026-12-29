<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\FormFields;

use MinPin\Core\Addons\AddonHook;
use MinPin\Core\Log;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;

/**
 * Questions that add-ons put into the booking form. Described in docs/addons/extension-points.md.
 *
 * Filter minpin_form_fields: array<string, array{
 *     fields: array<string, array<string, mixed>>, save: callable(Booking, array<string, mixed>): mixed
 * }> by the name of the add-on.
 */
final class FormFields
{
    public const FILTER = 'minpin_form_fields';

    /** @return list<array<string, mixed>> for the scripts, in the order of the form */
    public function toArray(): array
    {
        $fields = array_merge([], ...array_column($this->addons(), 'fields'));
        usort($fields, static fn (FormField $a, FormField $b): int => $a->order <=> $b->order);

        return array_map(static fn (FormField $field): array => $field->toArray(), $fields);
    }

    /**
     * @param mixed $sent       answers by the name of the field, as they came in the request
     * @param int[] $serviceIds the services of the booking
     * @param bool  $strict     required questions must be answered
     */
    public function accept(mixed $sent, array $serviceIds, bool $strict): FormAnswers|WP_Error
    {
        $left = $sent ?? [];
        if (!is_array($left)) {
            return ErrorFactory::custom('rest_invalid_param', 'form_fields must be an object.', 400, ['params' => ['form_fields']]);
        }

        $accepted = [];
        $errors   = [];
        foreach ($this->addons() as $addon => ['fields' => $fields, 'save' => $save]) {
            $answers = [];
            foreach ($fields as $field) {
                if (!$field->isAsked($serviceIds)) {
                    continue;
                }
                [$answer, $error] = $field->check($left[$field->name] ?? null);
                unset($left[$field->name]);
                if ($error === null && $strict && $field->required && ($answer === null || $answer === false)) {
                    $error = __('This field is required', 'minpin');
                }
                if ($error !== null) {
                    $errors[$field->name] = $error;
                }
                $answers[$field->name] = $answer;
            }
            if ($answers !== []) {
                $accepted[$addon] = ['answers' => $answers, 'save' => $save];
            }
        }
        if ($left === [] && $errors === []) {
            return new FormAnswers($accepted);
        }

        // The fields go along: a form from a page cache may have others.
        return ErrorFactory::custom(
            'minpin_form_fields_invalid',
            $left === []
                ? __('Some answers are missing or wrong. Please check them.', 'minpin')
                : __('The form has changed since you opened it. Please check your answers and send it again.', 'minpin'),
            400,
            [
                'params' => array_map(static fn (int|string $name): string => "form_fields.{$name}", [...array_keys($errors), ...array_keys($left)]),
                'errors' => (object) $errors,
                'fields' => $this->toArray(),
            ],
        );
    }

    /**
     * What is declared wrongly is left out and named in the log: a visitor could not repair it.
     *
     * @return array<string, array{fields: list<FormField>, save: callable}>
     */
    private function addons(): array
    {
        $out   = [];
        $taken = [];
        foreach (AddonHook::read(self::FILTER) ?? [] as $addon => $entry) {
            if (!AddonHook::isName($addon) || !is_array($entry) || !is_array($entry['fields'] ?? null) || !is_callable($entry['save'] ?? null)) {
                Log::error('MinPin: ' . self::FILTER . " has a wrong entry \"{$addon}\"");
                continue;
            }
            $fields = [];
            foreach ($entry['fields'] as $name => $definition) {
                $field = AddonHook::isName($name) && !isset($taken[$name]) ? FormField::of((string) $name, $definition) : null;
                if ($field === null) {
                    Log::error('MinPin: ' . self::FILTER . " has a wrong or repeated field \"{$name}\" of \"{$addon}\"");
                    continue;
                }
                $taken[$name] = true;
                $fields[]     = $field;
            }
            $out[(string) $addon] = ['fields' => $fields, 'save' => $entry['save']];
        }

        return $out;
    }
}
