<?php
// src/WordPress/Activity/ActivityStateRepository.php
declare(strict_types=1);

namespace MinPin\WordPress\Activity;

/**
 * Per-user read state for the activity bell, stored in user meta
 * 'minpin_activity_state' as JSON: { "read_before_gmt": "…"|null, "read_keys": ["…"] }.
 *
 * Mirrors the read/decode/heal pattern of UserPreferencesRepository: malformed
 * meta must never break the feed — it is simply treated as empty.
 */
final class ActivityStateRepository
{
    private const META_KEY = 'minpin_activity_state';

    /**
     * What a person has read. Until they mark everything read, the count starts on the day their
     * account was made: a new colleague is not greeted by a month of somebody else's news.
     *
     * @return array{read_before_gmt: ?string, read_keys: string[]}
     */
    public function getState(int $userId): array
    {
        $state = $this->storedState($userId);
        $state['read_before_gmt'] ??= self::joinedGmt($userId);

        return $state;
    }

    private static function joinedGmt(int $userId): ?string
    {
        $registered = \get_userdata($userId)->user_registered ?? '';

        return is_string($registered) && preg_match('/^[1-9]\d{3}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $registered) === 1
            ? str_replace(' ', 'T', $registered) . 'Z'
            : null;
    }

    /** @return array{read_before_gmt: ?string, read_keys: string[]} */
    private function storedState(int $userId): array
    {
        $raw = \get_user_meta($userId, self::META_KEY, true);

        if ($raw === '' || $raw === false || $raw === null) {
            return self::emptyState();
        }

        $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);

        if (!is_array($decoded) || array_is_list($decoded)) {
            return self::emptyState();
        }

        $readBeforeGmt = $decoded['read_before_gmt'] ?? null;
        if ($readBeforeGmt !== null && !is_string($readBeforeGmt)) {
            $readBeforeGmt = null;
        }

        $readKeys = $decoded['read_keys'] ?? [];
        if (!is_array($readKeys) || !array_is_list($readKeys)) {
            $readKeys = [];
        } else {
            $readKeys = array_values(array_filter($readKeys, 'is_string'));
        }

        return ['read_before_gmt' => $readBeforeGmt, 'read_keys' => $readKeys];
    }

    /** `all: true` — watermark now, drop the individual-key list. */
    public function markAll(int $userId): void
    {
        $this->save($userId, [
            'read_before_gmt' => \gmdate('Y-m-d\TH:i:s\Z'),
            'read_keys' => [],
        ]);
    }

    /**
     * Append the given keys (already expanded, e.g. via
     * ActivityFeed::expandBookingIdsToKeys()) to read_keys.
     *
     * @param string[] $keys
     */
    public function markKeys(int $userId, array $keys): void
    {
        if ($keys === []) {
            return;
        }

        $state = $this->getState($userId);
        $state['read_keys'] = ActivityFeed::appendReadKeys($state['read_keys'], $keys);
        $this->save($userId, $state);
    }

    /** @return array{read_before_gmt: null, read_keys: array{}} */
    private static function emptyState(): array
    {
        return ['read_before_gmt' => null, 'read_keys' => []];
    }

    /** @param array{read_before_gmt: ?string, read_keys: string[]} $state */
    private function save(int $userId, array $state): void
    {
        // update_metadata() runs wp_unslash() on the value; slash the JSON so
        // its escapes survive (see UserPreferencesRepository::update()).
        \update_user_meta($userId, self::META_KEY, \wp_slash(\wp_json_encode($state)));
    }
}
