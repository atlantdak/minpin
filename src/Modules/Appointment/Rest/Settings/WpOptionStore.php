<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings;

class WpOptionStore implements OptionStoreInterface
{
    public function get(string $key, mixed $default = null): mixed
    {
        return function_exists('get_option') ? get_option($key, $default) : $default;
    }

    /**
     * Never passes `autoload`: an explicit `false` would switch an existing
     * option to autoload=off whenever its value changes. Leaving it out keeps
     * the autoload the option already has (options read on every request stay autoloaded).
     */
    public function set(string $key, mixed $value): void
    {
        if (function_exists('update_option')) {
            update_option($key, $value);
        }
    }

    public function delete(string $key): void
    {
        if (function_exists('delete_option')) {
            delete_option($key);
        }
    }
}
