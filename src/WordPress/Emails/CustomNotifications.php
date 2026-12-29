<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

/** The notifications the owner has made. EmailCatalog lists them after the emails of MinPin. */
final class CustomNotifications
{
    public const OPTION = 'minpin_custom_notifications';

    public const MAX = 50;

    /** The options of one, see EmailOptions. */
    private const FIELDS = ['enable', 'recipients', 'subject', 'header', 'message', 'lead_hours', 'send_at', 'since'];

    /** @return list<CustomNotification> */
    public function all(): array
    {
        return array_map(CustomNotification::fromArray(...), $this->stored()['items']);
    }

    public function get(int $id): ?CustomNotification
    {
        foreach ($this->all() as $one) {
            if ($one->id === $id) {
                return $one;
            }
        }

        return null;
    }

    /** @param CustomNotification $new its id is given here: a number is never used twice, the history of bookings has it */
    public function add(CustomNotification $new): CustomNotification
    {
        $stored = $this->stored();
        $added  = CustomNotification::fromArray(['id' => $stored['next']] + $new->toArray());
        update_option(self::OPTION, ['next' => $stored['next'] + 1, 'items' => [...$stored['items'], $added->toArray()]]);

        $this->startNow($added);

        return $added;
    }

    public function replace(CustomNotification $changed): void
    {
        $before = $this->get($changed->id);
        $stored = $this->stored();
        foreach ($stored['items'] as &$row) {
            if ((int) $row['id'] === $changed->id) {
                $row = $changed->toArray();
            }
        }
        unset($row);
        update_option(self::OPTION, $stored);
        if ($before?->event !== $changed->event) {
            $this->startNow($changed);
        }
    }

    public function remove(int $id): void
    {
        $gone = $this->get($id);
        if ($gone === null) {
            return;
        }
        $stored          = $this->stored();
        $stored['items'] = array_values(array_filter($stored['items'], static fn (array $row): bool => (int) $row['id'] !== $id));
        update_option(self::OPTION, $stored);
        array_map(delete_option(...), self::optionsOf($gone));
    }

    /** As if just switched on: nobody is written to about what is over. */
    private function startNow(CustomNotification $one): void
    {
        update_option(EmailOptions::name($one->optionName(), 'since'), time());
    }

    /** @return list<string> */
    public static function optionsOf(CustomNotification $one): array
    {
        return array_map(static fn (string $field): string => EmailOptions::name($one->optionName(), $field), self::FIELDS);
    }

    /** @return array{next: int, items: list<array<string, mixed>>} */
    private function stored(): array
    {
        $stored = get_option(self::OPTION, []);
        $items  = is_array($stored) && is_array($stored['items'] ?? null) ? array_values(array_filter($stored['items'], 'is_array')) : [];

        return [
            'next'  => max(1, (int) ($stored['next'] ?? 1), ...array_map(static fn (array $row): int => (int) ($row['id'] ?? 0) + 1, $items)),
            'items' => $items,
        ];
    }
}
