<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\FormFields;

use MinPin\WordPress\Reference\Countries;

/** One question (or a heading, or a paragraph) an add-on puts into the booking form. */
final class FormField
{
    private const CHOICES = ['select', 'radio', 'checkboxes'];
    private const TEXTS   = ['heading', 'paragraph'];
    private const TYPES   = ['text', 'textarea', 'number', 'date', 'phone', 'email', 'birthdate', 'country', 'checkbox', 'file', ...self::CHOICES, ...self::TEXTS];

    /** What a short text has to be like. The same patterns as in the form: core/addon-fields.js. */
    private const FORMATS = [
        'digits'   => '/^\d+$/D',
        'postcode' => '/^(?=.*\d)[A-Z\d][A-Z\d -]{1,8}[A-Z\d]$/iD',
    ];

    private const MAX_LINE = 200;
    private const MAX_TEXT = 2000;

    /**
     * @param array<int|string, string> $options label by value
     * @param list<int> $serviceIds the services the field is for; empty: for any
     */
    private function __construct(
        public readonly string $name,
        public readonly string $type,
        private readonly string $label,
        private readonly string $help,
        private readonly string $placeholder,
        private readonly string $format,
        public readonly bool $required,
        public readonly int $order,
        private readonly int $maxLength,
        private readonly array $options,
        private readonly array $serviceIds,
        private readonly ?FileRules $files,
    ) {
    }

    /** Null when the add-on declared the field wrongly. */
    public static function of(string $name, mixed $definition): ?self
    {
        if (!is_array($definition)) {
            return null;
        }
        $type     = $definition['type'] ?? null;
        $label    = $definition['label'] ?? null;
        $help     = $definition['help'] ?? '';
        $options  = $definition['options'] ?? [];
        $services = $definition['services'] ?? [];
        $hint     = $definition['placeholder'] ?? '';
        $format   = $definition['format'] ?? '';
        if (!in_array($type, self::TYPES, true)
            || !is_string($label) || $label === ''
            || !is_string($help) || !is_string($hint)
            || ($format !== '' && ($type !== 'text' || !is_string($format) || !isset(self::FORMATS[$format])))
            || !is_array($options) || array_filter($options, 'is_string') !== $options || array_key_exists('', $options)
            || (in_array($type, self::CHOICES, true) && $options === [])
            || !is_array($services) || array_filter($services, 'is_numeric') !== $services
        ) {
            return null;
        }
        $files = $type === 'file' ? FileRules::of($definition) : null;
        if ($type === 'file' && $files === null) {
            return null;
        }
        $longest = $type === 'textarea' ? self::MAX_TEXT : self::MAX_LINE;

        return new self(
            $name,
            $type,
            $label,
            $help,
            $hint,
            $format,
            (bool) ($definition['required'] ?? false),
            (int) ($definition['order'] ?? 10),
            min($longest, max(1, (int) ($definition['max_length'] ?? $longest))),
            match (true) {
                in_array($type, self::CHOICES, true) => $options,
                $type === 'country'                  => Countries::shared()->all(),
                default                              => [],
            },
            array_values(array_map('intval', $services)),
            $files,
        );
    }

    /** @param int[] $serviceIds the services of the booking */
    public function isAsked(array $serviceIds): bool
    {
        return !in_array($this->type, self::TEXTS, true)
            && ($this->serviceIds === [] || array_intersect($this->serviceIds, $serviceIds) !== []);
    }

