<?php
// src/WordPress/Preferences/UserPreferencesRepository.php
declare(strict_types=1);

namespace MinPin\WordPress\Preferences;

final class UserPreferencesRepository
{
    private const META_KEY = 'minpin_user_preferences';

    /**
     * Keys whose value MUST reach the client as a JSON object, never an array.
     *
     * The round-trip loses the distinction: wp_json_encode() writes an empty
     * map as `{}`, json_decode($raw, true) reads it back as an empty PHP
     * array, and the next encode emits `[]`. The boot payload types listPrefs
     * as a record, Zod rejects an array with "Expected object, received
     * array", readBootPayload() throws and the admin renders "MinPin couldn't
     * start". One saved preference was enough to brick the whole SPA.
     *
     * PreferencesContributor guards the top-level object the same way; this is
     * the same hazard one level down.
     */
    private const OBJECT_KEYS = ['listPrefs'];

    /** @return array<string, mixed> */
    public function get(int $userId): array
    {
        $raw = \get_user_meta($userId, self::META_KEY, true);

        if ($raw === '' || $raw === false || $raw === null) {
            return UserPreferencesSchema::defaults();
        }

        $stored = is_string($raw) ? (json_decode($raw, true) ?: []) : (array) $raw;

        // Defensive: a malformed meta value can decode to a numerically
        // indexed (list) array. array_merge() with the assoc defaults would then
        // append those numeric entries, and the result could JSON-encode as an
        // array — which fails the strict object schema for userPreferences in the
        // boot payload. Discard a list and fall back to defaults only.
        if (!is_array($stored) || array_is_list($stored)) {
            $stored = [];
        }

        // Validate each stored field independently and keep only the valid ones,
        // so a corrupted field value (e.g. density => 'huge') can never
        // override a default with a value that would fail the boot-payload
        // schema. sanitize() throws on the first invalid field, so we run it
        // per-field and silently drop the bad ones (the default is used).
        $clean = [];
        foreach ($stored as $key => $value) {
            // Saved views are checked one by one: a single view that no longer validates (say a
            // BookingStatus renamed later) must not drop every other view with it — the next save
            // would make that loss permanent. Writes stay strict (update() sanitizes the patch whole).
            if ($key === 'bookingsSavedViews' && is_array($value) && array_is_list($value)) {
                $clean[$key] = self::readableSavedViews($value);
                continue;
            }

            try {
                foreach (UserPreferencesSchema::sanitize([$key => $value]) as $k => $v) {
                    $clean[$k] = $v;
                }
            } catch (\InvalidArgumentException) {
                // invalid field — skip; the default for this key is used
            }
        }

        return self::coerceObjectShapes(array_merge(UserPreferencesSchema::defaults(), $clean));
    }

    /**
     * Read current, merge patch, sanitize, write back.
     * Throws InvalidArgumentException on invalid patch values.
     *
     * @param array<string, mixed> $patch
     * @return array<string, mixed> The new merged preferences
     */
    public function update(int $userId, array $patch): array
    {
        $sanitized = UserPreferencesSchema::sanitize($patch);
        $current = $this->get($userId);
        // Coerce again after the merge: the patch itself can carry `[]` for a
        // map key, which would overwrite the already-coerced current value.
        $merged = self::coerceObjectShapes(array_merge($current, $sanitized));

        // update_metadata() runs wp_unslash() on the value. Without wp_slash()
        // every JSON escape is stripped: `·` becomes `u00b7`, and a `"` or
        // `\` in a view label leaves invalid JSON that get() reads as defaults.
        \update_user_meta($userId, self::META_KEY, \wp_slash(\wp_json_encode($merged)));
        return $merged;
    }

    /**
     * The stored saved views that still validate, in order. Each item is checked together with the
     * ones already kept, so the schema's list rules (unique ids, the 30-view limit) apply as well;
     * an item that breaks any rule is dropped on its own.
     *
     * @param list<mixed> $items
     * @return list<array<string, mixed>>
     */
    private static function readableSavedViews(array $items): array
    {
        $kept = [];
        foreach ($items as $item) {
            try {
                $kept = UserPreferencesSchema::sanitize(['bookingsSavedViews' => [...$kept, $item]])['bookingsSavedViews'];
            } catch (\InvalidArgumentException) {
                // this view no longer validates — skip it, keep the rest
            }
        }

        return $kept;
    }

    /**
     * Force OBJECT_KEYS to a value that encodes as `{}` rather than `[]`.
     *
     * A genuine map is never a PHP list, so a list here means either an empty
     * map that lost its shape in the JSON round-trip or a corrupt value; both
     * become an empty object.
     *
     * @param array<string, mixed> $prefs
     * @return array<string, mixed>
     */
    private static function coerceObjectShapes(array $prefs): array
    {
        foreach (self::OBJECT_KEYS as $key) {
            $value = $prefs[$key] ?? null;
            if (is_array($value) && ($value === [] || array_is_list($value))) {
                $prefs[$key] = new \stdClass();
            }
        }

        return $prefs;
    }
}
