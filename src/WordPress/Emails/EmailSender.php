<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\Addons\AddonHook;
use MinPin\WordPress\Emails\Design\EmailRenderer;

/** Sends one email unless it is switched off, and writes that down in the history of the booking. */
final class EmailSender
{
    /**
     * Filter: list<callable(Email): iterable<int|string, string>>. Each gives the files of its add-on
     * for this email: absolute paths, a text key is the name of the file in the email.
     */
    public const ATTACHMENTS_FILTER = 'minpin_email_attachments';

    /** @var \Closure(string, string, string, array<int|string, string>): bool */
    private readonly \Closure $mail;

    /** @param (\Closure(string, string, string, array<int|string, string>): bool)|null $mail recipients, subject, HTML, attachments; null → the mailer of the site */
    public function __construct(
        private readonly EmailTexts $texts,
        private readonly EmailRenderer $renderer,
        private readonly EmailLocale $locale,
        private readonly ActivityLogger $activity,
        ?\Closure $mail = null,
    ) {
        $this->mail = $mail ?? static fn (string $to, string $subject, string $html, array $attachments): bool
            => (bool) apply_filters('minpin_mailer', new Mailer())->send($to, $subject, $html, $attachments);
    }

    public static function isOn(EmailDefinition $definition): bool
    {
        return (bool) get_option(EmailOptions::name($definition->optionName, 'enable'), !$definition->isOffByDefault())
            && !apply_filters('minpin_prevent_' . $definition->optionName, false);
    }

    /** @return bool|null whether the mail server took it; null when the email is switched off or has no addresses of its own */
    public function send(Email $email): ?bool
    {
        if (!$email->isAgain && !$this->isOn($email->definition)) {
            return null;
        }
        $to = $this->recipients($email);
        if ($to === '' && $email->definition->audience === 'address') {
            return null;
        }
        if ($to === '') {
            $this->log($email, 'email_no_recipients');
        }
        $sent = $to !== '' && $this->deliver($email, $to);
        // After a refusal the email may be tried again, and the copy goes with that one.
        $others = $sent || $to === '' ? $this->copyRecipients($email) : '';
        if ($others !== '') {
            $this->deliver($email->copy(), $others);
        }

        return $sent;
    }

    private function deliver(Email $email, string $to): bool
    {
        // A translation plugin may choose the language of the email here.
        do_action('minpin_set_language_before_send_' . $email->definition->audience . '_email', $email, $email->booking);
        do_action('minpin_before_send_email', $email, $email->booking);
        $sent = $this->locale->run(fn (): bool => ($this->mail)(
            $to,
            $this->texts->subject($email),
            $this->renderer->render($email),
            $this->attachments($email),
        ));
        do_action('minpin_after_send_email', $email, $email->booking);

        $this->log($email, match (true) {
            $email->isCopy             => $sent ? 'email_sent_copy' : 'email_failed_copy',
            $email->isAgain && $sent   => 'email_resent_customer',
            default                    => ($sent ? 'email_sent_' : 'email_failed_') . $email->definition->audience,
        });

        return $sent;
    }

    private function recipients(Email $email): string
    {
        if ($email->account !== null) {
            // Never anybody else: the link in it opens the account.
            return is_email($email->account->email) ? $email->account->email : '';
        }
        if ($email->definition->audience === 'address') {
            return $this->others($email->definition);
        }
        if ($email->definition->audience !== 'admin') {
            $address = trim($email->definition->audience === 'employee' ? $email->employeeAddress : $email->booking->getCustomerEmail());

            return SingleAddress::isValid($address) ? $address : '';
        }

        return implode(', ', array_filter([
            trim(Mailer::adminEmail()),
            $this->others($email->definition),
        ], static fn (string $address): bool => $address !== ''));
    }

    /**
     * They get an email of their own: the customer must not see their addresses, nor they the
     * link that cancels the booking. The administrator's emails simply go to all of them.
     */
    private function copyRecipients(Email $email): string
    {
        return $email->isAgain || in_array($email->definition->audience, ['admin', 'address'], true) || !$email->definition->hasRecipients()
            ? ''
            : $this->others($email->definition);
    }

    private function others(EmailDefinition $definition): string
    {
        $option = EmailOptions::name($definition->optionName, 'recipients');
        $others = apply_filters('minpin_translate_string', get_option($option, ''), $option);

        return is_string($others) ? trim($others) : '';
    }

    /**
     * An email goes out without the files that could not be made.
     *
     * @return array<int|string, string>
     */
    private function attachments(Email $email): array
    {
        $files     = [];
        $providers = AddonHook::read(self::ATTACHMENTS_FILTER);
        if ($providers === null) {
            $this->log($email, 'email_attachment_failed');
        }
        foreach ($providers ?? [] as $provider) {
            try {
                foreach ($provider($email) as $name => $path) {
                    if (!is_file($path) || !is_readable($path)) {
                        throw new \UnexpectedValueException('No such file.');
                    }
                    if (is_string($name)) {
                        $files[$name] = $path;
                    } else {
                        $files[] = $path;
                    }
                }
            } catch (\Throwable $e) {
                AddonHook::report(self::ATTACHMENTS_FILTER . ' for the email ' . $email->definition->key, $e);
                $this->log($email, 'email_attachment_failed');
            }
        }

        return $files;
    }

    private function log(Email $email, string $code): void
    {
        $this->activity->log('booking', (int) $email->booking->getId(), 'log_entry', new ActivityNote($code, ['email' => $email->definition->key]));
    }
}
