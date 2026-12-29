<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

use MinPin\Core\Security\StoredSecret;

/**
 * Immutable description of one setting: how the SPA renders it, how it is
 * validated and where it is stored.
 */
final class SettingField
{
    public const TYPES = ['toggle', 'number', 'text', 'email', 'url', 'color', 'textarea', 'select', 'radio', 'list', 'checklist', 'items', 'image'];

    public const SCOPES = ['plugin', 'site'];

    /** Types where allowEmpty applies (and so `required` can be true). */
    private const TEXT_TYPES = ['text', 'email', 'url', 'textarea'];

    /** @param list<FieldOption> $options */
    public function __construct(
        public readonly string $key,
        public readonly string $type,
        public readonly string $label,
        public readonly FieldStorage $storage,
        public readonly mixed $default,
        public readonly ?string $help = null,
        public readonly array $options = [],
        public readonly bool $searchable = false,
        /** select: a custom date/time format is allowed. */
        public readonly bool $allowCustom = false,
        public readonly ?int $min = null,
        public readonly ?int $max = null,
        public readonly ?int $step = null,
        /** e.g. "min" */
        public readonly ?string $unit = null,
        public readonly ?int $maxLength = null,
        public readonly ?int $maxItems = null,
        /** list: e.g. "CIDR range" */
        public readonly ?string $itemLabel = null,
        /** list: regex every item must match (never exposed). */
        public readonly ?string $itemPattern = null,
        /** text/email/url/textarea: the empty string is allowed. */
        public readonly bool $allowEmpty = true,
        public readonly ?string $placeholder = null,
        public readonly ?string $fallback = null,
        public readonly ?string $warning = null,
        public readonly ?string $changeWarning = null,
        /** 'plugin' | 'site' */
        public readonly string $scope = 'plugin',
        /**
         * A plugin setting that only a site administrator (manage_options) may
         * change, like scope 'site', e.g. where booking emails are sent.
         * Never exposed: such a field comes with read_only instead.
         */
        public readonly bool $requiresSiteAdmin = false,
        /** text/textarea: kept as typed ("a < b", "100%20"), only tags go. Never exposed. */
        public readonly bool $plainText = false,
        /**
         * textarea: the text of an SMS. Email tags and their values in the sample booking: the
         * screen counts the parts of the message with them.
         *
         * @var array<string, string>|null
         */
        public readonly ?array $smsSamples = null,
        /** items: how one entry of the list is edited. */
        public readonly ?ItemForm $item = null,
    ) {
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException(sprintf('Unknown setting field type "%s".', $type));
        }
        if (in_array($type, ['select', 'radio'], true) && $options === []) {
            throw new \InvalidArgumentException(sprintf('Setting field "%s" of type %s needs options.', $key, $type));
        }
        if (($type === 'items') !== ($item !== null)) {
            throw new \InvalidArgumentException(sprintf('Setting field "%s": the type "items" and $item go together.', $key));
        }
        foreach ($options as $option) {
            if (!$option instanceof FieldOption) {
                throw new \InvalidArgumentException('Setting field options must be FieldOption instances.');
            }
        }
        if (!in_array($scope, self::SCOPES, true)) {
            throw new \InvalidArgumentException(sprintf('Unknown setting field scope "%s".', $scope));
        }
    }

    /**
     * Keys exactly as in the REST contract, in the same order. Storage and
     * item pattern are internal and never exposed.
     *
     * $readOnly is decided by the group handler (scope=site or
     * requiresSiteAdmin without manage_options); the field itself does not
     * check capabilities. max_length of a textarea is the limit actually
     * checked (FieldValidator's default when none is set); required is true
     * when a text-like field does not accept an empty value; secret is true
     * for a write-only key, whose value reads as a mask; such a field also has
     * `unprotected` when the server cannot encrypt it. A field of type "items"
     * also has `item`.
     *
     * @return array<string, mixed>
     */
    public function toArray(bool $readOnly = false): array
    {
        $secret = $this->storage instanceof EncryptedKeyStorage && $this->storage->secret;

        return [
            'key'            => $this->key,
            'type'           => $this->type,
            'label'          => $this->label,
            'help'           => $this->help,
            'default'        => $this->default,
            'options'        => array_map(
                static fn (FieldOption $option): array => $option->toArray(),
                array_values($this->options),
            ),
            'searchable'     => $this->searchable,
            'allow_custom'   => $this->allowCustom,
            'min'            => $this->min,
            'max'            => $this->max,
            'step'           => $this->step,
            'unit'           => $this->unit,
            'max_length'     => $this->type === 'textarea'
                ? ($this->maxLength ?? FieldValidator::DEFAULT_TEXTAREA_MAX_LENGTH)
                : $this->maxLength,
            'required'       => in_array($this->type, self::TEXT_TYPES, true) && !$this->allowEmpty,
            'max_items'      => $this->maxItems,
            'item_label'     => $this->itemLabel,
            'placeholder'    => $this->placeholder,
            'fallback'       => $this->fallback,
            'warning'        => $this->warning,
            'change_warning' => $this->changeWarning,
            'scope'          => $this->scope,
            'read_only'      => $readOnly,
            'secret'         => $secret,
            'sms_samples'    => $this->smsSamples === null ? null : (object) $this->smsSamples,
        ] + ($secret && !StoredSecret::isAvailable() ? ['unprotected' => true] : [])
          + ($this->item === null ? [] : ['item' => $this->item->toArray()]);
    }

    /** @return list<string> */
    public function optionValues(): array
    {
        return array_map(static fn (FieldOption $option): string => $option->value, array_values($this->options));
    }
}
