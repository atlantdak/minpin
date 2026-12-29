<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails\Design;

use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\WordPress\Emails\CancelLinkInterface;
use MinPin\WordPress\Emails\Email;
use MinPin\WordPress\Emails\EmailFormat;
use MinPin\WordPress\Emails\EmailLocale;
use MinPin\WordPress\Emails\EmailTags;
use MinPin\WordPress\Emails\EmailTexts;
use MinPin\WordPress\Emails\PlainText;

/** Builds an email from the blocks of the email design. */
final class EmailRenderer
{
    public const STANDARD_FOOTER = '{site_title} · {site_link}';

    public function __construct(
        private readonly EmailDesignOption $option,
        private readonly EmailTexts $texts,
        private readonly EmailTags $tags,
        private readonly BookingDetailsCard $details,
        private readonly EmailBlockRenderer $blocks,
        private readonly EmailRenderEnvironmentInterface $env,
        private readonly CancelLinkInterface $cancelLink,
        private readonly EmailLocale $locale,
        private readonly EmailFormat $format = new EmailFormat(),
    ) {
    }

    /**
     * @param bool $annotate mark the blocks, for the preview
     * @param ColorMapper|null $colors DarkModeApproximation for the dark preview
     */
    public function render(Email $email, bool $annotate = false, ?ColorMapper $colors = null): string
    {
        return $this->locale->run(fn (): string => $this->build($email, $annotate, $colors));
    }

    private function build(Email $email, bool $annotate, ?ColorMapper $colors): string
    {
        $look   = new EmailLook($this->option->design(), $colors);
        $button = $this->hasCancelButton($email);

        return $this->blocks->render($look, new RenderContext(
            headingText: $this->texts->heading($email),
            bodyHtml: $this->texts->body($email, $this->details->render($email->visits, $look, $annotate, $email->booking->getCurrency(), $email->definition->audience !== 'employee'), $look->paragraph()),
            footerHtml: $this->footer($look),
            siteTitle: $this->env->siteTitle(),
            siteUrl: $this->env->siteUrl(),
            language: $this->env->language(),
            rtl: $this->env->isRtl(),
            logoUrl: $this->env->logoUrl($look->design->int('design_logo_id')),
            showButton: $button,
            buttonUrl: $button ? $this->tags->cancelUrl($email) : '',
            cancelUntil: $button ? $this->cancelUntil($email) : null,
            annotate: $annotate,
        ));
    }

    /** Only where the link works: the cancel page refuses all other bookings. */
    private function hasCancelButton(Email $email): bool
    {
        return $email->hasCancelLink()
            && $email->isAboutWholeBooking()
            && $email->booking->getStatus()->canTransitionTo(BookingStatus::Cancelled)
            && $this->cancelLink->worksFor($email->booking);
    }

    /** The visit that starts first ends online cancelling. */
    private function cancelUntil(Email $email): ?string
    {
        $starts = array_map(static fn (Reservation $visit): \DateTimeImmutable => $visit->getStart()->getLocal(), $email->visits);

        return $starts === [] ? null : sprintf(
            /* translators: %s: date and time. */
            __('Plans changed? You can cancel until %s.', 'minpin'),
            html_entity_decode($this->format->dateTime(min($starts)), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        );
    }

    /** An address as people read it: "clara.test". */
    public static function shortUrl(string $url): string
    {
        return rtrim((string) preg_replace('@^https?://@i', '', $url), '/');
    }

    /** Small print: plain text with the site name and address, any other placeholder is left out. */
    private function footer(EmailLook $look): string
    {
        $text = trim(PlainText::normalizeLineEnds($this->env->footerText()));
        $url  = $this->env->siteUrl();
        $html = '';
        foreach (preg_split('/(\{[\w-]+\})/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $index => $piece) {
            $html .= match (true) {
                $index % 2 === 0                      => str_replace("\n", '<br>', esc_html($piece)),
                strtolower($piece) === '{site_title}' => esc_html($this->env->siteTitle()),
                strtolower($piece) === '{site_link}'  => '<a href="' . esc_url($url) . '" style="color:' . $look->footer
                    . ';text-decoration:underline">' . esc_html(self::shortUrl($url)) . '</a>',
                default                               => '',
            };
        }

        return trim($html);
    }
}
