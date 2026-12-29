<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\WordPress\Emails\Design\BookingDetailsCard;
use MinPin\WordPress\Emails\Design\EmailBlockRenderer;
use MinPin\WordPress\Emails\Design\EmailDesignOption;
use MinPin\WordPress\Emails\Design\EmailRenderer;
use MinPin\WordPress\Emails\Design\EmailRenderEnvironmentInterface;

/** The parts that write and send emails, put together once: sent emails and previews share them. */
final class EmailKit
{
    public readonly EmailTags $tags;

    public readonly EmailTexts $texts;

    public readonly EmailRenderer $renderer;

    public readonly NotificationSender $sender;

    /** @param (\Closure(string, string, string, array<int|string, string>): bool)|null $mail see EmailSender */
    public function __construct(
        VisitTagValues $names,
        BookingLookups $lookups,
        CancelLinkInterface $cancelLink,
        EmailRenderEnvironmentInterface $site,
        ActivityLogger $activity,
        public readonly EmailLocale $locale = new EmailLocale(),
        EmailFormat $format = new EmailFormat(),
        EmailDesignOption $design = new EmailDesignOption(),
        EmailOptions $options = new EmailOptions(),
        ?\Closure $mail = null,
    ) {
        $details        = new BookingDetailsCard($names, $format);
        $this->tags     = new EmailTags($names, $details, $lookups, $cancelLink, $site, $format);
        $this->texts    = new EmailTexts($options, new PlainTextRenderer(new PlaceholderCatalog()), $this->tags);
        $this->renderer = new EmailRenderer(
            $design, $this->texts, $this->tags, $details, new EmailBlockRenderer(), $site, $cancelLink, $locale, $format,
        );
        $this->sender   = new NotificationSender(
            new EmailSender($this->texts, $this->renderer, $locale, $activity, $mail),
            $this->texts,
            $locale,
            $activity,
        );
    }
}
