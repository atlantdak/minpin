<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails\Design;

/** The saved email design; a site that has not saved one has the standard style. */
final class EmailDesignOption
{
    public const NAME = 'minpin_email_design';

    /** @var \Closure(string, mixed): mixed */
    private readonly \Closure $read;

    /** @var \Closure(string, mixed): mixed result unused */
    private readonly \Closure $write;

    /**
     * @param (\Closure(string, mixed): mixed)|null $read  name, default; null → get_option()
     * @param (\Closure(string, mixed): mixed)|null $write name, value; null → update_option()
     */
    public function __construct(?\Closure $read = null, ?\Closure $write = null)
    {
        $this->read  = $read ?? static fn (string $name, mixed $default): mixed => get_option($name, $default);
        $this->write = $write ?? static fn (string $name, mixed $value): bool => update_option($name, $value);
    }

    public function exists(): bool
    {
        return is_array(($this->read)(self::NAME, null));
    }

    /** @return array<string, mixed> every design_* key; the button label is '' for the standard words */
    public function get(): array
    {
        $saved = ($this->read)(self::NAME, null);
        if (is_array($saved)) {
            return EmailDesign::normalizeAll($saved);
        }

        return $this->standard(EmailDesign::DEFAULTS);
    }

    /** @param array<string, mixed> $values */
    public function set(array $values): void
    {
        $this->keepColors();
        ($this->write)(self::NAME, EmailDesign::normalizeAll($values));
    }

    /** Saves the design as emails have it now: from then on a change of one part changes nothing else. */
    public function keep(): void
    {
        if (!$this->exists()) {
            $this->set($this->get());
        }
    }

    /** The design together with the colors, which keep their own options. */
    public function design(): EmailDesign
    {
        $colors = [];
        foreach ($this->colorDefaults() as $key => $default) {
            $colors[$key] = ($this->read)('minpin_' . $key, $default);
        }

        return new EmailDesign($this->get(), $colors);
    }

    /** @return array<string, string> email_*_color => the color emails have while the option is missing */
    public function colorDefaults(): array
    {
        return $this->exists()
            ? EmailDesign::COLOR_DEFAULTS
            : $this->standard(EmailDesign::COLOR_DEFAULTS);
    }

    /** A saved design has its colors next to it: their defaults are not those of the standard style. */
    private function keepColors(): void
    {
        foreach ($this->exists() ? [] : $this->colorDefaults() as $key => $color) {
            if (($this->read)('minpin_' . $key, null) === null) {
                ($this->write)('minpin_' . $key, $color);
            }
        }
    }

    /**
     * @template T of array<string, mixed>
     * @param T $defaults
     * @return T the same keys in the standard style
     */
    private function standard(array $defaults): array
    {
        return array_merge($defaults, array_intersect_key((new EmailDesignPresets())->values(EmailDesignPresets::STANDARD), $defaults));
    }
}
