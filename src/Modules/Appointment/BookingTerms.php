<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment;

/** The page customers must accept before booking. */
final class BookingTerms
{
    public function __construct(private readonly SettingsAdapter $settings)
    {
    }

    /**
     * Null when nothing has to be accepted: no page is chosen, or visitors cannot open it.
     *
     * @return array{title: string, url: string}|null
     */
    public function page(): ?array
    {
        $id = $this->settings->getTermsPageId();
        // get_post(0) would be the current post.
        $page = $id > 0 ? get_post($id) : null;
        $url  = $page !== null && $page->post_status === 'publish' ? get_permalink($page) : false;
        if (!is_string($url) || $url === '') {
            return null;
        }

        return [
            'title' => trim(html_entity_decode(wp_strip_all_tags((string) $page->post_title), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            'url'   => $url,
        ];
    }
}
