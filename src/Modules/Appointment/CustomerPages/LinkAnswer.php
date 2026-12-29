<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerPages;

/** How a direct link is answered: a redirect, a calendar file or a page in the theme of the site. */
final class LinkAnswer
{
    private function __construct(
        public readonly string $redirect = '',
        public readonly string $file = '',
        public readonly int $pageId = 0,
        public readonly string $title = '',
        public readonly string $content = '',
        public readonly ?string $required = null,
        public readonly int $status = 200,
    ) {
    }

    public static function redirect(string $url): self
    {
        return new self(redirect: $url);
    }

    public static function file(string $content): self
    {
        return new self(file: $content);
    }

    /**
     * @param string      $content  of the built-in page
     * @param int         $pageId   the page of the site to show instead; 0 or a deleted page = the built-in one
     * @param string|null $required shortcode the page of the site must have, '' = none;
     *                              null = $content is shown there too, in place of its own
     */
    public static function page(string $title, string $content, int $pageId = 0, ?string $required = null, int $status = 200): self
    {
        return new self(pageId: $pageId, title: $title, content: $content, required: $required, status: $status);
    }
}
