<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

use MinPin\WordPress\Emails\PlainText;

/**
 * Validates and normalizes a raw REST value against its field description.
 * Never writes anything. Messages are shown in the UI as is.
 */
final class FieldValidator
{
    public const DEFAULT_TEXTAREA_MAX_LENGTH = 2000;

    public const CUSTOM_FORMAT_MAX_LENGTH = 64;

    /** @return mixed the normalized value, or InvalidSetting */
    public function validate(SettingField $field, mixed $raw): mixed
    {
        return match ($field->type) {
            'toggle'          => $this->toggle($raw),
            'number'          => $this->number($field, $raw),
            'text'            => $this->text($field, $raw),
            'email'           => $this->email($field, $raw),
            'url'             => $this->url($field, $raw),
            'color'           => $this->color($raw),
            'textarea'        => $this->textarea($field, $raw),
            'select', 'radio' => $this->choice($field, $raw),
            'list'            => $this->list($field, $raw),
            'image'           => is_int($raw) && $raw >= 0 ? $raw : self::wrongImage(),
            'checklist'       => $this->checklist($field, $raw),
            'items'           => (new ItemsValidator($this))->validate($field, $raw),
        };
    }

    private function toggle(mixed $raw): mixed
    {
        return is_bool($raw) ? $raw : new InvalidSetting(__('Choose on or off.', 'minpin'));
    }

    private function number(SettingField $field, mixed $raw): mixed
    {
        if (!is_int($raw)) {
            return new InvalidSetting(__('Enter a whole number.', 'minpin'));
        }
        if (($field->min !== null && $raw < $field->min) || ($field->max !== null && $raw > $field->max)) {
            // With one open end a range would read "from 1 to 9223372036854775807".
            if ($field->min === null || $field->max === null) {
                return new InvalidSetting(__('Enter a whole number.', 'minpin'));
            }

            return new InvalidSetting(sprintf(
                /* translators: 1: minimum, 2: maximum. */
                __('Enter a whole number from %1$d to %2$d.', 'minpin'),
                $field->min,
                $field->max,
            ));
        }

        return $raw;
    }

    private function text(SettingField $field, mixed $raw): mixed
    {
        if (!is_string($raw)) {
            return new InvalidSetting(__('Enter text.', 'minpin'));
        }
        $value = $field->plainText ? PlainText::sanitizeLine($raw) : sanitize_text_field($raw);
        if ($value === '' && !$field->allowEmpty) {
            return $this->emptyError();
        }
        if ($field->maxLength !== null && mb_strlen($value) > $field->maxLength) {
            return $this->tooLong($field->maxLength);
        }

        return $value;
    }

    /** sanitize_email(trim()), then is_email(). */
    private function email(SettingField $field, mixed $raw): mixed
    {
        $error = new InvalidSetting(__('This doesn’t look like an email address.', 'minpin'));
        if (!is_string($raw)) {
            return $error;
        }
        if (trim($raw) === '') {
            return $field->allowEmpty ? '' : $this->emptyError();
        }
        $value = sanitize_email(trim($raw));

        return ($value !== '' && is_email($value)) ? $value : $error;
    }

    private function url(SettingField $field, mixed $raw): mixed
    {
        // http:// is still accepted; the message asks for the address people should use.
        $error = new InvalidSetting(__('Use a full address that starts with https://', 'minpin'));
        if (!is_string($raw)) {
            return $error;
        }
        $value = trim($raw);
        if ($value === '') {
            return $field->allowEmpty ? '' : $this->emptyError();
        }
        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            return $error;
        }
        $scheme = strtolower((string) wp_parse_url($value, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $value : $error;
    }

    private function color(mixed $raw): mixed
    {
        if (is_string($raw) && preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', trim($raw)) === 1) {
            return strtolower(trim($raw));
        }

        return new InvalidSetting(__('Use a color like #557da1.', 'minpin'));
    }

    private function textarea(SettingField $field, mixed $raw): mixed
    {
        if (!is_string($raw)) {
            return new InvalidSetting(__('Enter text.', 'minpin'));
        }
        $value = $field->plainText ? PlainText::sanitizeMultiline($raw) : (string) wp_kses_post($raw);
        if (trim($value) === '' && !$field->allowEmpty) {
            return $this->emptyError();
        }
        $max = $field->maxLength ?? self::DEFAULT_TEXTAREA_MAX_LENGTH;
        if (mb_strlen($value) > $max) {
            return $this->tooLong($max);
        }

        return $value;
    }

    private function choice(SettingField $field, mixed $raw): mixed
    {
        if (is_string($raw) && in_array($raw, $field->optionValues(), true)) {
            return $raw;
        }
        // A custom date/time format: no markup and no entities ('&' would be
        // printed as is next to the date or turn into one after escaping).
        if ($field->allowCustom) {
            $length = is_string($raw) ? mb_strlen($raw) : 0;
            if (is_string($raw) && $length >= 1 && $length <= self::CUSTOM_FORMAT_MAX_LENGTH && strpbrk($raw, '<>&') === false) {
                return $raw;
            }

            return new InvalidSetting(sprintf(
                /* translators: %d: maximum length. */
                __('Enter a format of up to %d characters.', 'minpin'),
                self::CUSTOM_FORMAT_MAX_LENGTH,
            ));
        }

        return new InvalidSetting(__('Choose one of the listed options.', 'minpin'));
    }

    private function list(SettingField $field, mixed $raw): mixed
    {
        if (!is_array($raw)) {
            return new InvalidSetting(__('Enter a list.', 'minpin'));
        }
        $items = [];
        foreach ($raw as $item) {
            if (!is_string($item)) {
                return new InvalidSetting(__('Enter a list.', 'minpin'));
            }
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            if ($field->itemPattern !== null && preg_match($field->itemPattern, $item) !== 1) {
                return new InvalidSetting(sprintf(
                    /* translators: %s: the rejected list entry. */
                    __('“%s” isn’t a valid entry.', 'minpin'),
                    $item,
                ));
            }
            $items[$item] = true;
        }
        $items = array_map('strval', array_keys($items));
        if ($field->maxItems !== null && count($items) > $field->maxItems) {
            return new InvalidSetting(sprintf(
                /* translators: %d: maximum number of entries. */
                __('Use at most %d entries.', 'minpin'),
                $field->maxItems,
            ));
        }

        return $items;
    }

    public static function wrongImage(): InvalidSetting
    {
        return new InvalidSetting(__('Choose a PNG, JPG, GIF or WebP image from the Media Library.', 'minpin'));
    }

    /** Several of the options, in their order. */
    private function checklist(SettingField $field, mixed $raw): mixed
    {
        if (!is_array($raw) || array_filter($raw, 'is_string') !== $raw || array_diff($raw, $field->optionValues()) !== []) {
            return new InvalidSetting(__('Choose one of the listed options.', 'minpin'));
        }

        return array_values(array_intersect($field->optionValues(), $raw));
    }

    private function emptyError(): InvalidSetting
    {
        return new InvalidSetting(__('This can’t be empty.', 'minpin'));
    }

    private function tooLong(int $max): InvalidSetting
    {
        return new InvalidSetting(sprintf(
            /* translators: %d: maximum number of characters. */
            __('Use at most %d characters.', 'minpin'),
            $max,
        ));
    }
}
