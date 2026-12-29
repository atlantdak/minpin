<?php

declare(strict_types=1);

namespace MinPin\WordPress\Uninstall;

use MinPin\Core\Schema\SchemaManager;

/**
 * Erases what MinPin stored on the current site when the plugin is deleted, if the site
 * administrator asked for it (Settings → Developer). Off by default: the data stays.
 */
final class SiteDataEraser
{
    /** 1 when the administrator turned erasing on. */
    public const OPTION = 'minpin_erase_data_on_uninstall';

    public function __construct(private readonly SchemaManager $schemaManager)
    {
    }

    /** @return bool whether the current site no longer holds MinPin data */
    public function eraseIfAsked(): bool
    {
        if (!get_option(self::OPTION, false)) {
            // A network site that never ran MinPin has no tables.
            return get_option('minpin_table_version_minpin_bookings', false) === false;
        }

        foreach (StoredData::CRON_HOOKS as $hook) {
            wp_unschedule_hook($hook);
        }
        $this->schemaManager->dropAll();

        foreach (StoredData::transients() as $name) {
            delete_transient($name);
        }
        foreach (StoredData::options() as $name) {
            delete_option($name);
        }
        // Last: if the request dies on the way, deleting the plugin again continues.
        delete_option(self::OPTION);

        return true;
    }

    /** User meta has no site: call only when no site of the network keeps its data. */
    public static function eraseUserMeta(): void
    {
        foreach (StoredData::USER_META as $key) {
            delete_metadata('user', 0, $key, '', true);
        }
    }
}
