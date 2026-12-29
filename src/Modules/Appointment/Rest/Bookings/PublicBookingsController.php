<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Bookings;

use MinPin\Core\Identity\CallingCode;
use MinPin\Core\Identity\PhoneNormalizer;
use MinPin\Core\Security\ClientIpResolver;
use MinPin\Core\Security\RateLimiter;
use MinPin\Core\Security\TrustedProxies;
use MinPin\Modules\Appointment\BookingService\BookingWriteActor;
use MinPin\Modules\Appointment\BookingService\BookingWritePipelineInterface;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\FormFields\ContactFields;
use MinPin\Modules\Appointment\Repositories\EmployeeRepository;
use MinPin\Modules\Appointment\Repositories\LocationRepository;
use MinPin\Modules\Appointment\Repositories\ServiceEmployeeRepository;
use MinPin\Modules\Appointment\Repositories\ServiceRepository;
use MinPin\Modules\Appointment\SettingsAdapter;
use MinPin\WordPress\BotCheck\BotChecks;
use MinPin\WordPress\Emails\SingleAddress;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * POST /minpin/v1/bookings/public — anonymous booking creation.
 *
 * A thin, whitelist-first wrapper around BookingWritePipeline::createOrUpdate() with
 * BookingWriteActor::publicCustomer(): no business logic here that the
 * pipeline doesn't already own. This controller only owns what is specific to being
 * public: the strict field allowlist, the honeypot, the IP+email rate limits, and the
 * published-entity checks (an admin never needs those — they can only pick published
 * entities from the admin SPA's own dropdowns, which read the same repos).
 *
 * Admin POST /bookings is untouched — its own permission_callback still 403s
 * an anonymous caller.
 *
 * Gate order:
 *   1. IP rate limit           — before the body is looked at, so every attempt counts;
 *   2. strict key allowlist    — any key outside D2 is a contract violation;
 *   3. honeypot                — a filled `website` is a bot;
 *   4. Idempotency-Key         — required, 16..64 chars;
 *   5. body shape              — reservations / customer / notes per D2; whether the terms are accepted is asked by the pipeline;
 *   6. published-entity checks — service, employee, location, employee⇄service link;
 *   7. bot check               — Turnstile or another one, when it is set up;
 *   8. email rate limits       — attempts by email and address, and bookings made by email;
 *   9. the pipeline.
 *
 */
class PublicBookingsController extends WP_REST_Controller
{
    /** Spec D2: the complete public request contract. Anything else is a 400. */
    private const ALLOWED_KEYS = ['reservations', 'customer', 'notes', 'coupon_code', 'website', 'create_account', 'terms_accepted', 'form_fields', 'bot_token'];

    /**
     * Transport-level parameters WordPress itself puts into WP_REST_Request::get_params():
     * `rest_route` (every site without pretty permalinks), `_locale` (@wordpress/api-fetch),
     * `_method` / `_envelope` / `_jsonp` / `_embed` / `_fields` / `context` / `_wpnonce`.
     *
     * They are not part of the D2 body contract and the pipeline never reads them, so they
     * are excluded from the allowlist check instead of producing a spurious 400. Everything
     * else the caller can reach — JSON body, form body, query string — is checked, because
     * the pipeline reads the same merged view (WP_REST_Request::get_params()).
     */
    private const WP_RESERVED_PARAMS = [
        'rest_route', '_locale', '_method', '_envelope', '_jsonp', '_embed', '_fields',
        'context', '_wpnonce',
    ];

    /** Spec D8: 10 attempts per 10 minutes per client IP, counted before the body is parsed. */
    private const IP_LIMIT  = 10;
    private const IP_WINDOW = 600;

    /**
     * Spec D8: 5 per hour per normalized email. Attempts count together with the address they come
     * from, bookings that were made count whoever makes them: otherwise a few failed requests with
     * the email of somebody else would stop that customer from booking.
     */
    private const EMAIL_LIMIT  = 5;
    private const EMAIL_WINDOW = 3600;

    /** Spec D2: `Idempotency-Key: <16..64 символа>`. */
    private const IDEMPOTENCY_KEY_MIN = 16;
    private const IDEMPOTENCY_KEY_MAX = 64;

    /** Spec D2: one reservation, up to ten when multibooking is on — never more. */
    private const MAX_RESERVATIONS = 10;

    /** Spec D2: `notes` ≤ 2000 characters. */
    private const MAX_NOTES_LENGTH = 2000;

    private const MAX_NAME_LENGTH  = 100;
    private const MAX_PHONE_LENGTH = 50; // customer_phone of the booking

    /** The name goes into emails and SMS to the address typed next to it: no links, nothing that breaks a line. */
    private const NOT_A_NAME = '~[\p{Cc}\p{Zl}\p{Zp}]|://|\bwww\.|[\p{L}\p{N}-]\.\p{L}{2,}/'
        . '|[\p{L}\p{N}-]{2,}\.(?:com|net|org|info|biz|xyz|top|site|online|shop|club|link|click|live|app|io|ru|ua|cn|uk|eu'
        . '|me|pro|co|to|cc|tv|vip|win|bet|casino|store|dev|page|ly|gg|ws|su|icu|buzz|fun|space|website|tech|blog|life|world|today)\b~iu';

    /** Entity statuses an anonymous caller may book against. */
    private const PUBLISHED = 'published';

    /** @param (\Closure(int, bool): void)|null $onBooked id of a new booking, whether an account was asked for */
    public function __construct(
        private readonly BookingWritePipelineInterface $pipeline,
        private readonly ServiceRepository $serviceRepo,
        private readonly EmployeeRepository $employeeRepo,
        private readonly LocationRepository $locationRepo,
        private readonly ServiceEmployeeRepository $seRepo,
        private readonly RateLimiter $rateLimiter,
        private readonly ClientIpResolver $ipResolver,
        private readonly TrustedProxies $trustedProxies,
        private readonly string $currency,
        private readonly SettingsAdapter $settings = new SettingsAdapter(),
        private readonly ?\Closure $onBooked = null,
        private readonly BotChecks $botChecks = new BotChecks(),
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'bookings/public';
    }

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create_item'],
                'permission_callback' => '__return_true', // spec D1: access decided inside create_item
            ],
        ]);
    }

    /**
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function create_item($request)
    {
        // 1. IP rate limit — before the body is looked at, so every attempt counts.
        $address    = $this->ipResolver->resolve($_SERVER, $this->trustedProxies->cidrs());
        $ip         = ClientIpResolver::network($address);
        $ipDecision = $this->rateLimiter->check(
            'public-booking:ip:' . hash('sha256', $ip),
            self::IP_LIMIT,
            self::IP_WINDOW,
        );
        if (!$ipDecision->allowed) {
            // ErrorFactory::rateLimited carries retry_after; RateLimitHeaderFilter turns it
            // into a 429 with the Retry-After header for every API route.
            return ErrorFactory::rateLimited('public-booking:ip', $ipDecision->retryAfter);
        }

        $params = $request->get_params();

        // 2. Strict allowlist — stricter than BookingWriteActor's forbidden-keys
        // gate, which only blocks specific dangerous keys; this rejects ANY unknown key.
        $unknown = array_values(array_diff(
            array_keys($params),
            self::ALLOWED_KEYS,
            self::WP_RESERVED_PARAMS,
        ));
        if ($unknown !== []) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                sprintf('Unknown fields: %s.', implode(', ', $unknown)),
                400,
                ['params' => $unknown],
            );
        }

        // 3. Honeypot. Absent or an empty/whitespace string passes; anything else —
        // including '0', which !empty() would have let through — is a bot.
        $honeypot = $params['website'] ?? null;
        if ($honeypot !== null && (!is_string($honeypot) || trim($honeypot) !== '')) {
            return ErrorFactory::custom('minpin_invalid_request', 'Invalid request.', 400);
        }

        // 4. Idempotency-Key required, 16..64 characters.
        $idempotencyError = $this->validateIdempotencyKey($request);
        if ($idempotencyError !== null) {
            return $idempotencyError;
        }

        // 5. Body shape. Runs before the email limit so a request that never names
        // an email cannot slip past the email bucket by omitting it.
        $reservations = $params['reservations'] ?? null;
        if (!is_array($reservations) || $reservations === []) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                __('At least one reservation is required.', 'minpin'),
                400,
                ['params' => ['reservations']],
            );
        }
        if (count($reservations) > self::MAX_RESERVATIONS) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                /* translators: %d: number of visits */
                sprintf(__('At most %d reservations are allowed.', 'minpin'), self::MAX_RESERVATIONS),
                400,
                ['params' => ['reservations']],
            );
        }

        if (count($reservations) > 1 && !$this->settings->isMultibookingEnabled()) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                __('Only one service can be booked at a time.', 'minpin'),
                400,
                ['params' => ['reservations']],
            );
        }

        foreach ($reservations as $index => $reservation) {
            $people = is_array($reservation) ? ($reservation['capacity'] ?? 1) : 1;
            if (filter_var($people, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                return ErrorFactory::custom(
                    'rest_invalid_param',
                    __('The number of people must be a whole number, 1 or more.', 'minpin'),
                    400,
                    ['params' => ["reservations.{$index}.capacity"]],
                );
            }
        }

        $email = $this->validateCustomer($params['customer'] ?? null);
        if ($email instanceof WP_Error) {
            return $email;
        }

        // Notes belong to the booking, not to the customer profile. The widget
        // still nests them under `customer.notes` today; accept either source here so a
        // typed note is never silently lost, and carry it as the top-level `notes` the
        // pipeline writes to booking.customer_notes.
        $notes = $params['notes'] ?? (is_array($params['customer'] ?? null) ? ($params['customer']['notes'] ?? null) : null);
        $notesError = $this->validateNotes($notes);
        if ($notesError !== null) {
            return $notesError;
        }
        $notes = is_string($notes) ? $notes : null;

        $missing = ContactFields::missing($params['customer'], $notes);
        if ($missing !== []) {
            // The fields go along: a form from a page cache may have others.
            return ErrorFactory::custom(
                'minpin_contact_fields_invalid',
                __('Some of your details are missing. Please check them.', 'minpin'),
                400,
                ['params' => array_map(static fn (string $name): string => "customer.{$name}", $missing), 'fields' => ContactFields::toArray()],
            );
        }

        $couponCode = $params['coupon_code'] ?? null;
        if ($couponCode !== null && !is_string($couponCode)) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                'coupon_code must be a string.',
                400,
                ['params' => ['coupon_code']],
            );
        }
        // Spec D2: coupon_code is only accepted when coupons are enabled. Enforced here
        // (controller-level), not in BookingWritePipeline::resolveCoupon(), so the admin
        // write path — which is allowed to apply coupons regardless of this setting — is
        // untouched.
        if ($couponCode !== null && !$this->settings->isCouponsEnabled()) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                __('Coupons are not enabled.', 'minpin'),
                400,
                ['params' => ['coupon_code']],
            );
        }

        $wantsAccount = $params['create_account'] ?? false;
        if (!is_bool($wantsAccount)) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                'create_account must be true or false.',
                400,
                ['params' => ['create_account']],
            );
        }

        $termsAccepted = $params['terms_accepted'] ?? false;
        if (!is_bool($termsAccepted)) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                'terms_accepted must be true or false.',
                400,
                ['params' => ['terms_accepted']],
            );
        }

        // 6. Published-entity checks — service, employee, location, and the
        // employee-belongs-to-service link, for every reservation.
        foreach ($reservations as $index => $reservation) {
            $error = $this->validateReservationIsPublishable(
                is_array($reservation) ? $reservation : [],
                is_int($index) ? $index : (string) $index,
            );
            if ($error !== null) {
                return $error;
            }
        }

        // 7. Bot check, before anything is written or a limit of the email is used up.
        $botError = $this->botChecks->refusal($params['bot_token'] ?? null, $address, (string) $request->get_header('idempotency-key'));
        if ($botError !== null) {
            return $botError;
        }

        // 8. Email limits.
        $tries = $this->rateLimiter->check(
            'public-booking:email-ip:' . hash('sha256', $email . '|' . $ip),
            self::EMAIL_LIMIT,
            self::EMAIL_WINDOW,
        );
        if (!$tries->allowed) {
            return ErrorFactory::rateLimited('public-booking:email', $tries->retryAfter);
        }
        $madeBucket = 'public-booking:email:' . hash('sha256', $email);
        $made       = $this->rateLimiter->check($madeBucket, self::EMAIL_LIMIT, self::EMAIL_WINDOW);
        if (!$made->allowed) {
            $this->rateLimiter->giveBack($madeBucket);

            return ErrorFactory::rateLimited('public-booking:email', $made->retryAfter);
        }

        // 9. Rebuild the request from ONLY the validated D2 fields (spec D3: "Контроллер
        // собирает внутренний запрос только из разобранных полей D2. Клиентский JSON в
        // пайплайн не попадает."). Nothing the caller sent reaches the pipeline by accident:
        // any field the pipeline grows later stays unreachable from the public route until
        // it is added here deliberately.
        $payload = $this->buildInternalPayload($reservations, $params['customer'], $notes, $couponCode, $termsAccepted);
        // Passed on as it came. The pipeline checks the answers and the consent after the
        // Idempotency-Key: a repeated request gets its booking even if the questions or the terms
        // page have changed since.
        if (($params['form_fields'] ?? null) !== null) {
            $payload['form_fields'] = $params['form_fields'];
        }

        $response = $this->pipeline->createOrUpdate(
            $this->buildInternalRequest($request, $payload),
            BookingWriteActor::publicCustomer(),
        );
        if ($response instanceof WP_Error || $this->isIdempotentReplay($response)) {
            $this->rateLimiter->giveBack($madeBucket); // no new booking
        }
        if ($response instanceof WP_Error) {
            return $response;
        }

        // Once per booking: a replay has no entity. Nothing about accounts gets into the
        // answer, or it would tell whose email is registered here.
        $data    = $response->get_data();
        $booking = is_array($data) ? ($data[BookingWritePipelineInterface::PUBLIC_BOOKING_ENTITY_KEY] ?? null) : null;
        if ($this->onBooked !== null && $booking instanceof Booking && $booking->getId() !== null) {
            ($this->onBooked)($booking->getId(), $wantsAccount);
        }

        return $this->toPublicResponse($response);
    }

    // -----------------------------------------------------------------------
    // Internal request construction
    // -----------------------------------------------------------------------

    /**
     * The exact payload the pipeline may see: the D2 fields, nothing else.
     *
     * Reservation items keep only service_id / employee_id / location_id / start_gmt /
     * capacity; the customer keeps only name / email / phone, and last_name if the form asks it
     * (phone_region is the chosen country or the site's own). `end_gmt` is deliberately not
     * copied — the server computes it from the service's effective duration.
     *
     * @param array<int|string, mixed> $reservations validated by validateReservationIsPublishable()
     * @param array<string, mixed>     $customer     validated by validateCustomer()
     * @return array<string, mixed>
     */
    private function buildInternalPayload(
        array $reservations,
        array $customer,
        ?string $notes,
        ?string $couponCode,
        bool $termsAccepted,
    ): array {
        $items = [];
        foreach ($reservations as $reservation) {
            /** @var array<string, mixed> $reservation — step 7 rejected any non-array item */
            $item = [
                'service_id'  => (int) $reservation['service_id'],
                'employee_id' => (int) $reservation['employee_id'],
                'capacity'    => (int) ($reservation['capacity'] ?? 1),
            ];
            if (isset($reservation['location_id']) && (int) $reservation['location_id'] > 0) {
                $item['location_id'] = (int) $reservation['location_id'];
            }
            if (isset($reservation['start_gmt']) && is_scalar($reservation['start_gmt'])) {
                $item['start_gmt'] = (string) $reservation['start_gmt'];
            }
            $items[] = $item;
        }

        $payload = [
            'reservations' => $items,
            'customer'     => [
                'name'  => trim((string) $customer['name']),
                'email' => trim((string) $customer['email']),
            ],
            // The pipeline's validatePayload() requires a top-level service_id on a create;
            // it reads it for that check only — reservations still come from `reservations`,
            // so this never conjures an extra one.
            'service_id'   => $items[0]['service_id'],
        ];

        $lastName = ContactFields::isAsked('last_name') && is_string($customer['last_name'] ?? null) ? trim($customer['last_name']) : '';
        if ($lastName !== '') {
            $payload['customer'] += ['first_name' => $payload['customer']['name'], 'last_name' => $lastName];
        }

        $phone = self::phoneOf($customer);
        if ($phone !== '') {
            $payload['customer']['phone'] = $phone;
            // A number typed without its country code is read as one of the site's country.
            $country = (string) ($customer['phone_country'] ?? '') ?: $this->settings->getCountry();
            if (CallingCode::of($country) !== '') {
                $payload['customer']['phone_region'] = $country;
            }
        }

        if ($notes !== null && $notes !== '') {
            $payload['notes'] = $notes;
        }

        if ($couponCode !== null && trim($couponCode) !== '') {
            $payload['coupon_code'] = trim($couponCode);
        }

        if ($termsAccepted) {
            $payload['terms_accepted'] = true;
        }

        return $payload;
    }

    /**
     * A fresh WP_REST_Request carrying only $payload, plus the method, route and
     * Idempotency-Key the pipeline needs for its rate-limit bucket and idempotency
     * fingerprint. The body is the canonical encoding of $payload, so two retries that
     * differ only in key order or whitespace still fingerprint identically.
     *
     * @param array<string, mixed> $payload
     */
    private function buildInternalRequest(WP_REST_Request $request, array $payload): WP_REST_Request
    {
        $internal = new WP_REST_Request(
            $request->get_method() ?: 'POST',
            $request->get_route() ?: '/' . $this->namespace . '/' . $this->rest_base,
        );

        $idempotencyKey = (string) $request->get_header('idempotency-key');
        $internal->set_header('Idempotency-Key', $idempotencyKey);
        $internal->set_body((string) json_encode($payload));

        foreach ($payload as $key => $value) {
            $internal->set_param($key, $value);
        }

        return $internal;
    }

    // -----------------------------------------------------------------------
    // Response
    // -----------------------------------------------------------------------

    /**
     * Turn the pipeline's (admin-shaped) response into the one public booking shape.
     *
     * Two cases:
     *  - a fresh write: the pipeline attached the created Booking under
     *    BookingWritePipelineInterface::PUBLIC_BOOKING_ENTITY_KEY (public actor only), and
     *    this method serializes it with PublicBookingShape. The pipeline's own response
     *    object is consumed and discarded — it never reaches an HTTP client, so the
     *    attached entity cannot leak;
     *  - an idempotent replay: no entity exists to attach, but the pipeline finalized the
     *    key with the public shape, so the cached body is returned as-is. It is
     *    re-checked for admin-only keys first: a body carrying `id` / `customer_id` /
     *    `coupon_id` is a stale (pre-D3) cache entry and is refused rather than leaked.
     *
     * @return WP_REST_Response|WP_Error
     */
    private function toPublicResponse(WP_REST_Response $response)
    {
        $data    = $response->get_data();
        $data    = is_array($data) ? $data : [];
        $booking = $data[BookingWritePipelineInterface::PUBLIC_BOOKING_ENTITY_KEY] ?? null;

        if ($booking instanceof Booking) {
            return new WP_REST_Response(PublicBookingShape::toArray($booking, $this->currency), 201);
        }

        if ($this->isIdempotentReplay($response) && isset($data['uid'])) {
            unset($data[BookingWritePipelineInterface::PUBLIC_BOOKING_ENTITY_KEY]);

            $adminOnly = array_intersect(array_keys($data), ['id', 'customer_id', 'coupon_id']);
            if ($adminOnly !== []) {
                return ErrorFactory::custom(
                    'minpin_internal_error',
                    'Booking exists but its cached response cannot be shown publicly.',
                    500,
                );
            }

            $replay = new WP_REST_Response($data, $response->get_status());
            $replay->header('Idempotency-Replayed', 'true');

            return $replay;
        }

        return ErrorFactory::custom(
            'minpin_internal_error',
            'Booking was created but could not be serialized.',
            500,
        );
    }

    private function isIdempotentReplay(WP_REST_Response $response): bool
    {
        $headers = $response->get_headers();

        return ($headers['Idempotency-Replayed'] ?? '') === 'true';
    }

    // -----------------------------------------------------------------------
    // Request validation
    // -----------------------------------------------------------------------

    private function validateIdempotencyKey(WP_REST_Request $request): ?WP_Error
    {
        $key = $request->get_header('idempotency-key');
        if (!is_string($key) || trim($key) === '') {
            return ErrorFactory::custom(
                'rest_missing_param',
                'Idempotency-Key header is required.',
                400,
                ['params' => ['Idempotency-Key']],
            );
        }

        $length = strlen(trim($key));
        if ($length < self::IDEMPOTENCY_KEY_MIN || $length > self::IDEMPOTENCY_KEY_MAX) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                sprintf(
                    'Idempotency-Key must be between %d and %d characters.',
                    self::IDEMPOTENCY_KEY_MIN,
                    self::IDEMPOTENCY_KEY_MAX,
                ),
                400,
                ['params' => ['Idempotency-Key']],
            );
        }

        return null;
    }

    /**
     * Spec D2: `customer.name` and `customer.email` are required. Returns the normalized
     * email (lowercased, trimmed) used for the email rate-limit bucket, or a WP_Error.
     *
     * @return string|WP_Error
     */
    private function validateCustomer(mixed $customer)
    {
        if (!is_array($customer)) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                'customer is required.',
                400,
                ['params' => ['customer']],
            );
        }

        $name = $customer['name'] ?? null;
        if (!is_string($name) || trim($name) === '') {
            return ErrorFactory::custom(
                'rest_invalid_param',
                'customer.name is required.',
                400,
                ['params' => ['customer.name']],
            );
        }

        if (mb_strlen(trim($name)) > self::MAX_NAME_LENGTH || preg_match(self::NOT_A_NAME, trim($name)) !== 0) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                sprintf(
                    /* translators: %d: number of characters. */
                    __('Please enter a name without links, at most %d characters long.', 'minpin'),
                    self::MAX_NAME_LENGTH,
                ),
                400,
                ['params' => ['customer.name']],
            );
        }

        $lastName = ContactFields::isAsked('last_name') ? $customer['last_name'] ?? '' : '';
        if (is_string($lastName) && (mb_strlen(trim($lastName)) > self::MAX_NAME_LENGTH || preg_match(self::NOT_A_NAME, trim($lastName)) !== 0)) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                sprintf(
                    /* translators: %d: number of characters. */
                    __('Please enter a name without links, at most %d characters long.', 'minpin'),
                    self::MAX_NAME_LENGTH,
                ),
                400,
                ['params' => ['customer.last_name']],
            );
        }

        $phone = $customer['phone'] ?? null;
        if (is_scalar($phone) && mb_strlen(trim((string) $phone)) > self::MAX_PHONE_LENGTH) {
            return ErrorFactory::custom('rest_invalid_param', __('Invalid phone number', 'minpin'), 400, ['params' => ['customer.phone']]);
        }

        $email = $customer['email'] ?? null;
        if (!is_string($email) || !SingleAddress::isValid(trim($email))) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                'customer.email is required and must be a valid email address.',
                400,
                ['params' => ['customer.email']],
            );
        }

        $country = $customer['phone_country'] ?? '';
        if (!is_string($country) || ($country !== '' && CallingCode::of($country) === '')) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                'customer.phone_country must be a country code.',
                400,
                ['params' => ['customer.phone_country']],
            );
        }

        // The same pattern as core/validators.js of the form.
        if ($this->settings->isPhoneRequired() && preg_match('/^[+\d(][\d\s\-().]{6,}$/D', self::phoneOf($customer)) !== 1) {
            return ErrorFactory::custom(
                'minpin_phone_required',
                __('Please enter your phone number.', 'minpin'),
                400,
                ['params' => ['customer.phone']],
            );
        }

        return strtolower(trim($email));
    }

    /**
     * What the customer typed, with the code of the country chosen next to it.
     *
     * @param array<string, mixed> $customer
     */
    private static function phoneOf(array $customer): string
    {
        $phone   = $customer['phone'] ?? null;
        $phone   = is_scalar($phone) ? trim((string) $phone) : '';
        $country = (string) ($customer['phone_country'] ?? '');

        return $phone !== '' && $country !== '' ? (new PhoneNormalizer())->international($phone, strtoupper($country)) : $phone;
    }

    private function validateNotes(mixed $notes): ?WP_Error
    {
        if ($notes === null) {
            return null;
        }

        if (!is_string($notes) || strlen($notes) > self::MAX_NOTES_LENGTH) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                sprintf('notes must be a string of at most %d characters.', self::MAX_NOTES_LENGTH),
                400,
                ['params' => ['notes']],
            );
        }

        return null;
    }

    /**
     * Spec D2: an anonymous caller may only book a published service, with a published
     * employee that actually offers it, at a published location. Without this an anonymous
     * request can book a draft or trashed entity that the form never offered.
     *
     * @param array<string, mixed> $reservation
     */
    private function validateReservationIsPublishable(array $reservation, int|string $index): ?WP_Error
    {
        $serviceId = (int) ($reservation['service_id'] ?? 0);
        $service   = $serviceId > 0 ? $this->serviceRepo->findById($serviceId) : null;
        if (!$service instanceof \MinPin\Modules\Appointment\Entities\Service
            || $service->getStatus() !== self::PUBLISHED
        ) {
            return ErrorFactory::custom('minpin_service_not_found', __('Service not found.', 'minpin'), 404);
        }

        $employeeId = (int) ($reservation['employee_id'] ?? 0);
        if ($employeeId <= 0) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                'employee_id is required.',
                400,
                ['params' => ["reservations.{$index}.employee_id"]],
            );
        }

        $employee = $this->employeeRepo->findById($employeeId);
        if (!$employee instanceof \MinPin\Modules\Appointment\Entities\Employee
            || $employee->getStatus() !== self::PUBLISHED
        ) {
            return ErrorFactory::custom('minpin_employee_not_found', __('Employee not found.', 'minpin'), 404);
        }

        if (!in_array($employeeId, $this->seRepo->findEmployeeIdsForService($serviceId), true)) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                __('This employee does not offer the selected service.', 'minpin'),
                400,
                ['params' => ["reservations.{$index}.employee_id"]],
            );
        }

        $locationId = isset($reservation['location_id']) ? (int) $reservation['location_id'] : 0;
        if ($locationId > 0) {
            $location = $this->locationRepo->findById($locationId);
            if (!$location instanceof \MinPin\Modules\Appointment\Entities\Location
                || $location->getStatus() !== self::PUBLISHED
            ) {
                return ErrorFactory::custom('minpin_location_not_found', __('Location not found.', 'minpin'), 404);
            }
        }

        return null;
    }
}
