<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Setup;

use WP_CLI;
use WP_Error;

/** `wp minpin setup`, loaded only by WP-CLI. */
final class SetupCommand
{
    /** @param \Closure(): SiteSetup $setup */
    public function __construct(private readonly \Closure $setup)
    {
    }

    /**
     * Creates services, employees, working hours and the look of the form from a setup file.
     *
     * Records are matched by name. What is on the site already is not changed, so a file can be used again.
     * Everything is created, or nothing if there is a mistake.
     *
     * ## OPTIONS
     *
     * <file>
     * : Path of the JSON file, or - to read it from the standard input.
     * The word "schema" prints the JSON Schema of the file, and "prompt" prints the request for an AI that writes it.
     *
     * [--dry-run]
     * : Check the file and show what would be created. Changes nothing.
     *
     * [--format=<format>]
     * : How to print the result.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     * ---
     *
     * ## EXAMPLES
     *
     *     wp minpin setup schema
     *     wp minpin setup prompt
     *     wp minpin setup salon.json --dry-run
     *     cat salon.json | wp minpin setup - --format=json
     *
     * @param list<string>         $args
     * @param array<string, mixed> $options
     */
    public function __invoke(array $args, array $options): void
    {
        $path = $args[0] ?? '';
        if ($path === 'schema' || $path === 'prompt') {
            WP_CLI::line(rtrim($path === 'schema' ? SetupDocs::schema() : SetupDocs::prompt()));

            return;
        }
        if ($path !== '-' && !is_file($path)) {
            WP_CLI::error(sprintf('There is no file "%s".', $path));
        }
        $text = file_get_contents($path === '-' ? 'php://stdin' : $path, length: SetupFile::MAX_BYTES + 1);
        if ($text === false) {
            WP_CLI::error(sprintf('The file "%s" cannot be read.', $path));
        }

        $isDry  = !empty($options['dry-run']);
        $setup  = ($this->setup)();
        $result = $isDry ? $setup->plan($text) : $setup->apply($text);
        if ($result instanceof WP_Error) {
            $errors = $result->get_error_data()['errors'] ?? null;
            $result = ['ok' => false, 'errors' => is_array($errors) ? $errors : [$result->get_error_message()], 'items' => [], 'notes' => [], 'create' => 0];
        }

        if (($options['format'] ?? 'table') === 'json') {
            WP_CLI::line((string) wp_json_encode($result + ['applied' => !$isDry && $result['ok']], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            if (!$result['ok']) {
                WP_CLI::halt(1);
            }

            return;
        }
        if (!$result['ok']) {
            foreach ($result['errors'] as $error) {
                WP_CLI::line("- {$error}");
            }
            WP_CLI::error('Nothing was created. Correct the file and try again.');
        }
        if ($result['items'] !== []) {
            \WP_CLI\Utils\format_items('table', $result['items'], ['action', 'kind', 'name', 'details', 'note']);
        }
        foreach ($result['notes'] as $note) {
            WP_CLI::line("* {$note}");
        }
        WP_CLI::success(match (true) {
            $result['create'] === 0 => 'Everything in the file is on the site already.',
            $isDry                  => "The file is correct. To create: {$result['create']}. Nothing was changed.",
            default                 => "Created: {$result['create']}.",
        });
    }
}
