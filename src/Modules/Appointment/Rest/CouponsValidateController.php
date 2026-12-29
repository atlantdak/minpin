<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Core\Coupons\CouponValidationResult;
use MinPin\Core\Coupons\CouponValidationService;
use MinPin\Core\DateTime\SiteClock;
use MinPin\Core\Security\ClientIpResolver;
use MinPin\Core\Security\IdempotencyClaim;
use MinPin\Core\Security\IdempotencyStore;
use MinPin\Core\Security\RateLimiter;
use MinPin\Core\Security\TrustedProxies;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Public POST /minpin/v1/coupons/validate
 *
 * Extends WP_REST_Controller so it can be registered via the factory.
 * Does NOT use AbstractWcStyleController — auth semantics are different:
 * public endpoint (no login required) with rate-limiting + idempotency.
 *
 * The client IP comes from ClientIpResolver with the TrustedProxies list.
 */
class CouponsValidateController extends WP_REST_Controller
{
    private const BUCKET_MINUTE = 'coupons_validate_1m';
    private const BUCKET_HOUR   = 'coupons_validate_1h';
    private const LIMIT_MINUTE  = 5;
    private const LIMIT_HOUR    = 50;
    private const WINDOW_MINUTE = 60;
    private const WINDOW_HOUR   = 3600;

    /** As many as one public booking may have. */
    private const MAX_VISITS = 10;

    public function __construct(
        private readonly CouponValidationService $validationService,
        private readonly RateLimiter $rateLimiter,
        private readonly IdempotencyStore $idempotencyStore,
        private readonly ClientIpResolver $ipResolver,
        ?TrustedProxies $trustedProxies = null,
    ) {
        $this->trustedProxies = $trustedProxies ?? new TrustedProxies();
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'coupons/validate';
    }

