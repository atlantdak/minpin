<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Support;

/**
 * Is the booking form in the content of a published page? Reads post content only: a form placed
 * in a widget or a theme template is not found, so the first-run step stays open there.
 */
final class PublishedFormCheck
{
    private const MARKERS = ['wp:minpin/appointment-form', '[minpin_appointment_form'];

    public static function isPlaced(): bool
    {
        return self::pageId() !== null;
    }

    public static function pageId(): ?int
    {
        foreach (self::MARKERS as $marker) {
            $found = get_posts([
                'post_type'        => 'any',
                'post_status'      => 'publish',
                's'                => $marker,
                'sentence'         => true,
                'fields'           => 'ids',
                'numberposts'      => 1,
                // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- The form may be in any language of the site.
                'suppress_filters' => true,
            ]);
            if ($found !== []) {
                return (int) $found[0];
            }
        }

        return null;
    }
}
