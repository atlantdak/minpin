<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerPages;

/** Sends a LinkAnswer: redirects, downloads, or puts the page into the main query of WordPress. */
final class LinkPageRenderer
{
    /** Never cached or indexed, and the address, which is a key to the booking, stays on the site. */
    public static function protect(): void
    {
        nocache_headers();
        header('Referrer-Policy: same-origin');
        add_filter('wp_robots', 'wp_robots_no_robots');
    }

    public static function send(LinkAnswer $answer): void
    {
        if ($answer->redirect !== '') {
            // Our own address; 303: the browser opens it with GET, so a reload does not repeat the POST.
            wp_safe_redirect($answer->redirect, 303);
            exit;
        }
        if ($answer->file !== '') {
            header('Content-Type: text/calendar; charset=utf-8');
            header('Content-Disposition: attachment; filename="booking.ics"');
            echo $answer->file; // phpcs:ignore WordPress.Security.EscapeOutput -- text/calendar
            exit;
        }

        status_header($answer->status);
        self::show(self::post($answer));
    }

    public static function post(LinkAnswer $answer): \WP_Post
    {
        $page = $answer->pageId > 0 ? get_post($answer->pageId) : null;
        if (!$page instanceof \WP_Post || $page->post_status === 'trash') {
            return self::builtIn($answer);
        }

        $page = clone $page;
        // The page is private, so that visitors without a link do not see it.
        $page->post_status = 'publish';
        if ($answer->required === null) {
            $page->post_content = $answer->content;
        } elseif ($answer->required !== '' && !str_contains($page->post_content, trim($answer->required, '[]'))) {
            $page->post_content .= "\n\n" . $answer->required;
        }

        return $page;
    }

    /** ID 0: functions of WordPress and of themes take it as "the current post". */
    private static function builtIn(LinkAnswer $answer): \WP_Post
    {
        $now = current_time('mysql');

        return new \WP_Post((object) [
            'ID'             => 0,
            'post_author'    => 0,
            'post_date'      => $now,
            'post_date_gmt'  => get_gmt_from_date($now),
            'post_title'     => $answer->title,
            'post_content'   => $answer->content,
            'post_status'    => 'publish',
            'comment_status' => 'closed',
            'ping_status'    => 'closed',
            'post_name'      => 'minpin-booking',
            'post_type'      => 'page',
            'filter'         => 'raw',
        ]);
    }

    private static function show(\WP_Post $page): void
    {
        global $wp, $wp_query;

        $wp_query->init();
        $wp_query->query      = [];
        // WP_Query::get_posts() would add the last three; the loop reads them. Without "all" it loads the page
        // from the database again, without the answer in it.
        $wp_query->query_vars = ['fields' => 'all', 'update_post_meta_cache' => false, 'update_post_term_cache' => false] + $wp_query->fill_query_vars([]);

        $wp_query->post              = $page;
        $wp_query->posts             = [$page];
        $wp_query->queried_object    = $page;
        $wp_query->queried_object_id = $page->ID;
        $wp_query->post_count        = 1;
        $wp_query->found_posts       = 1;
        $wp_query->max_num_pages     = 1;
        $wp_query->is_page           = true;
        $wp_query->is_singular       = true;
        $wp->register_globals();

        // It would send the visitor to the address of the page, without the link.
        remove_action('template_redirect', 'redirect_canonical');
        add_filter('comments_open', '__return_false');
        add_filter('body_class', static fn (array $classes): array => [...$classes, 'minpin-booking-page']);
        if ($page->ID === 0) {
            // Comments "of post 0" are the comments of the whole site.
            add_filter('comments_array', '__return_empty_array');
            add_filter('render_block_core/comments', '__return_empty_string');
            add_action('admin_bar_menu', static fn (\WP_Admin_Bar $bar) => $bar->remove_node('edit'), 100);
        }
    }
}
