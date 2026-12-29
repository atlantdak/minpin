<?php

declare(strict_types=1);

namespace MinPin\Core\Customers;

use MinPin\Core\Entity\AbstractEntity;

class Customer extends AbstractEntity
{
    private ?int $wpUserId = null;
    private string $firstName = '';
    private string $lastName = '';
    private ?string $email = null;
    private ?string $phone = null;
    private ?string $phoneE164 = null;
    private ?string $identityHash = null;
    private ?int $createdFromBookingId = null;
    private ?array $matchProvenance = null;
    private ?int $potentialDuplicateOf = null;
    private bool $isErased = false;
    private ?string $notes = null;
    private ?string $createdAt = null;
    private ?string $updatedAt = null;

    public function __construct(?int $id = null)
    {
        parent::__construct($id);
    }

    public function getWpUserId(): ?int
    {
        return $this->wpUserId;
    }

    public function setWpUserId(?int $wpUserId): void
    {
        $old = $this->wpUserId;
        $this->trackChange('wp_user_id', $old, $wpUserId);
        $this->wpUserId = $wpUserId;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): void
    {
        $old = $this->firstName;
        $this->trackChange('first_name', $old, $firstName);
        $this->firstName = $firstName;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): void
    {
        $old = $this->lastName;
        $this->trackChange('last_name', $old, $lastName);
        $this->lastName = $lastName;
    }

    /**
     * Human-readable display name composed from first + last name.
     *
     * Returns '' when both are empty (callers decide on a "Guest" fallback).
     * Single source of truth for customer labels (used by EntityLabelResolver
     * and BookingCustomerEmbedProvider).
     */
    public function getDisplayName(): string
    {
        return trim($this->firstName . ' ' . $this->lastName);
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): void
    {
        $old = $this->email;
        $this->trackChange('email', $old, $email);
        $this->email = $email;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): void
    {
        $old = $this->phone;
        $this->trackChange('phone', $old, $phone);
        $this->phone = $phone;
    }

    public function getPhoneE164(): ?string
    {
        return $this->phoneE164;
    }

    public function setPhoneE164(?string $phoneE164): void
    {
        $old = $this->phoneE164;
        $this->trackChange('phone_e164', $old, $phoneE164);
        $this->phoneE164 = $phoneE164;
    }

    public function getIdentityHash(): ?string
    {
        return $this->identityHash;
    }

    public function setIdentityHash(?string $identityHash): void
    {
        $old = $this->identityHash;
        $this->trackChange('identity_hash', $old, $identityHash);
        $this->identityHash = $identityHash;
    }

    public function getCreatedFromBookingId(): ?int
    {
        return $this->createdFromBookingId;
    }

    public function setCreatedFromBookingId(?int $createdFromBookingId): void
    {
        $old = $this->createdFromBookingId;
        $this->trackChange('created_from_booking_id', $old, $createdFromBookingId);
        $this->createdFromBookingId = $createdFromBookingId;
    }

    public function getMatchProvenance(): ?array
    {
        return $this->matchProvenance;
    }

    public function setMatchProvenance(?array $matchProvenance): void
    {
        $old = $this->matchProvenance;
        $this->trackChange('match_provenance', json_encode($old), json_encode($matchProvenance));
        $this->matchProvenance = $matchProvenance;
    }

    public function getPotentialDuplicateOf(): ?int
    {
        return $this->potentialDuplicateOf;
    }

    public function setPotentialDuplicateOf(?int $potentialDuplicateOf): void
    {
        $old = $this->potentialDuplicateOf;
        $this->trackChange('potential_duplicate_of', $old, $potentialDuplicateOf);
        $this->potentialDuplicateOf = $potentialDuplicateOf;
    }

    public function isErased(): bool
    {
        return $this->isErased;
    }

