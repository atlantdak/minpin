<?php

declare(strict_types=1);

namespace MinPin\Core\Identity;

use Closure;

/**
 * Pure matching logic (no DB access). The two closures abstract the repository
 * lookups so tests can stub them and production wires to CustomerRepository.
 *
 * Contract: spec §3.3 "Matching policy" table.
 */
class CustomerMatchService
{
    /**
     * @param Closure(?string):?int $findByEmail    Receives normalized email, returns customer id or null.
     * @param Closure(?string):?int $findByPhoneE164 Receives normalized E.164 phone, returns customer id or null.
     */
    public function __construct(
        private readonly EmailNormalizer $emailNormalizer,
        private readonly PhoneNormalizer $phoneNormalizer,
        private readonly Closure $findByEmail,
        private readonly Closure $findByPhoneE164,
    ) {
    }

    /** The form of a number customers are matched by; null for one that is not a phone number. */
    public function normalizePhone(?string $phone): ?string
    {
        return $this->phoneNormalizer->normalize($phone);
    }

    /**
     * @param array{email?: ?string, phone?: ?string, phone_region?: string} $input
     */
    public function match(array $input): MatchResult
    {
        $email = $this->emailNormalizer->normalize($input['email'] ?? null);
        $phone = $this->phoneNormalizer->normalize(
            $input['phone'] ?? null,
            $input['phone_region'] ?? 'US'
        );

        if ($email === null && $phone === null) {
            return new MatchResult(MatchResult::CREATE_NEW, 'walk_in');
        }

        $emailMatched = $email !== null ? ($this->findByEmail)($email) : null;
        $phoneMatched = $phone !== null ? ($this->findByPhoneE164)($phone) : null;

        // Both identifiers hit the same row — canonical email-strict match.
        if ($emailMatched !== null && $phoneMatched !== null && $emailMatched === $phoneMatched) {
            return new MatchResult(
                MatchResult::REUSE,
                'email_strict',
                $email,
                $phone,
                customerId: $emailMatched
            );
        }

        // Email hits a customer — email wins (strong identifier).
        if ($emailMatched !== null && $phoneMatched === null) {
            return new MatchResult(
                MatchResult::REUSE,
                'email_strict',
                $email,
                $phone,
                customerId: $emailMatched
            );
        }

        // Conflict: email → A, phone → B (A ≠ B). Caller must create new with provenance.
        if ($emailMatched !== null && $phoneMatched !== null) {
            return new MatchResult(
                MatchResult::CREATE_CONFLICT,
                'conflict',
                $email,
                $phone,
                emailMatchedId: $emailMatched,
                phoneMatchedId: $phoneMatched
            );
        }

        // No email match, phone matches → reuse phone customer but record soft method.
        if ($email !== null && $emailMatched === null && $phoneMatched !== null) {
            return new MatchResult(
                MatchResult::REUSE,
                'phone_strict_email_unknown',
                $email,
                $phone,
                customerId: $phoneMatched
            );
        }

        // Phone-only present, matched.
        if ($email === null && $phoneMatched !== null) {
            return new MatchResult(
                MatchResult::REUSE,
                'phone_strict',
                null,
                $phone,
                customerId: $phoneMatched
            );
        }

        // Identifier(s) present, nothing matched.
        $method = $email !== null ? 'email_unknown' : 'phone_unknown';
        return new MatchResult(MatchResult::CREATE_NEW, $method, $email, $phone);
    }
}
