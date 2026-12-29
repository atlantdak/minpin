<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

/** Sends HTML emails from the address and name in the settings. */
class Mailer
{
    public static function adminEmail(): string
    {
        return (string) (get_option('minpin_admin_email', '') ?: get_bloginfo('admin_email'));
    }

    public static function fromEmail(): string
    {
        return (string) (get_option('minpin_from_email', '') ?: self::adminEmail());
    }

    public static function fromName(): string
    {
        $name = (string) get_option('minpin_from_name', '');

        return $name !== ''
            ? (string) apply_filters('minpin_translate_string', $name, 'minpin_from_name')
            : wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
    }

    /**
     * @param string $to one address or several with commas
     * @param array<int|string, string> $attachments paths of files; a text key is the name in the email
     */
    public function send(string $to, string $subject, string $html, array $attachments = []): bool
    {
        $filters = [
            'wp_mail_from'         => static fn (): string => sanitize_email(self::fromEmail()),
            'wp_mail_from_name'    => static fn (): string => wp_specialchars_decode(esc_html(self::fromName()), ENT_QUOTES),
            'wp_mail_content_type' => static fn (): string => 'text/html',
        ];
        foreach ($filters as $hook => $filter) {
            add_filter($hook, $filter);
        }
        try {
            return (bool) wp_mail($to, $subject, $html, '', $attachments);
        } finally {
            foreach ($filters as $hook => $filter) {
                remove_filter($hook, $filter);
            }
        }
    }
}
