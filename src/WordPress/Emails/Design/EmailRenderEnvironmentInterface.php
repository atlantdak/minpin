<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails\Design;

/**
 * Everything the email design needs from WordPress apart from the design itself.
 */
interface EmailRenderEnvironmentInterface
{
    /** Plain text. */
    public function siteTitle(): string;

    public function siteUrl(): string;

    /** Language tag, e.g. "en-US". */
    public function language(): string;

    public function isRtl(): bool;

    /** The saved footer (translated) or the standard one. */
    public function footerText(): string;

    /** Address of the logo: the Media Library picture, else the "Logo URL" setting, else that of the brand, else ''. */
    public function logoUrl(int $attachmentId): string;

    /** The customer account page, or the site when none is chosen. */
    public function accountUrl(): string;
}