    /** The only source of trusted proxy CIDRs. */
    private readonly TrustedProxies $trustedProxies;

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'validate'],
            'permission_callback' => '__return_true',
            'args'                => [
                'code'           => ['type' => 'string', 'required' => true],
                'service_ids'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'default' => []],
                'date'           => ['type' => 'string', 'description' => 'Visit date at the site (Y-m-d). Omit while it is not chosen.'],
                'visits'         => [
                    'type'        => 'array',
                    'maxItems'    => self::MAX_VISITS,
                    'description' => 'Services of one booking with their dates; replaces service_ids and date. The answer gets `covers`, one boolean per visit.',
                    'items'       => [
                        'type'       => 'object',
                        'properties' => [
                            'service_id' => ['type' => 'integer', 'required' => true],
                            'date'       => ['type' => 'string'],
                        ],
                    ],
                ],
                'customer_email' => ['type' => 'string', 'format' => 'email'],
            ],
        ]);
    }

    public function validate($request): WP_REST_Response|WP_Error
    {
        // Resolve client IP with the trusted proxy list
        $ip = ClientIpResolver::network($this->ipResolver->resolve($_SERVER, $this->trustedProxies->cidrs()));

        $minuteBucket = self::BUCKET_MINUTE . ($ip !== '' ? ':' . $ip : '');
        $hourBucket   = self::BUCKET_HOUR   . ($ip !== '' ? ':' . $ip : '');

        $minute = $this->rateLimiter->check($minuteBucket, self::LIMIT_MINUTE, self::WINDOW_MINUTE);
        if (!$minute->allowed) {
            return $this->rateLimitError($minute->retryAfter);
        }
        $hour = $this->rateLimiter->check($hourBucket, self::LIMIT_HOUR, self::WINDOW_HOUR);
        if (!$hour->allowed) {
            return $this->rateLimitError($hour->retryAfter);
        }

        $date = $request->get_param('date');
        $date = is_string($date) && $date !== '' ? $date : null;
        if ($date !== null && !SiteClock::isDate($date)) {
            return ErrorFactory::custom('rest_invalid_param', 'date must be a calendar date in Y-m-d format.', 400);
        }

        $visits = $this->visits($request->get_param('visits'));
        if ($visits instanceof WP_Error) {
            return $visits;
        }

        $idempotencyKey = $request->get_header('Idempotency-Key');
        $requestHash    = null;
        $claim          = null;
        if (is_string($idempotencyKey) && $idempotencyKey !== '') {
            // Visitors choose their keys, so they never meet the keys of bookings and payments.
            $idempotencyKey = 'coupon:' . $idempotencyKey;
            $requestHash    = $this->requestHash($request);
            $claim       = $this->idempotencyStore->claim($idempotencyKey, $requestHash, IdempotencyStore::LEASE_SECONDS);
            if ($claim->kind === IdempotencyClaim::CONFLICT) {
                return ErrorFactory::custom(
                    'minpin_idempotency_conflict',
                    'Idempotency-Key reused with different request body.',
                    422,
                );
            }
            if ($claim->kind === IdempotencyClaim::IN_PROGRESS) {
                return ErrorFactory::idempotencyInProgress();
            }
            if ($claim->kind === IdempotencyClaim::HIT) {
                $decoded = json_decode((string) $claim->cachedBody, true) ?? [];
                return new WP_REST_Response($decoded, (int) $claim->cachedStatus);
            }
        }

        $code       = (string) ($request->get_param('code') ?? '');
        $serviceIds = is_array($request->get_param('service_ids'))
            ? array_map('intval', $request->get_param('service_ids'))
            : [];
        $email    = $request->get_param('customer_email');
        $emailStr = is_string($email) && $email !== '' ? $email : null;

        $result = $this->validationService->validate($code, $serviceIds, $emailStr, $date, $visits);

        if (!$result->isValid) {
            if ($claim !== null) {
                $this->idempotencyStore->release($idempotencyKey, $requestHash, $claim->lease);
            }
            return ErrorFactory::custom((string) $result->errorCode, (string) $result->errorMessage, 400);
        }

        $body = [
            'valid'         => true,
            'discount'      => $result->discount,
            'discount_type' => $result->discountType,
            'applies_to'    => $result->appliesTo,
        ];
        if ($visits !== []) {
            $body['covers'] = $result->covers;
        }
        $response = new WP_REST_Response($body, 200);

        if ($requestHash !== null && is_string($idempotencyKey)) {
            $this->idempotencyStore->finalize(
                $idempotencyKey,
                $requestHash,
                200,
                (string) json_encode($body),
                24 * 3600,
            );
        }

        return $response;
    }

    /** @return list<array{service_id: int, date: ?string}>|WP_Error */
    private function visits(mixed $raw): array|WP_Error
    {
        $visits = [];
        foreach (is_array($raw) ? $raw : [] as $visit) {
            $date = is_array($visit) ? ($visit['date'] ?? null) : null;
            if (count($visits) === self::MAX_VISITS || !is_array($visit) || !is_numeric($visit['service_id'] ?? null)
                || ($date !== null && (!is_string($date) || !SiteClock::isDate($date)))) {
                return ErrorFactory::custom(
                    'rest_invalid_param',
                    sprintf('visits must list at most %d services, each with service_id and a Y-m-d date if chosen.', self::MAX_VISITS),
                    400,
                    ['params' => ['visits']],
                );
            }
            $visits[] = ['service_id' => (int) $visit['service_id'], 'date' => $date];
        }

        return $visits;
    }

    private function requestHash(WP_REST_Request $request): string
    {
        $method = strtoupper($request->get_method() ?: 'POST');
        $path   = $request->get_route();
        $body   = $request->get_json_params() ?: $request->get_body_params() ?: [];
        ksort($body);
        return hash('sha256', $method . '|' . $path . '|' . json_encode($body));
    }

    private function rateLimitError(int $retryAfter): WP_Error
    {
        return ErrorFactory::custom(
            'minpin_rate_limited',
            __('Too many requests.', 'minpin'),
            429,
            ['retry_after' => $retryAfter],
        );
    }
}
