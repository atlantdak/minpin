<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

/**
 * One entry of a setting of type "items": a list of records the owner adds, edits, orders and
 * deletes. Described in docs/addons/new-addon.md.
 *
 * The value of the setting is list<array{id: string, ...values by the key of the field}>. The id is
 * given once, by $newId, and never changes.
 */
final class ItemForm
{
    /** The entry is a question of the booking form; read from the keys type, label, text, help, placeholder, format, required, options (one a line), max_length, file_types, max_files, max_size_mb. */
    public const PREVIEW_QUESTION = 'question';

    /**
     * @param list<SettingField>                         $fields     their storage is PartOfItem
     * @param \Closure(): string                         $newId      a new id every time
     * @param list<string>                               $titleKeys  the entry is called by the first of these that is filled in
     * @param list<string>                               $summaryKeys shown under the name in the list
     * @param string|null                                $switchKey  the toggle that turns the entry on and off, shown in the list
     * @param array<string, array{string, list<string>}> $shownWhen  field => [another field, its values]; a hidden field keeps its default
     * @param string|null                                $idHelp     what the id is for, with %s
     */
    public function __construct(
        public readonly array $fields,
        public readonly \Closure $newId,
        public readonly array $titleKeys,
        public readonly string $addLabel,
        public readonly string $emptyTitle,
        public readonly string $emptyText,
        /** What happens when an entry is deleted. */
        public readonly string $removeText,
        public readonly array $summaryKeys = [],
        public readonly ?string $switchKey = null,
        public readonly array $shownWhen = [],
        public readonly ?string $idHelp = null,
        public readonly ?string $preview = null,
        /** @var array<string, string> names by id of entries that are given: the owner cannot add or delete any */
        public readonly array $names = [],
    ) {
    }

    /** @param array<string, mixed> $item */
    public function isShown(string $key, array $item): bool
    {
        [$other, $values] = $this->shownWhen[$key] ?? [null, []];

        return $other === null || in_array($item[$other] ?? null, $values, true);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'fields'       => array_map(static fn (SettingField $field): array => $field->toArray(), $this->fields),
            'title_keys'   => $this->titleKeys,
            'summary_keys' => $this->summaryKeys,
            'switch_key'   => $this->switchKey,
            'shown_when'   => (object) array_map(static fn (array $when): array => ['key' => $when[0], 'values' => $when[1]], $this->shownWhen),
            'preview'      => $this->preview,
            'names'        => (object) $this->names,
            'texts'        => [
                'add'         => $this->addLabel,
                'empty_title' => $this->emptyTitle,
                'empty_text'  => $this->emptyText,
                'remove'      => $this->removeText,
                'id_help'     => $this->idHelp,
            ],
        ];
    }
}
