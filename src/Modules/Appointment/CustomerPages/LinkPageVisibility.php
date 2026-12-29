<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerPages;

use MinPin\WordPress\Brand\Brand;

/**
 * The pages chosen for the cancel link make sense only with the link: a chosen page becomes
 * private, a page that is no longer chosen is public again.
 */
final class LinkPageVisibility
{
    public static function register(): void
    {
        $titles = [
            'minpin_booking_cancellation_page' => static fn (): string => __('Cancel booking', 'minpin'),
            'minpin_booking_cancelled_page'    => static fn (): string => __('Booking cancelled', 'minpin'),
        ];
        foreach (array_keys($titles) as $option) {
            add_action("update_option_{$option}", static fn (mixed $old, mixed $new) => self::change((int) $old, (int) $new), 10, 2);
            // The first value ever saved is added, not updated.
            add_action("add_option_{$option}", static fn (mixed $name, mixed $new) => self::change(0, (int) $new), 10, 2);
        }
        add_filter('display_post_states', static function (array $states, \WP_Post $post) use ($titles): array {
            foreach ($titles as $option => $title) {
                if ($post->ID === (int) get_option($option, 0)) {
                    $states[$option] = Brand::name() . ': ' . $title();
                }
            }

            return $states;
        }, 10, 2);
    }

    /** Settings offer published pages only, so "public again" is what the page was before. */
    public static function change(int $old, int $new): void
    {
        // It may have moved to the other role in the same save.
        if ($old !== (int) get_option('minpin_booking_cancellation_page', 0) && $old !== (int) get_option('minpin_booking_cancelled_page', 0)) {
            self::replaceStatus($old, 'private', 'publish');
        }
        self::replaceStatus($new, 'publish', 'private');
    }

    /** Drafts and deleted pages stay as they are. get_post(0) would be the current post. */
    private static function replaceStatus(int $id, string $from, string $to): void
    {
        $page = $id > 0 ? get_post($id) : null;
        if ($page !== null && $page->post_status === $from) {
            wp_update_post(['ID' => $id, 'post_status' => $to]);
        }
    }
}
