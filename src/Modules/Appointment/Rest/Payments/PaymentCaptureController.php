<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Payments;

use MinPin\Core\Contracts\CapturesOnServer;
use MinPin\Core\Payments\GatewayRegistry;
use MinPin\Core\Payments\Payment;
use MinPin\Core\Payments\PaymentRepository;
use MinPin\Core\Security\ClientIpResolver;
use MinPin\Core\Security\RateLimiter;
use MinPin\Core\Security\TrustedProxies;
use MinPin\Modules\Appointment\Payments\ApprovedPaymentCapture;
use MinPin\Modules\Appointment\Payments\CaptureOutcome;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * POST /minpin/v1/payments/capture {booking_uid, gateway_intent_id}
 *
 * The customer approved the payment in the gateway's window; the server takes the money. The
 * request proves nothing: both ids only name the payment, and what was approved is read at the
 * gateway. Repeating it is safe, so it needs no token and no idempotency key.
 */
class PaymentCaptureController extends WP_REST_Controller
{
    /** Per minute and client address. */
    private const IP_LIMIT = 20;

    public function __construct(
        private readonly BookingRepository $bookings,
        private readonly PaymentRepository $payments,
        private readonly GatewayRegistry $gateways,
        private readonly ApprovedPaymentCapture $capture,
        private readonly RateLimiter $rateLimiter,
        private readonly ClientIpResolver $ipResolver,
        private readonly TrustedProxies $trustedProxies,
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'payments';
    }

    public function register_routes(): void
    {
        $id = ['type' => 'string', 'required' => true, 'minLength' => 1, 'maxLength' => 64, 'pattern' => '^[A-Za-z0-9-]+$'];
        register_rest_route($this->namespace, '/' . $this->rest_base . '/capture', [
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'capture_payment'],
                'permission_callback' => '__return_true',
                'args'                => ['booking_uid' => $id, 'gateway_intent_id' => $id],
            ],
        ]);
    }

    public function capture_payment(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $ip       = ClientIpResolver::network($this->ipResolver->resolve($_SERVER, $this->trustedProxies->cidrs()));
        $decision = $this->rateLimiter->check('payment-capture:ip:' . hash('sha256', $ip), self::IP_LIMIT, 60);
        if (!$decision->allowed) {
            return ErrorFactory::rateLimited('payment-capture:ip', $decision->retryAfter);
        }

        $uid     = (string) $request->get_param('booking_uid');
        $payment = $this->find($uid, (string) $request->get_param('gateway_intent_id'));
        if ($payment === null) {
            return ErrorFactory::custom('minpin_payment_not_found', __('Payment not found.', 'minpin'), 404);
        }

        $outcome = $this->capture->run($payment, $uid);

        return match ($outcome) {
            CaptureOutcome::NotApproved => ErrorFactory::custom('minpin_payment_not_approved', __('The payment has not been approved yet.', 'minpin'), 409),
            CaptureOutcome::NotPayable  => ErrorFactory::custom('minpin_booking_not_payable', __('This booking cannot be paid.', 'minpin'), 409),
            CaptureOutcome::Busy        => ErrorFactory::custom('minpin_payment_in_progress', __('A payment for this booking is already in progress.', 'minpin'), 409),
            CaptureOutcome::Unavailable => ErrorFactory::custom('minpin_payment_unavailable', __('The payment service cannot be reached. No money was taken.', 'minpin'), 503),
            default => new WP_REST_Response([
                'status'         => $outcome->value,
                'booking_status' => $this->bookings->findByUid($uid)?->getStatus()->value,
            ], 200),
        };
    }

    private function find(string $uid, string $intentId): ?Payment
    {
        foreach ($uid !== '' ? $this->gateways->getAll() : [] as $id => $gateway) {
            $payment = $gateway instanceof CapturesOnServer ? $this->payments->findByGatewayPaymentId($id, $intentId) : null;
            if ($payment?->getModuleType() === 'appointment') {
                $booking = $this->bookings->findById($payment->getModuleBookingId());
                return $booking !== null && hash_equals($booking->getUid(), $uid) ? $payment : null;
            }
        }

        return null;
    }
}
