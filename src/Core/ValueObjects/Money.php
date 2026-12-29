<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Core\ValueObjects;

use MinPin\Core\Exceptions\CurrencyMismatchException;

final class Money
{
    private function __construct(
        private readonly string $amount,
        private readonly string $currency,
    ) {
    }

    public static function from(string $amount, string $currency): self
    {
        return new self(
            bcadd($amount, '0', 2),
            strtoupper($currency),
        );
    }

    public static function fromFloat(float $amount, string $currency): self
    {
        return self::from((string) $amount, $currency);
    }

    public static function zero(string $currency = 'USD'): self
    {
        return self::from('0', $currency);
    }

    public function getAmount(): string
    {
        return $this->amount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(
            bcadd($this->amount, $other->amount, 2),
            $this->currency,
        );
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(
            bcsub($this->amount, $other->amount, 2),
            $this->currency,
        );
    }

    public function multiply(string $factor): self
    {
        return new self(
            bcmul($this->amount, $factor, 2),
            $this->currency,
        );
    }

    public function isZero(): bool
    {
        return bccomp($this->amount, '0', 2) === 0;
    }

    public function isPositive(): bool
    {
        return bccomp($this->amount, '0', 2) > 0;
    }

    public function isNegative(): bool
    {
        return bccomp($this->amount, '0', 2) < 0;
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency
            && bccomp($this->amount, $other->amount, 2) === 0;
    }

    public function format(?string $locale = null): string
    {
        return $this->amount . ' ' . $this->currency;
    }

    public function toMinorUnits(): int
    {
        return (int) bcmul($this->amount, '100', 0);
    }

    /**
     * @return array{amount: string, currency: string}
     */
    public function toArray(): array
    {
        return [
            'amount' => $this->amount,
            'currency' => $this->currency,
        ];
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw CurrencyMismatchException::forCurrencies($this->currency, $other->currency);
        }
    }
}
