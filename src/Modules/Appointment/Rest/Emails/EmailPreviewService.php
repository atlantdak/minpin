<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Modules\Appointment\Rest\Emails;

use MinPin\Modules\Appointment\Rest\Settings\Handlers\EmailsSettingsHandler;
use MinPin\Modules\Appointment\Rest\Settings\OptionStoreInterface;
use MinPin\Modules\Appointment\Rest\Settings\OverlayOptionStore;
use MinPin\WordPress\Emails\Design\DarkModeApproximation;
use MinPin\WordPress\Emails\DraftOptionsScope;
use MinPin\WordPress\Emails\Email;
use MinPin\WordPress\Emails\EmailCatalog;
use MinPin\WordPress\Emails\EmailKit;
use MinPin\WordPress\Emails\Mailer;
use MinPin\WordPress\Emails\NewAccount;
use MinPin\WordPress\Emails\NotificationChannels;
use MinPin\WordPress\Emails\PlaceholderCatalog;
use MinPin\WordPress\Emails\PlainText;
use MinPin\WordPress\Emails\SampleBooking;
use WP_Error;

/**
 * Booking emails with unsaved settings and the sample booking, built exactly as
 * the sent ones and in the language of the site.
 *
 * EmailSender is not involved on purpose: its hooks and the log of the booking are
 * for real bookings.
 */
final class EmailPreviewService
{
    private const SNIPPET_LENGTH = 90;

    /** Together these know every placeholder of PlaceholderCatalog. */
    private const EMAILS_WITH_ALL_TAGS = [
        'customer_approved_payment', 'admin_approved_booking', 'employee_new_booking', EmailCatalog::ACCOUNT,
    ];

    /** @var \Closure(string, string, string): bool */
    private readonly \Closure $send;

    /**
     * @param \Closure(): string $siteUrl
     * @param (\Closure(string, string, string): bool)|null $send address, subject, HTML; null → the mailer of the site
     */
    public function __construct(
        private readonly EmailsSettingsHandler $settings,
        private readonly OptionStoreInterface $options,
        private readonly DraftOptionsScope $scope,
        private readonly EmailKit $kit,
        private readonly EmailCatalog $catalog,
        private readonly SampleBooking $sample,
        private readonly \Closure $siteUrl,
        ?\Closure $send = null,
    ) {
        $this->send = $send ?? static fn (string $to, string $subject, string $html): bool
            => (bool) apply_filters('minpin_mailer', new Mailer())->send($to, $subject, $html);
    }

    /** @param bool $isEmail not a notification of another channel */
    public function has(string $key, bool $isEmail = false): bool
    {
        $definition = $this->catalog->get($key);

        return $definition !== null && (!$isEmail || $definition->channel === NotificationChannels::EMAIL);
    }

    /**
     * Checks unsaved settings of the "emails" group as saving them would.
     *
     * @param array<string|int, mixed> $values
     * @return array<string, mixed>|WP_Error changes of options for preview() and sendTest()
     */
    public function draft(array $values): array|WP_Error
    {
        $overlay = new OverlayOptionStore($this->options);
        $result  = $this->settings->validateAndApply($values, $overlay);

        return $result instanceof WP_Error ? $result : $overlay->changes();
    }

    /**
     * @param array<string, mixed> $changes from draft()
     * @param bool $annotate mark the blocks of the email design
     * @param bool $dark roughly as email apps show it in dark mode
     * @return array{subject: string, snippet: string, html: string}
     */
    public function preview(string $key, array $changes, bool $annotate = false, bool $dark = false): array
    {
        return $this->withDraft($changes, function () use ($key, $annotate, $dark): array {
            $email = $this->email($key);
            if ($email->definition->channel !== NotificationChannels::EMAIL) {
                $text = $this->kit->texts->plain($email);

                return ['subject' => '', 'snippet' => rtrim(mb_substr(PlainText::oneLine($text), 0, self::SNIPPET_LENGTH)), 'html' => self::message($text, $dark)];
            }

            return [
                'subject' => $this->kit->texts->subject($email),
                'snippet' => rtrim(mb_substr(self::plain($this->kit->texts->body($email, $this->kit->tags->value($email, 'reservations_details') ?? '', '')), 0, self::SNIPPET_LENGTH)),
                'html'    => $this->kit->renderer->render($email, $annotate, $dark ? new DarkModeApproximation() : null),
            ];
        });
    }

    /**
     * Sends the email even when it is switched off.
     *
     * @param array<string, mixed> $changes from draft()
     */
    public function sendTest(string $key, string $to, array $changes): bool
    {
        // Sent inside, so the sender of the draft applies too.
        return $this->withDraft($changes, function () use ($key, $to): bool {
            $email = $this->email($key);

            return ($this->send)($to, PlainText::oneLine('[Test] ' . $this->kit->texts->subject($email)), $this->kit->renderer->render($email));
        });
    }

    /** @return array<string, string> placeholder => its plain text in the sample booking */
    public function sampleValues(): array
    {
        return $this->kit->locale->run(function (): array {
            $values = [];
            foreach (self::EMAILS_WITH_ALL_TAGS as $key) {
                $email = $this->email($key);
                foreach ((new PlaceholderCatalog())->everything() as ['tag' => $tag]) {
                    if (($values[$tag] ?? '') === '') {
                        $values[$tag] = self::plain($this->kit->tags->value($email, $tag) ?? '');
                    }
                }
            }

            return $values;
        });
    }

    /**
     * @template T
     * @param array<string, mixed> $changes
     * @param \Closure(): T $callback
     * @return T
     */
    private function withDraft(array $changes, \Closure $callback): mixed
    {
        return $this->scope->run($changes, fn (): mixed => $this->kit->locale->run($callback));
    }

    /** The email about the sample booking or its made-up customer. */
    private function email(string $key): Email
    {
        $definition = $this->catalog->get($key) ?? throw new \InvalidArgumentException('Unknown email: ' . $key);
        $sample     = $this->sample->build();

        return $key !== EmailCatalog::ACCOUNT
            ? Email::aboutBooking($definition, $sample, isSample: true)
            : Email::aboutAccount($definition, $sample, new NewAccount(
                name: $sample->getCustomerName(),
                email: $sample->getCustomerEmail(),
                phone: $sample->getCustomerPhone(),
                // There is no account to choose a password for.
                setupUrl: ($this->siteUrl)(),
            ), isSample: true);
    }

    /** The text of another channel as a message on a phone. */
    private static function message(string $text, bool $dark): string
    {
        [$page, $bubble, $ink] = $dark ? ['#1c1c1e', '#3a3a3c', '#f5f5f7'] : ['#ffffff', '#e9e9eb', '#1c1c1e'];

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>'
            . "<body style=\"margin:0;padding:24px 16px;background:{$page}\">"
            . "<div style=\"max-width:320px;padding:10px 14px;border-radius:18px;background:{$bubble};color:{$ink};"
            . 'font:16px/1.4 -apple-system,\'Segoe UI\',Roboto,Arial,sans-serif;white-space:pre-wrap;overflow-wrap:anywhere">'
            . esc_html($text) . '</div></body></html>';
    }

    private static function plain(string $html): string
    {
        // Paragraphs and list items must not run together.
        $html = preg_replace('@<(?:br|/p|/li|/div|/h[1-6]|/t[dr])\b@i', ' $0', $html) ?? $html;

        return PlainText::oneLine(html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