    /**
     * The answer the add-on gets: a string, true or false for a checkbox, a list of values for
     * checkboxes, a list of keys for files; null when there is none.
     *
     * @return array{string|bool|list<string>|null, string|null} the answer and what is wrong with it
     */
    public function check(mixed $sent): array
    {
        if ($this->type === 'checkbox') {
            return is_bool($sent ?? false) ? [$sent ?? false, null] : self::wrong();
        }
        if ($this->type === 'checkboxes') {
            return $this->checkChoices($sent ?? []);
        }
        if ($this->files !== null) {
            return $this->files->check($sent, $this->name);
        }
        if ($sent === null) {
            return [null, null];
        }
        if ((!is_string($sent) && !is_int($sent) && !is_float($sent)) || !mb_check_encoding((string) $sent, 'UTF-8')) {
            return self::wrong();
        }
        $text = $this->type === 'textarea'
            ? str_replace(["\r\n", "\r"], "\n", (string) $sent)
            : (string) preg_replace('/\s+/u', ' ', (string) $sent);
        $text = trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text));
        if ($text === '') {
            return [null, null];
        }

        return match ($this->type) {
            'number' => preg_match('/^-?\d{1,15}([.,]\d{1,6})?$/D', $text) === 1
                ? [str_replace(',', '.', $text), null]
                : [null, __('Enter a number', 'minpin')],
            'date' => self::isDate($text) ? [$text, null] : [null, __('Enter a date', 'minpin')],
            // A day of leeway: somewhere it is already tomorrow.
            'birthdate' => self::isDate($text) && $text >= '1900-01-01' && $text <= gmdate('Y-m-d', time() + 86400)
                ? [$text, null]
                : [null, __('Enter a date of birth', 'minpin')],
            'email' => strlen($text) <= self::MAX_LINE && filter_var($text, FILTER_VALIDATE_EMAIL) !== false
                ? [$text, null]
                : [null, __('Invalid email address', 'minpin')],
            // The same rule as in the form: core/validators.js.
            'phone' => preg_match('/^[+\d(][\d\s\-().]{6,39}$/D', $text) === 1
                ? [$text, null]
                : [null, __('Invalid phone number', 'minpin')],
            'select', 'radio', 'country' => array_key_exists($text, $this->options) ? [$text, null] : self::wrong(),
            default => $this->checkText($text),
        };
    }

    /** @return array<string, mixed> for the scripts of the form */
    public function toArray(): array
    {
        $options = [];
        foreach ($this->options as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => $label];
        }

        return [
            'name'       => $this->name,
            'type'       => $this->type,
            'label'      => $this->label,
            'help'       => $this->help,
            'placeholder' => $this->placeholder,
            'format'     => $this->format,
            'required'   => $this->required,
            'max_length' => $this->maxLength,
            'options'    => $options,
            'services'   => $this->serviceIds,
        ] + ($this->files === null ? [] : ['file' => $this->files->toArray()]);
    }

    /** @return array{string|null, string|null} */
    private function checkText(string $text): array
    {
        if (mb_strlen($text, 'UTF-8') > $this->maxLength) {
            /* translators: %d: number of characters. */
            return [null, sprintf(__('Use at most %d characters', 'minpin'), $this->maxLength)];
        }
        // What a browser reads as the start of a tag; "2 < 3" and "<3" are plain text.
        if (preg_match('~<[a-z/!?]~i', $text) === 1) {
            return [null, __('HTML tags are not allowed here', 'minpin')];
        }

        if ($this->format !== '' && preg_match(self::FORMATS[$this->format], $text) !== 1) {
            return [null, $this->format === 'digits' ? __('Use digits only', 'minpin') : __('Enter a postal code', 'minpin')];
        }

        return [$text, null];
    }

    private static function isDate(string $text): bool
    {
        return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $text, $d) === 1 && checkdate((int) $d[2], (int) $d[3], (int) $d[1]);
    }

    /** @return array{list<string>|null, string|null} */
    private function checkChoices(mixed $sent): array
    {
        if (!is_array($sent)) {
            return self::wrong();
        }
        foreach ($sent as $value) {
            if ((!is_string($value) && !is_int($value)) || !array_key_exists($value, $this->options)) {
                return self::wrong();
            }
        }
        $chosen = array_values(array_unique(array_map('strval', $sent)));

        return [$chosen === [] ? null : $chosen, null];
    }

    /** @return array{null, string} */
    private static function wrong(): array
    {
        return [null, __('Choose one of the offered answers', 'minpin')];
    }
}
