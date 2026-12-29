<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

use MinPin\Core\Addons\AddonHook;

/**
 * Placeholders that add-ons add to the booking emails. The email about a new account has none of them.
 *
 * Filter minpin_email_tags: array<string, array{
 *     label: string, description?: string, sample?: string, emails?: list<string>, value: callable(Email): (string|int|float|null)
 * }> by the name of the tag: small Latin letters, digits and "_". Value and sample are plain text,
 * escaped here. The standard texts of the emails with the keys in "emails" have the tag. Previews show the sample: their booking is made up, and a real one may have its number.
 */
final class AddonEmailTags
{
    public const FILTER = 'minpin_email_tags';

    /** @return list<array{tag:string,label:string,group:string,block:bool,description:string}> */
    public function placeholders(): array
    {
        $out = [];
        foreach ($this->all() as $tag => $definition) {
            $out[] = [
                'tag'         => $tag,
                'label'       => $definition['label'],
                'group'       => 'addons',
                'block'       => false,
                'description' => self::text($definition['description'] ?? ''),
            ];
        }

        return $out;
    }

    /** @return list<string> tags of the standard text of an email */
    public function ofStandardText(string $key): array
    {
        return array_keys(array_filter(
            $this->all(),
            static fn (array $definition): bool => is_array($definition['emails'] ?? null) && in_array($key, $definition['emails'], true),
        ));
    }

    /** @return string|null HTML; null: no add-on has this tag */
    public function value(Email $email, string $tag): ?string
    {
        $definition = $this->all()[$tag] ?? null;
        if ($definition === null) {
            return null;
        }
        if ($email->isSample) {
            return self::html(self::text($definition['sample'] ?? ''));
        }
        try {
            return self::html((string) $definition['value']($email));
        } catch (\Throwable $e) {
            AddonHook::report(self::FILTER . " {{$tag}}", $e);

            return '';
        }
    }

    /** @return array<string, array<string, mixed>> without the names MinPin uses itself */
    private function all(): array
    {
        $catalog = new PlaceholderCatalog();
        $own     = array_column([...$catalog->all(), ...$catalog->visit(), ...$catalog->account()], 'tag');

        return array_filter(
            AddonHook::read(self::FILTER) ?? [],
            static fn (mixed $definition, string|int $tag): bool => AddonHook::isName($tag)
                && !in_array($tag, $own, true)
                && is_array($definition)
                && is_string($definition['label'] ?? null)
                && is_callable($definition['value'] ?? null),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    private static function html(string $text): string
    {
        return str_replace("\n", '<br>', esc_html($text));
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
