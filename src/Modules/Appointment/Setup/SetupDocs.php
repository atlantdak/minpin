<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Setup;

use MinPin\WordPress\Brand\Brand;

/** What an AI has to know to write a setup file. Both texts are in English, for any AI. */
final class SetupDocs
{
    /** The request for the AI. The description of the business goes after its last line. */
    public static function prompt(): string
    {
        return str_replace('{name}', Brand::name(), self::file('prompt.txt'));
    }

    /** JSON Schema of the file. */
    public static function schema(): string
    {
        return self::file('setup.schema.json');
    }

    private static function file(string $name): string
    {
        return trim((string) file_get_contents(__DIR__ . '/' . $name)) . "\n";
    }
}
