<?php

declare(strict_types=1);

namespace MinPin\WordPress\Reference;

/** Countries in the language of the request. */
final class Countries
{
    private static ?self $shared = null;

    /** @var array<string, string> */
    private array $countries = [];

    /** One list per request, so the minpin_countries filter runs once. */
    public static function shared(): self
    {
        return self::$shared ??= new self();
    }

    /** @return array<string, string> code => name */
    public function all(): array
    {
        if ($this->countries === []) {
            $this->countries = apply_filters('minpin_countries', LocalizedNames::countries());
        }

        return $this->countries;
    }

    /** '' for an unknown code. */
    public function name(string $code): string
    {
        return $this->all()[$code] ?? '';
    }

    /** '' for an unknown name. */
    public function code(string $name): string
    {
        return (string) array_search($name, $this->all(), true);
    }
}
