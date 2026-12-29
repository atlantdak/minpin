<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

/** Checks a value of a setting of type "items": every field of every entry by its own rules. */
final class ItemsValidator
{
    public function __construct(private readonly FieldValidator $fields)
    {
    }

    /** @return list<array<string, mixed>>|InvalidSetting */
    public function validate(SettingField $field, mixed $raw): array|InvalidSetting
    {
        $form = $field->item;
        if ($form === null || !is_array($raw) || !array_is_list($raw)) {
            return new InvalidSetting(__('Enter a list.', 'minpin'));
        }
        if ($field->maxItems !== null && count($raw) > $field->maxItems) {
            return new InvalidSetting(sprintf(
                /* translators: %d: maximum number of entries. */
                __('Use at most %d entries.', 'minpin'),
                $field->maxItems,
            ));
        }

        if ($form->names !== []) {
            $ids   = array_column($raw, 'id');
            $given = array_keys($form->names);
            sort($ids);
            sort($given);
            if ($ids !== $given) {
                return new InvalidSetting(__('Enter a list.', 'minpin'));
            }
        }

        $known = ['id' => 0] + array_fill_keys(array_column($form->fields, 'key'), 0);
        $items = [];
        foreach ($raw as $index => $entry) {
            if (!is_array($entry) || array_diff_key($entry, $known) !== [] || !is_string($entry['id'] ?? null)) {
                return new InvalidSetting(__('Enter a list.', 'minpin'));
            }
            $item = $this->entry($form, $entry);
            if ($item instanceof InvalidSetting) {
                return new InvalidSetting(sprintf(
                    /* translators: 1: the entry of a list that has a mistake, 2: the mistake. */
                    __('“%1$s”: %2$s', 'minpin'),
                    $this->title($form, $entry, $index + 1),
                    $item->message,
                ));
            }
            $items[] = $item;
        }

        return $items;
    }

    /**
     * Keeps the ids of the entries that are already saved and gives new ones to the rest.
     *
     * @param list<array<string, mixed>> $items validated
     * @param mixed                      $saved the list as it is now
     * @return list<array<string, mixed>>
     */
    public static function withIds(ItemForm $form, array $items, mixed $saved): array
    {
        $free = array_fill_keys(array_column(is_array($saved) ? $saved : [], 'id'), true);
        foreach ($items as &$item) {
            if (!isset($free[$item['id']])) {
                $item['id'] = ($form->newId)();
            }
            unset($free[$item['id']]);
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $entry
     * @return array<string, mixed>|InvalidSetting
     */
    private function entry(ItemForm $form, array $entry): array|InvalidSetting
    {
        $item = ['id' => $entry['id']];
        foreach ($form->fields as $part) {
            $item[$part->key] = $form->isShown($part->key, $entry)
                ? $this->fields->validate($part, $entry[$part->key] ?? $part->default)
                : $part->default;
            if ($item[$part->key] instanceof InvalidSetting) {
                return $item[$part->key];
            }
        }

        return $item;
    }

    /** @param array<string, mixed> $entry */
    private function title(ItemForm $form, array $entry, int $number): string
    {
        if (isset($form->names[$entry['id']])) {
            return $form->names[$entry['id']];
        }
        foreach ($form->titleKeys as $key) {
            $title = is_string($entry[$key] ?? null) ? sanitize_text_field($entry[$key]) : '';
            if ($title !== '') {
                return $title;
            }
        }

        return (string) $number;
    }
}
