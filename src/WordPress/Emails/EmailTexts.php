<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

/** Subject, heading and body of an email: the owner's own words or the standard ones, placeholders filled in. */
final class EmailTexts
{
    public function __construct(
        private readonly EmailOptions $options,
        private readonly PlainTextRenderer $renderer,
        private readonly EmailTags $tags,
    ) {
    }

    /** One line of plain text, not escaped. */
    public function subject(Email $email): string
    {
        return $this->line($email, 'subject');
    }

    /** One line of plain text, not escaped. */
    public function heading(Email $email): string
    {
        return $this->line($email, 'header');
    }

    /**
     * @param string $detailsBlock HTML shown for {reservations_details}
     * @param string $pStyle inline style of a paragraph
     */
    public function body(Email $email, string $detailsBlock, string $pStyle): string
    {
        $definition = $email->definition;
        $text       = $this->options->text($definition->optionName, 'message');
        if ($definition->key === EmailCatalog::ACCOUNT && stripos((string) $text, '{customer_account_setup_link}') === false) {
            // A text without the link leaves the customer with no way in.
            $text = null;
        }

        return $this->renderer->paragraphs(
            $this->prepared($text ?? (new StandardEmailTexts())->of($definition)['text']),
            $this->bodyValues($email),
            static fn (): string => $detailsBlock,
            $pStyle,
        );
    }

    /** The body as plain text, for a channel without HTML: a link is its address. */
    public function plain(Email $email): string
    {
        return PlainText::fromHtml($this->body($email, $this->tags->value($email, 'reservations_details') ?? '', ''));
    }

    /** @param 'subject'|'header' $field */
    private function line(Email $email, string $field): string
    {
        $definition = $email->definition;
        $line       = $this->options->text($definition->optionName, $field)
            ?? (new StandardEmailTexts())->of($definition)[$field === 'subject' ? 'subject' : 'heading'];

        return $this->renderer->inline($this->prepared($line), $this->values($email));
    }

    private function prepared(string $text): string
    {
        return (string) apply_filters('minpin_email_pre_replace_tag_content', $text);
    }

    /**
     * A tag that the email does not have, for example of a switched off add-on: "{tag}" itself in a preview
     * and in a test, where the owner notices it, and nothing in the email people get.
     *
     * @return \Closure(string): string
     */
    private function values(Email $email): \Closure
    {
        return fn (string $tag): string => $this->tags->value($email, $tag)
            ?? ($email->isSample || preg_match('/^[a-z][a-z0-9]*(_[a-z0-9]+)+$/', $tag) !== 1 ? '{' . $tag . '}' : '');
    }

    /**
     * The address of the account page can be clicked, and so can addresses in the values of add-ons.
     *
     * @return \Closure(string): string
     */
    private function bodyValues(Email $email): \Closure
    {
        $values = $this->values($email);
        $addons = array_column((new AddonEmailTags())->placeholders(), 'tag');

        return static function (string $tag) use ($values, $addons): string {
            $value = $values($tag);
            if (in_array(strtolower($tag), $addons, true)) {
                return make_clickable($value);
            }

            return strtolower($tag) === 'customer_account_link' && str_starts_with($value, 'http')
                ? '<a href="' . esc_url($value) . '">' . $value . '</a>'
                : $value;
        };
    }
}
