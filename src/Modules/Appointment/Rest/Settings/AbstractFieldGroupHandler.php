<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings;

use MinPin\Modules\Appointment\Rest\Settings\Fields\FieldOption;
use MinPin\Modules\Appointment\Rest\Settings\Fields\FieldValidator;
use MinPin\Modules\Appointment\Rest\Settings\Fields\InvalidSetting;
use MinPin\Modules\Appointment\Rest\Settings\Fields\ItemsValidator;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingField;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingsGroupDescriptor;
use MinPin\WordPress\Audit\AuditTrail;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Request;

/**
 * A settings group built from field descriptions.
 *
 * write() order: check every field → check links between fields → write only
 * what changed → verify it was stored → tell the activity log.
 */
abstract class AbstractFieldGroupHandler implements DescribedGroupHandlerInterface
{
    public const CAP = 'minpin_manage_settings';

    public function __construct(
        protected readonly OptionStoreInterface $options,
        protected readonly SettingsEnvironmentInterface $env,
        private readonly FieldValidator $validator = new FieldValidator(),
    ) {
    }

    /**
     * Every subclass returns a LITERAL ('booking', 'emails', 'form', 'developer').
     * Never `return $this->describe()->id;`: SettingsGroupRegistry::register()
     * calls groupId() while the controllers are built on every REST request,
     * and describe() touches the environment (currencies, time zones).
     */
    abstract public function groupId(): string;

    /**
     * Built on every call (options may depend on current values). Called only
     * from read(), write(), schema() and describeArray() — never from the
     * constructor or groupId().
     */
    abstract public function describe(): SettingsGroupDescriptor;

    public function describeArray(): array
    {
        return $this->describe()->toArray(
            fn (SettingField $field): bool => $this->isReadOnly($field),
        );
    }

    public function readCap(?string $childId = null): ?string
    {
        return self::CAP;
    }

    public function writeCap(?string $childId = null): string
    {
        return self::CAP;
    }

    public function supportsChildren(): bool
    {
        return false;
    }

    public function read(?string $childId): array
    {
        return $this->readFields($this->describe());
    }

    public function schema(): array
    {
        $properties = [];
        foreach ($this->describe()->fields() as $key => $field) {
            $properties[$key] = $this->fieldSchema($field);
        }

        return [
            'type'                 => 'object',
            'properties'           => $properties,
            'additionalProperties' => false,
        ];
    }

    public function write(?string $childId, array $payload, WP_REST_Request $request): array|WP_Error
    {
        $descriptor = $this->describe();
        $fields     = $descriptor->fields();
        $current    = $this->readFields($descriptor);
        $normalized = $this->validated($payload, $fields, $current);
        if ($normalized instanceof WP_Error) {
            return $normalized;
        }

        $written = $this->apply($normalized, $fields, $current, $this->options);
        if ($written === []) {
            return $current;
        }

        // 7. Verify: WordPress may silently keep the old value (sanitize_option).
        $after    = $this->readFields($descriptor);
        $notSaved = [];
        foreach ($written as $key) {
            if (!$this->isStored($fields[$key], $normalized[$key], $after[$key])) {
                $notSaved[] = $key;
            }
        }

        // Names only: a value may be a key or a secret.
        $saved = array_values(array_diff($written, $notSaved));
        if ($saved !== []) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The constant starts with minpin_.
            do_action(AuditTrail::SETTINGS_CHANGED, $this->groupId(), $saved);
        }

        if ($notSaved !== []) {
            return ErrorFactory::custom(
                'minpin_settings_not_saved',
                __('Some settings were not saved.', 'minpin'),
                500,
                ['keys' => $notSaved],
            );
        }

