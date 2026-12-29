<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

use MinPin\WordPress\Format\DateTimeFormatter;
use MinPin\WordPress\Format\PriceFormatter;

/** Dates, times and prices in emails: the formats of the site. */
final class EmailFormat
{
    /** @var \Closure(\DateTimeInterface): string */
    private readonly \Closure $date;

    /** @var \Closure(\DateTimeInterface): string */
    private readonly \Closure $time;

    /** @var \Closure(int): string */
    private readonly \Closure $duration;

    /** @var \Closure(float, ?string): string */
    private readonly \Closure $price;

    /** @var \Closure(int): string */
    private readonly \Closure $day;

    /**
     * @param (\Closure(\DateTimeInterface): string)|null $date     null → DateTimeFormatter::date()
     * @param (\Closure(\DateTimeInterface): string)|null $time     null → DateTimeFormatter::time()
     * @param (\Closure(int): string)|null                $duration minutes; null → DateTimeFormatter::duration()
     * @param (\Closure(float, ?string): string)|null     $price    amount, code of the currency; may return HTML; null → PriceFormatter::html()
     * @param (\Closure(int): string)|null                $day      timestamp → date in the time zone of the site; null → wp_date()
     */
    public function __construct(
        ?\Closure $date = null,
        ?\Closure $time = null,
        ?\Closure $duration = null,
        ?\Closure $price = null,
        ?\Closure $day = null,
    ) {
        $this->date     = $date ?? static fn (\DateTimeInterface $value): string => DateTimeFormatter::date($value);
        $this->time     = $time ?? static fn (\DateTimeInterface $value): string => DateTimeFormatter::time($value);
        $this->duration = $duration ?? static fn (int $minutes): string => DateTimeFormatter::duration($minutes);
        $this->price    = $price ?? static fn (float $value, ?string $currency): string => PriceFormatter::html($value, PriceFormatter::inCurrency($currency));
        $this->day      = $day ?? static fn (int $timestamp): string => (string) wp_date(DateTimeFormatter::dateFormat(), $timestamp);
    }

    public function date(\DateTimeInterface $date): string
    {
        return self::escaped(($this->date)($date));
    }

    public function time(\DateTimeInterface $time): string
    {
        return self::escaped(($this->time)($time));
    }

    public function dateTime(\DateTimeInterface $time): string
    {
        return $this->date($time) . ', ' . $this->time($time);
    }

    /** "10:00 – 11:00"; from midnight to midnight is the whole day. */
    public function period(\DateTimeInterface $start, \DateTimeInterface $end, string $glue = ' – '): string
    {
        return $start->format('H:i') === '00:00' && $end->format('H:i') === '00:00'
            ? esc_html(__('All day', 'minpin'))
            : $this->time($start) . $glue . $this->time($end);
    }

    public function durationBetween(\DateTimeInterface $start, \DateTimeInterface $end): string
    {
        return self::escaped(($this->duration)(intdiv(abs($end->getTimestamp() - $start->getTimestamp()), 60)));
    }

    /** @param string|null $currency of the booking, which may differ from the one the site has now; null → of the site */
    public function price(float $price, ?string $currency = null): string
    {
        return self::escaped(($this->price)($price, $currency));
    }

    /** The date of a moment stored in UTC; '' for no or a broken value. */
    public function utcDate(?string $utc): string
    {
        if ($utc === null || $utc === '') {
            return '';
        }
        try {
            $timestamp = (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->getTimestamp();
        } catch (\Exception) {
            return '';
        }

        return self::escaped(($this->day)($timestamp));
    }

    /** Formatters give text or HTML with entities (prices): both become escaped text. */
    private static function escaped(string $value): string
    {
        return esc_html(html_entity_decode(wp_strip_all_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
