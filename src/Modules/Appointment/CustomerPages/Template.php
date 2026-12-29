<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerPages;

/** Prints templates/customer/<name>.php; a theme may replace it with minpin/customer/<name>.php. */
final class Template
{
    /** @param array<string, mixed> $args variables of the template, not escaped */
    public static function render(string $name, array $args = []): string
    {
        $file = locate_template("minpin/customer/{$name}.php") ?: dirname(__DIR__, 4) . "/templates/customer/{$name}.php";

        ob_start();
        (static function (string $__file, array $__args): void {
            extract($__args, EXTR_SKIP);
            require $__file;
        })($file, $args);

        return trim((string) ob_get_clean());
    }
}