    public function setIsErased(bool $isErased): void
    {
        $old = $this->isErased ? 1 : 0;
        $new = $isErased ? 1 : 0;
        $this->trackChange('is_erased', $old, $new);
        $this->isErased = $isErased;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): void
    {
        $old = $this->notes;
        $this->trackChange('notes', $old, $notes);
        $this->notes = $notes;
    }

    public function getCreatedAt(): ?string
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?string
    {
        return $this->updatedAt;
    }

    // --- GMT / Local timestamp helpers ---

    public function getDateCreatedGmt(): ?string
    {
        return $this->formatGmt($this->createdAt);
    }

    public function getDateModifiedGmt(): ?string
    {
        return $this->formatGmt($this->updatedAt);
    }

    public function getDateCreatedLocal(): ?string
    {
        return $this->formatLocal($this->createdAt);
    }

    private function formatGmt(?string $mysqlDatetime): ?string
    {
        if ($mysqlDatetime === null || $mysqlDatetime === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable($mysqlDatetime, new \DateTimeZone('UTC')))
                ->format(\DateTimeInterface::RFC3339);
        } catch (\Throwable) {
            return null;
        }
    }

    private function formatLocal(?string $mysqlDatetime): ?string
    {
        if ($mysqlDatetime === null || $mysqlDatetime === '') {
            return null;
        }
        $tzName = function_exists('wp_timezone_string') ? wp_timezone_string() : '+00:00';
        try {
            $tz = new \DateTimeZone($tzName);
            return (new \DateTimeImmutable($mysqlDatetime, $tz))->format(\DateTimeInterface::RFC3339);
        } catch (\Throwable) {
            return null;
        }
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'wp_user_id' => $this->wpUserId,
            'first_name' => $this->firstName,
            'last_name' => $this->lastName,
            'email' => $this->email,
            'phone' => $this->phone,
            'phone_e164' => $this->phoneE164,
            'identity_hash' => $this->identityHash,
            'created_from_booking_id' => $this->createdFromBookingId,
            'match_provenance' => $this->matchProvenance,
            'potential_duplicate_of' => $this->potentialDuplicateOf,
            'is_erased' => $this->isErased,
            'notes' => $this->notes,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }

    public static function fromRow(array $row): self
    {
        $customer = new self(isset($row['id']) ? (int) $row['id'] : null);
        $customer->wpUserId = isset($row['wp_user_id']) ? (int) $row['wp_user_id'] : null;
        $customer->firstName = (string) ($row['first_name'] ?? '');
        $customer->lastName = (string) ($row['last_name'] ?? '');
        $customer->email = ($row['email'] ?? null) ?: null;
        $phone = $row['phone'] ?? null;
        $customer->phone = ($phone === '' || $phone === null) ? null : (string) $phone;
        $customer->phoneE164 = ($row['phone_e164'] ?? null) ?: null;
        $customer->identityHash = ($row['identity_hash'] ?? null) ?: null;
        $customer->createdFromBookingId = isset($row['created_from_booking_id']) && $row['created_from_booking_id'] !== null
            ? (int) $row['created_from_booking_id']
            : null;
        $mp = $row['match_provenance'] ?? null;
        if (is_string($mp) && $mp !== '') {
            $decoded = json_decode($mp, true);
            $customer->matchProvenance = is_array($decoded) ? $decoded : null;
        } elseif (is_array($mp)) {
            $customer->matchProvenance = $mp;
        } else {
            $customer->matchProvenance = null;
        }
        $customer->potentialDuplicateOf = isset($row['potential_duplicate_of']) && $row['potential_duplicate_of'] !== null
            ? (int) $row['potential_duplicate_of']
            : null;
        $customer->isErased = !empty($row['is_erased']);
        $notes = $row['notes'] ?? null;
        $customer->notes = ($notes === '' || $notes === null) ? null : (string) $notes;
        $customer->createdAt = $row['created_at'] ?? null;
        $customer->updatedAt = $row['updated_at'] ?? null;
        $customer->markClean();

        return $customer;
    }
}
