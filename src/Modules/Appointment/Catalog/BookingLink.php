<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Catalog;

use MinPin\Modules\Appointment\SettingsAdapter;

/**
 * The address of "Book": the page of the settings, or the present one when the form is on it, with
 * the choice in the query. The form reads and checks it (core/booking-link.js) and answers clicks
 * without leaving a page it is on.
 */
class BookingLink
{
    private const PARAMETERS = ['service', 'employee', 'location', 'category'];

    /** @var array<int, string> */
    private array $ofPost = [];

    private ?string $chosen = null;

    public function __construct(private readonly SettingsAdapter $settings)
    {
    }

    /**
     * @param array<string, int> $choice ids by service, employee, location or category; 0 is no choice
     * @return string '' when there is nowhere to book
     */
    public function to(array $choice): string
    {
        $page = $this->chosenPage() ?: $this->presentPage();
        if ($page === '') {
            return '';
        }
        $query = [];
        foreach (self::PARAMETERS as $name) {
            if (($choice[$name] ?? 0) > 0) {
                $query['minpin_' . $name] = $choice[$name];
            }
        }

        return add_query_arg($query, $page);
    }

    public function chosenPage(): string
    {
        if ($this->chosen === null) {
            $id   = $this->settings->getBookingPageId();
            // get_post(0) would be the current post.
            $page = $id > 0 ? get_post($id) : null;

            $this->chosen = $page?->post_status === 'publish' ? (string) get_permalink($page) : '';
        }

        return $this->chosen;
    }

    private function presentPage(): string
    {
        $post = get_post((int) get_the_ID());
        if (!$post instanceof \WP_Post) {
            return '';
        }

        return $this->ofPost[$post->ID] ??= has_block('minpin/appointment-form', $post) || has_shortcode($post->post_content, 'minpin_appointment_form')
            ? (string) get_permalink($post)
            : '';
    }
}
