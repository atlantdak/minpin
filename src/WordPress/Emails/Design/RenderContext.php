<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails\Design;

/**
 * What one email says, apart from the shared look.
 */
final class RenderContext
{
    public function __construct(
        /** Plain text; '' → no heading block. */
        public readonly string $headingText,
        /** Ready HTML of the "Email text" block. */
        public readonly string $bodyHtml,
        /** Ready HTML; '' → no footer block. */
        public readonly string $footerHtml,
        /** Plain text. */
        public readonly string $siteTitle,
        public readonly string $siteUrl,
        /** Language tag, e.g. "en-US". */
        public readonly string $language,
        public readonly bool $rtl = false,
        /** null → the site name instead of a picture. */
        public readonly ?string $logoUrl = null,
        public readonly bool $showButton = false,
        public readonly string $buttonUrl = '',
        /** Plain text under the button. */
        public readonly ?string $cancelUntil = null,
        /** Mark the blocks with data-minpin-block, for the preview only. */
        public readonly bool $annotate = false,
    ) {
    }
}
