<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Bookings;

use MinPin\Core\Security\RateLimiter;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Reminders\BookingEmailsReport;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\WordPress\Emails\Email;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Emails of one booking.
 *
 * Routes:
 *   GET  /minpin/v1/bookings/{id}/emails              — sent, still to come, and what can be sent again
 *   POST /minpin/v1/bookings/{id}/resend-confirmation — the confirmation once more, to the customer only
 */
final class BookingEmailsController extends WP_REST_Controller
{
    private const READ_CAP   = 'minpin_read_bookings';
    private const MANAGE_CAP = 'minpin_manage_bookings';

    /** A mailbox must not be flooded, whoever presses the button. */
    private const PER_BOOKING_AN_HOUR = 3;

    private const PER_USER_AN_HOUR = 30;

    /**
     * @param BookingRepository $bookings only those the viewer may see
     * @param \Closure(Email): ?bool $send
     */
    public function __construct(
        private readonly BookingRepository $bookings,
        private readonly BookingEmailsReport $report,
        private readonly \Closure $send,
        private readonly CapChecker $capChecker,
        private readonly RateLimiter $rateLimiter,
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'bookings';
    }

    public function register_routes(): void
    {
        $id = ['id' => ['type' => 'integer', 'required' => true, 'minimum' => 1]];

        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>\d+)/emails', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_emails'],
                'permission_callback' => fn (): bool|WP_Error => $this->require(self::READ_CAP),
                'args'                => $id,
            ],
        ]);
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>\d+)/resend-confirmation', [
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'resend'],
                'permission_callback' => fn (): bool|WP_Error => $this->require(self::MANAGE_CAP),
                'args'                => $id,
            ],
        ]);
    }

    public function get_emails(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $booking = $this->booking($request);

        return $booking instanceof WP_Error ? $booking : new WP_REST_Response($this->describe($booking), 200);
    }

    public function resend(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $booking = $this->booking($request);
        if ($booking instanceof WP_Error) {
            return $booking;
        }
        $definition = $this->report->confirmation($booking);
        if ($definition === null) {
            return ErrorFactory::custom(
                'minpin_nothing_to_confirm',
                __('This booking has no confirmation to send: it is closed, over, waits for a payment, or the customer has no email address.', 'minpin'),
                409,
            );
        }
        $limited = $this->limit('resend_booking', (int) $booking->getId(), self::PER_BOOKING_AN_HOUR)
            ?? $this->limit('resend_user', get_current_user_id(), self::PER_USER_AN_HOUR);
        if ($limited !== null) {
            return $limited;
        }
        if (apply_filters('minpin_prevent_emails', false) || ($this->send)(Email::again($definition, $booking)) !== true) {
            return ErrorFactory::custom(
                'minpin_email_not_sent',
                __('The email server didn’t accept the message. Check your site’s mail settings.', 'minpin'),
                502,
            );
        }

        return new WP_REST_Response($this->describe($booking), 200);
    }

    /** @return array<string, mixed> */
    private function describe(Booking $booking): array
    {
        $confirmation = $this->report->confirmation($booking);

        return [
            'sent'         => $this->report->sent((int) $booking->getId()),
            'planned'      => $this->report->planned($booking),
            'confirmation' => $confirmation === null ? null : ['email' => $confirmation->key, 'label' => $confirmation->label],
        ];
    }

    private function booking(WP_REST_Request $request): Booking|WP_Error
    {
        $booking = $this->bookings->findById((int) $request->get_param('id'));

        return $booking instanceof Booking
            ? $booking
            : ErrorFactory::custom('minpin_booking_not_found', __('Booking not found.', 'minpin'), 404);
    }

    private function require(string $cap): bool|WP_Error
    {
        return $this->capChecker->can($cap) ? true : ErrorFactory::insufficientCapability($cap);
    }

    /** RateLimitHeaderFilter adds the Retry-After header. */
    private function limit(string $bucket, int $id, int $limit): ?WP_Error
    {
        $decision = $this->rateLimiter->check($bucket . ':' . $id, $limit, HOUR_IN_SECONDS);

        return $decision->allowed ? null : ErrorFactory::rateLimited($bucket, $decision->retryAfter);
    }
}
