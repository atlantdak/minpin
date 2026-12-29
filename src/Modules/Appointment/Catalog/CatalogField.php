<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Catalog;

/** One setting of a catalogue block. The same description serves the block, its panel and the shortcode. */
final class CatalogField
{
    public const TOGGLE = 'toggle';
    public const SELECT = 'select';
    public const NUMBER = 'number';
    public const TEXT   = 'text';
    /** One record; $source says of what: services, employees, locations, categories. */
    public const RECORD = 'record';
    public const RECORDS = 'records';

    /**
     * @param array<string, string>      $options label by value, for SELECT
     * @param array<string, list<mixed>> $when    the panel shows the field only while another one has one of these values
     */
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly string $panel,
        public readonly string $label,
        public readonly mixed $default,
        public readonly array $options = [],
        public readonly int $min = 0,
        public readonly int $max = 100,
        public readonly string $source = '',
        public readonly ?string $help = null,
        public readonly array $when = [],
    ) {
    }

    /** What the block or the shortcode gave, or the default when it makes no sense. */
    public function clean(mixed $value): mixed
    {
        return match ($this->type) {
            self::TOGGLE => is_scalar($value)
                ? filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $this->default
                : $this->default,
            self::SELECT => is_scalar($value) && isset($this->options[(string) $value]) ? (string) $value : $this->default,
            self::NUMBER => is_numeric($value) ? max($this->min, min($this->max, (int) $value)) : $this->default,
            self::TEXT   => is_scalar($value) ? trim(wp_strip_all_tags((string) $value)) : $this->default,
            self::RECORD => is_numeric($value) ? max(0, (int) $value) : 0,
            self::RECORDS => self::ids($value),
        };
    }

    /** @return array<string, mixed> The attribute of the block. */
    public function attribute(): array
    {
        $type = match ($this->type) {
            self::TOGGLE               => ['type' => 'boolean'],
            self::NUMBER, self::RECORD => ['type' => 'integer'],
            self::RECORDS              => ['type' => 'array', 'items' => ['type' => 'integer']],
            default                    => ['type' => 'string'],
        };

        return $type + ['default' => $this->default];
    }

    /** @return array<string, mixed> For the panel of the editor. */
    public function toArray(): array
    {
        return [
            'name'    => $this->name,
            'type'    => $this->type,
            'panel'   => $this->panel,
            'label'   => $this->label,
            'help'    => $this->help,
            'options' => array_map(
                static fn (string|int $value, string $label): array => ['value' => (string) $value, 'label' => $label],
                array_keys($this->options),
                array_values($this->options),
            ),
            'min'     => $this->min,
            'max'     => $this->max,
            'source'  => $this->source,
            'when'    => (object) $this->when,
        ];
    }

    /** @return list<int> */
    private static function ids(mixed $value): array
    {
        $ids = is_array($value) ? $value : explode(',', is_scalar($value) ? (string) $value : '');
        $ids = array_filter(array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $ids), static fn (int $id): bool => $id > 0);

        return array_values(array_unique($ids));
    }
}
