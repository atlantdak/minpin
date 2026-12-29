<?php
declare(strict_types=1);
namespace MinPin\Core\ActivityLog;

use MinPin\Core\Contracts\DataStoreInterface;

class ActivityLogger
{
    /** Action of a note a person wrote in the history of a booking. */
    public const STAFF_NOTE = 'staff_note';

    private DataStoreInterface $dataStore;
    private string $table = 'minpin_activity_log';

    /** @param (\Closure(): string)|null $clientIp the visitor's address behind trusted proxies; REMOTE_ADDR when null */
    public function __construct(DataStoreInterface $dataStore, private readonly ?\Closure $clientIp = null)
    {
        $this->dataStore = $dataStore;
    }

    /**
     * Log an activity. A text for people is an ActivityNote: a plain string stays in one language.
     *
     * @param array<string, mixed> $diff
     */
    public function log(
        string $entityType,
        int $entityId,
        string $action,
        string|ActivityNote $description = '',
        ?array $oldValues = null,
        ?array $newValues = null,
        string $moduleType = 'core',
        string $actorType = 'system',
        ?int $actorId = null,
        array $diff = [],
        string $ip = '',
        string $userAgent = '',
    ): void {
        if ($description instanceof ActivityNote) {
            $newValues   = ($newValues ?? []) + ['note' => $description->toArray()];
            $description = $description->text();
        }
        $userId = $this->getCurrentUserId();
        $userName = mb_substr($this->getCurrentUserName(), 0, 100);
        $ipAddress = $ip !== '' ? $ip : $this->getIpAddress();

        $this->dataStore->insert($this->table, [
            'module_type' => $moduleType,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'action' => $action,
            'description' => $description,
            'old_values' => $oldValues !== null ? json_encode($oldValues) : null,
            'new_values' => $newValues !== null ? json_encode($newValues) : null,
            'user_id' => $userId,
            'user_name' => $userName,
            'ip_address' => $ipAddress,
            'actor_type' => $actorType,
            'actor_id' => $actorId ?? ($actorType === 'user' ? $userId : null),
            'diff' => json_encode($diff, JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT),
            'ip' => $ipAddress,
            // wpdb refuses a row with a value longer than its column.
            'user_agent' => mb_substr($userAgent, 0, 255),
            // Explicit UTC: the column default CURRENT_TIMESTAMP follows the MySQL
            // server's time zone, while every reader (booking history, Overview
            // activities) treats created_at as UTC.
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Get logs for a specific entity.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLogsFor(string $entityType, int $entityId, int $limit = 50): array
    {
        return $this->dataStore->query($this->table, [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'orderby' => 'created_at DESC',
            'limit' => $limit,
        ]);
    }

    private function getCurrentUserId(): ?int
    {
        if (function_exists('get_current_user_id')) {
            $id = get_current_user_id();
            return $id > 0 ? $id : null;
        }
        return null;
    }

    private function getCurrentUserName(): string
    {
        if (function_exists('wp_get_current_user')) {
            $user = wp_get_current_user();
            if ($user->exists()) {
                return $user->display_name;
            }
        }
        return '';
    }

    private function getIpAddress(): string
    {
        if ($this->clientIp !== null) {
            return ($this->clientIp)();
        }
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if (function_exists('sanitize_text_field')) {
            return sanitize_text_field($ip);
        }
        return (string) $ip;
    }
}
