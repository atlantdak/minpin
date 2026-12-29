<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

/**
 * The options of emails: minpin_<option name of the email>_<field>. Texts are plain text; a missing
 * or blank one means the standard text (StandardEmailTexts).
 */
final class EmailOptions
{
    /** @var \Closure(string, mixed): mixed */
    private readonly \Closure $read;

    /** @param (\Closure(string, mixed): mixed)|null $read null → get_option() */
    public function __construct(?\Closure $read = null)
    {
        $this->read = $read ?? static fn (string $name, mixed $default): mixed => get_option($name, $default);
    }

    /**
     * @param string $email EmailDefinition::$optionName
     * @param 'enable'|'recipients'|'subject'|'header'|'message'|'lead_hours'|'send_at'|'since' $field
     *        the last three only for emails sent before or after a visit
     */
    public static function name(string $email, string $field): string
    {
        return 'minpin_' . $email . '_' . $field;
    }

    /**
     * The owner's own text, null when the email has the standard one.
     *
     * @param string $email EmailDefinition::$optionName
     * @param 'subject'|'header'|'message' $field
     */
    public function text(string $email, string $field): ?string
    {
        $name = self::name($email, $field);
        $text = ($this->read)($name, false);
        if (!is_string($text)) {
            return null;
        }
        // Translation plugins hook in here.
        $text = (string) apply_filters('minpin_translate_string', $text, $name);

        return trim($text) === '' ? null : $text;
    }
}
