<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

/**
 * A titled block of fields inside a settings group.
 */
final class SettingSection
{
    /**
     * @param list<SettingField> $fields
     * @param array{url: string, events: list<string>}|null $webhook the address a payment service
     *        sends its events to, and the events it must send
     * @param array{label: string, path: string, phone?: array{label: string, help: string}}|null $check a
     *        button that tries out what is saved: POST to a path inside minpin/v1, which answers with "message"
     *        or an error. With "phone" a number is asked for first and sent as {phone}
     * @param array{label: string, path: string}|null $preview a button that shows a file made with the
     *        unsaved settings: POST {path} of minpin/v1 gets {values: changed fields} and answers with the file
     * @param array{steps: list<array{text: string, url: ?string}>, address: string, status: string, tone: 'success'|'warning'|'error'|'neutral', button: array{label: string, path: string, confirm: ?string}|null}|null $connect
     *        an account connected through OAuth: what to do at the service, the redirect address to copy,
     *        the state, and a button: POST {path} of minpin/v1 answers with "url", the page of the service to
     *        go to, or with "message"
     * @param array{path: string, columns: array<string, string>, empty: string}|null $log a table of what
     *        happened, in a section without fields: GET {path}?page=N of minpin/v1 answers with rows,
     *        {id, column => text or {text, note, link, tone, booking_id, employee_id}}, and the header X-WP-TotalPages
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly ?string $description,
        public readonly array $fields,
        public readonly ?array $webhook = null,
        public readonly ?array $check = null,
        public readonly ?array $preview = null,
        public readonly ?array $connect = null,
        public readonly ?array $log = null,
    ) {
        foreach ($fields as $field) {
            if (!$field instanceof SettingField) {
                throw new \InvalidArgumentException('Section fields must be SettingField instances.');
            }
        }
    }

    /**
     * @param \Closure(SettingField): bool $isReadOnly
     * @return array{id:string,label:string,description:?string,fields:list<array<string,mixed>>,webhook:array{url:string,events:list<string>}|null,check:array{label:string,path:string}|null,preview:array{label:string,path:string}|null,connect:array<string,mixed>|null}
     */
    public function toArray(\Closure $isReadOnly): array
    {
        return [
            'id'          => $this->id,
            'label'       => $this->label,
            'description' => $this->description,
            'fields'      => array_map(
                static fn (SettingField $field): array => $field->toArray((bool) $isReadOnly($field)),
                array_values($this->fields),
            ),
            'webhook'     => $this->webhook,
            'check'       => $this->check,
            'preview'     => $this->preview,
            'connect'     => $this->connect,
            'log'         => $this->log,
        ];
    }
}
