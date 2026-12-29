<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\FormPage;

use MinPin\Modules\Appointment\Support\PublishedFormCheck;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Response;
use WP_REST_Server;

/**
 * GET /minpin/v1/form-page — the published page with the booking form, if there is one.
 * POST — makes such a page. Whoever does it must be allowed to publish pages in WordPress too.
 */
final class FormPageController extends WP_REST_Controller
{
    public const CAP = 'minpin_manage_settings';

    private const PAGE_CAP = 'publish_pages';

    public function __construct(private readonly CapChecker $capChecker)
    {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'form-page';
    }

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'read'],
                'permission_callback' => fn (): bool|WP_Error => $this->allow(self::CAP),
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create'],
                'permission_callback' => fn (): bool|WP_Error => $this->allow(self::CAP, self::PAGE_CAP),
            ],
        ]);
    }

    public function read(): WP_REST_Response
    {
        return $this->answer(PublishedFormCheck::pageId(), 200);
    }

    public function create(): WP_REST_Response|WP_Error
    {
        if (PublishedFormCheck::isPlaced()) {
            return ErrorFactory::custom('minpin_form_page_exists', __('The booking form is already on a page of your website.', 'minpin'), 409);
        }

        // The page is for visitors: its title is in the language of the site, not of the administrator.
        $switched = switch_to_locale(get_locale());
        $title    = __('Book an appointment', 'minpin');
        if ($switched) {
            restore_previous_locale();
        }

        $id = wp_insert_post([
            'post_type'    => 'page',
            'post_status'  => 'publish',
            'post_title'   => $title,
            'post_content' => '<!-- wp:minpin/appointment-form /-->',
        ], true);

        return $id instanceof WP_Error
            ? ErrorFactory::custom('minpin_form_page_failed', __('WordPress could not create the page. Please try again.', 'minpin'), 500)
            : $this->answer($id, 201);
    }

    private function allow(string ...$caps): bool|WP_Error
    {
        foreach ($caps as $cap) {
            if (!$this->capChecker->can($cap)) {
                return ErrorFactory::insufficientCapability($cap);
            }
        }

        return true;
    }

    private function answer(?int $pageId, int $status): WP_REST_Response
    {
        return new WP_REST_Response([
            'page'       => $pageId === null ? null : [
                'title'    => html_entity_decode(get_the_title($pageId), ENT_QUOTES),
                'url'      => (string) get_permalink($pageId),
                'edit_url' => get_edit_post_link($pageId, 'raw'),
            ],
            'can_create' => $this->capChecker->can(self::PAGE_CAP),
        ], $status);
    }
}