        // Described anew: a saved choice may bring other fields.
        return $this->readFields($this->describe());
    }

    /**
     * The same checks and changes as write(), but into another store (an
     * OverlayOptionStore holds an unsaved draft) and not logged.
     *
     * @param array<string|int, mixed> $payload
     * @return true|WP_Error
     */
    public function validateAndApply(array $payload, OptionStoreInterface $into): bool|WP_Error
    {
        $descriptor = $this->describe();
        $fields     = $descriptor->fields();
        $current    = $this->readFields($descriptor);
        $normalized = $this->validated($payload, $fields, $current);
        if ($normalized instanceof WP_Error) {
            return $normalized;
        }
        $this->apply($normalized, $fields, $current, $into);

        return true;
    }

    /**
     * Steps 1–5: the normalized values of the sent keys, or one error with all messages.
     *
     * @param array<string|int, mixed> $payload
     * @param array<string, SettingField> $fields
     * @param array<string, mixed> $current
     * @return array<string, mixed>|WP_Error
     */
    private function validated(array $payload, array $fields, array $current): array|WP_Error
    {
        /** @var array<string, string> $errors */
        $errors = [];
        /** @var array<string, true> $permissionErrors */
        $permissionErrors = [];
        /** @var array<string, mixed> $normalized */
        $normalized = [];

        // 1–3. Every sent key: known, allowed, valid.
        foreach ($payload as $key => $raw) {
            $key = (string) $key;
            $field = $fields[$key] ?? null;

            if ($field === null) {
                $errors[$key] = __('Unknown setting.', 'minpin');
                continue;
            }
            if ($this->isReadOnly($field)) {
                $errors[$key] = $field->scope === 'site'
                    ? __('You don’t have permission to change this WordPress setting.', 'minpin')
                    : __('Only a site administrator can change this setting.', 'minpin');
                $permissionErrors[$key] = true;
                continue;
            }

            $value = $this->validateField($field, $raw);
            if ($value instanceof InvalidSetting) {
                $errors[$key] = $value->message;
                continue;
            }
            $normalized[$key] = $value;
        }

        // 4. Links between fields, on the values the group would have after saving.
        foreach ($this->crossValidate(array_merge($current, $normalized)) as $key => $message) {
            $errors[$key] ??= $message;
        }

        // 5. Any error → nothing is written.
        if ($errors !== []) {
            $status = count($permissionErrors) === count($errors) ? 403 : 400;

            return ErrorFactory::custom(
                'minpin_invalid_settings',
                (string) reset($errors),
                $status,
                ['errors' => $errors],
            );
        }

        foreach ($normalized as $key => $value) {
            $form = $fields[$key]->item;
            if ($form !== null) {
                $normalized[$key] = ItemsValidator::withIds($form, $value, $current[$key]);
            }
        }

        return $normalized;
    }

    /**
     * Step 6: write only what changed, in field order.
     *
     * @param array<string, mixed> $normalized
     * @param array<string, SettingField> $fields
     * @param array<string, mixed> $current
     * @return list<string> keys written
     */
    private function apply(array $normalized, array $fields, array $current, OptionStoreInterface $into): array
    {
        $written = [];
        foreach ($fields as $key => $field) {
            if (!array_key_exists($key, $normalized) || $normalized[$key] === $current[$key]) {
                continue;
            }
            $field->storage->write($into, $field, $normalized[$key]);
            $written[] = $key;
        }

        return $written;
    }

    /**
     * Links between fields, checked on read() merged with the new values.
     *
     * @param array<string, mixed> $merged
     * @return array<string, string> key => message
     */
    protected function crossValidate(array $merged): array
    {
        return [];
    }

    /**
     * The normalized value, or InvalidSetting. Override for fields whose valid
     * values are wider than their listed options (the time zone).
     */
    protected function validateField(SettingField $field, mixed $raw): mixed
    {
        $value = $this->validator->validate($field, $raw);
        // 0: no picture.
        if ($field->type === 'image' && is_int($value) && $value > 0 && !$this->env->isEmailLogoAttachment($value)) {
            return FieldValidator::wrongImage();
        }

        return $value;
    }

    /** Whether the value sent is the one now stored. Override for values that are never read back. */
    protected function isStored(SettingField $field, mixed $sent, mixed $read): bool
    {
        return $read === $sent;
    }

    /**
     * Beyond minpin_manage_settings, site-wide WordPress options and plugin
     * settings marked requiresSiteAdmin also need manage_options.
     */
    private function isReadOnly(SettingField $field): bool
    {
        return ($field->scope === 'site' || $field->requiresSiteAdmin)
            && !$this->env->canManageSiteOptions();
    }

    /** @return array<string, mixed> */
    private function readFields(SettingsGroupDescriptor $descriptor): array
    {
        $values = [];
        foreach ($descriptor->fields() as $key => $field) {
            $values[$key] = $field->storage->read($this->options, $field);
        }

        return $values;
    }

    /** @return array<string, mixed> */
    private function fieldSchema(SettingField $field): array
    {
        switch ($field->type) {
            case 'toggle':
                return ['type' => 'boolean'];

            case 'number':
                $schema = ['type' => 'integer'];
                if ($field->min !== null) {
                    $schema['minimum'] = $field->min;
                }
                if ($field->max !== null) {
                    $schema['maximum'] = $field->max;
                }
                return $schema;

            case 'image':
                return ['type' => 'integer', 'minimum' => 0];

            case 'list':
            case 'checklist':
                return ['type' => 'array', 'items' => ['type' => 'string']];

            case 'items':
                return ['type' => 'array', 'items' => ['type' => 'object']];

            case 'select':
            case 'radio':
                if (!$field->allowCustom) {
                    return ['type' => 'string', 'enum' => $field->optionValues()];
                }
                return ['type' => 'string'];
        }

        return ['type' => 'string'];
    }

    /**
     * @param list<int> $except pages that cannot be chosen, unless already saved
     * @return list<FieldOption>
     */
    protected function pageOptions(string $option, string $none, array $except = []): array
    {
        $saved   = (int) $this->options->get($option, 0);
        $options = [new FieldOption('0', $none)];
        foreach ($this->env->pages($saved) as $id => $page) {
            if ($id === $saved || !in_array($id, $except, true)) {
                $options[] = new FieldOption((string) $id, $page['label'], $page['description']);
            }
        }

        return $options;
    }
}
