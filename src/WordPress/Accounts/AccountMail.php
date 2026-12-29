<?php

declare(strict_types=1);

namespace MinPin\WordPress\Accounts;

use MinPin\WordPress\Emails\Design\ContrastColor;
use MinPin\WordPress\Emails\Design\EmailDesignOption;
use MinPin\WordPress\Emails\Design\EmailLook;
use MinPin\WordPress\Emails\Mailer;

/** Emails about an account. They carry links, never a password. */
class AccountMail
{
    /** @param int $userId its language is the language of the email */
    public function invitation(int $userId, string $to, string $name, string $role, string $passwordUrl): bool
    {
        return $this->send($userId, $to, static fn (string $site): array => [
            /* translators: %s: name of the site. */
            sprintf(__('You are invited to the team of %s', 'minpin'), $site),
            [
                /* translators: %s: a person's name. */
                sprintf(__('Hello, %s!', 'minpin'), $name),
                /* translators: 1: name of the site, 2: a role, for example "Receptionist". */
                sprintf(__('You now have access to %1$s. Your role: %2$s.', 'minpin'), $site, $role),
                /* translators: %s: an email address. */
                sprintf(__('Choose a password, then sign in with the address %s.', 'minpin'), $to),
            ],
            [[__('Choose a password', 'minpin'), $passwordUrl]],
            self::validForADay(),
        ]);
    }

    /** To a site of a network. The words are the same whether or not the person already has an account. */
    public function networkInvitation(int $userId, string $to, string $name, string $role, string $joinUrl, string $passwordUrl): bool
    {
        return $this->send($userId, $to, static fn (string $site): array => [
            /* translators: %s: name of the site. */
            sprintf(__('You are invited to the team of %s', 'minpin'), $site),
            [
                /* translators: %s: a person's name. */
                sprintf(__('Hello, %s!', 'minpin'), $name),
                /* translators: 1: name of the site, 2: a role, for example "Receptionist". */
                sprintf(__('You are invited to join %1$s. Your role: %2$s.', 'minpin'), $site, $role),
                /* translators: %s: an email address. */
                sprintf(__('First accept the invitation. If you have no password yet, choose one, then sign in with the address %s.', 'minpin'), $to),
            ],
            [[__('Accept the invitation', 'minpin'), $joinUrl], [__('Choose a password', 'minpin'), $passwordUrl]],
            self::validForADay(),
        ]);
    }

    public function passwordLink(int $userId, string $to, string $name, string $passwordUrl): bool
    {
        return $this->send($userId, $to, static fn (string $site): array => [
            /* translators: %s: name of the site. */
            sprintf(__('Choose a new password for %s', 'minpin'), $site),
            [
                /* translators: %s: a person's name. */
                sprintf(__('Hello, %s!', 'minpin'), $name),
                /* translators: %s: name of the site. */
                sprintf(__('An administrator of %s sent you a link to choose a new password. Until you do, the present one works.', 'minpin'), $site),
            ],
            [[__('Choose a password', 'minpin'), $passwordUrl]],
            self::validForADay(),
        ]);
    }

    public function confirmEmail(int $userId, string $to, string $name, string $confirmUrl): bool
    {
        return $this->send($userId, $to, static fn (string $site): array => [
            /* translators: %s: name of the site. */
            sprintf(__('Confirm your new email for %s', 'minpin'), $site),
            [
                /* translators: %s: a person's name. */
                sprintf(__('Hello, %s!', 'minpin'), $name),
                /* translators: %s: name of the site. */
                sprintf(__('You asked to use this address for your account on %s. Open the link in the browser where you are signed in.', 'minpin'), $site),
            ],
            [[__('Confirm the address', 'minpin'), $confirmUrl]],
            __('If it wasn’t you, ignore this email: nothing will change.', 'minpin'),
        ]);
    }

    /** Sent instead of confirmEmail(), so that nobody learns from the panel that the address is in use. */
    public function emailInUse(string $to): bool
    {
        return $this->send(0, $to, static fn (string $site): array => [
            sprintf(/* translators: %s: name of the site. */ __('Your address was entered on %s', 'minpin'), $site),
            [__('Somebody asked to use this address for another account. It already belongs to your account, so nothing has changed.', 'minpin')],
            [],
            __('You don’t need to do anything.', 'minpin'),
        ]);
    }

    private static function validForADay(): string
    {
        return __('The password link works once and for 24 hours. If you did not expect this email, ignore it.', 'minpin');
    }

    /** @param \Closure(string): array{string, list<string>, list<array{string, string}>, string} $write site name => [subject, paragraphs, buttons, note] */
    private function send(int $userId, string $to, \Closure $write): bool
    {
        $switched = $userId > 0 ? switch_to_user_locale($userId) : switch_to_locale(get_locale());
        try {
            $site = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
            [$subject, $paragraphs, $buttons, $note] = $write($site !== '' ? $site : (string) wp_parse_url(home_url(), PHP_URL_HOST));

            return (bool) apply_filters('minpin_mailer', new Mailer())->send($to, $subject, self::html($paragraphs, $buttons, $note));
        } finally {
            if ($switched) {
                restore_previous_locale();
            }
        }
    }

    /**
     * @param list<string> $paragraphs
     * @param list<array{string, string}> $buttons
     */
    private static function html(array $paragraphs, array $buttons, string $note): string
    {
        $look = new EmailLook((new EmailDesignOption())->design());
        $body = '';
        foreach ($paragraphs as $text) {
            $body .= '<p style="margin:0 0 16px;' . $look->type($look->text, $look->size()) . '">' . esc_html($text) . '</p>';
        }
        foreach ($buttons as [$label, $url]) {
            $body .= '<p style="margin:0 0 16px"><a href="' . esc_url($url) . '" style="display:inline-block;padding:12px 20px;border-radius:8px;text-decoration:none;background:'
                . $look->button . ';' . $look->type(ContrastColor::on($look->button), $look->size(), 600) . '">' . esc_html($label) . '</a></p>';
        }

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>'
            . '<body style="margin:0;padding:24px 12px;background:' . $look->page . '">'
            . '<div style="max-width:560px;margin:0 auto;padding:24px;border-radius:12px;border:1px solid ' . $look->cardBorder . ';background:' . $look->card . ';' . EmailLook::WRAP . '">'
            . $body
            . '<p style="margin:0;' . $look->type($look->mutedText, $look->size(-2)) . '">' . esc_html($note) . '</p>'
            . '</div></body></html>';
    }
}
