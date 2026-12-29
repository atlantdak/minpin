<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerPages;

/** "Add to calendar" of one visit: links to online calendars and an .ics file for the others. */
final class CalendarLinks
{
    private readonly bool $isAllDay;
    private readonly string $start;
    private readonly string $end;

    /**
     * @param \DateTimeImmutable $start in the timezone of the site: midnight to midnight there is an all-day visit
     */
    public function __construct(
        private readonly string $id,
        \DateTimeImmutable $start,
        \DateTimeImmutable $end,
        private readonly string $title,
        private readonly string $description,
        private readonly string $location,
    ) {
        $this->isAllDay = $end > $start && $start->format('H:i') === '00:00' && $end->format('H:i') === '00:00';
        $this->start    = $this->time($start);
        $this->end      = $this->time($end);
    }

    public function google(): string
    {
        return 'https://calendar.google.com/calendar/render?' . http_build_query([
            'action'   => 'TEMPLATE',
            'text'     => $this->title,
            'dates'    => $this->start . '/' . $this->end,
            'details'  => $this->description,
            'location' => $this->location,
        ]);
    }

    public function yahoo(): string
    {
        return 'https://calendar.yahoo.com/?' . http_build_query([
            'v'     => '60',
            'title' => $this->title,
            'st'    => $this->start,
            ...($this->isAllDay ? ['dur' => 'allday'] : ['et' => $this->end]),
            'desc'   => $this->description,
            'in_loc' => $this->location,
        ]);
    }

    public function file(string $host, \DateTimeImmutable $now): string
    {
        $type  = $this->isAllDay ? ';VALUE=DATE' : '';
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//MinPin//Appointment//EN',
            'BEGIN:VEVENT',
            'DTSTAMP:' . self::utc($now),
            "UID:reservation-{$this->id}@{$host}",
            "DTSTART{$type}:{$this->start}",
            "DTEND{$type}:{$this->end}",
            'SUMMARY:' . self::escape($this->title),
            'DESCRIPTION:' . self::escape($this->description),
            'LOCATION:' . self::escape($this->location),
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
    }

    private function time(\DateTimeImmutable $time): string
    {
        return $this->isAllDay ? $time->format('Ymd') : self::utc($time);
    }

    private static function utc(\DateTimeImmutable $time): string
    {
        return $time->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
    }

    /** RFC 5545, 3.3.11: text values. */
    private static function escape(string $text): string
    {
        return (string) preg_replace(['/([\\\\;,])/', '/\R/u'], ['\\\\$1', '\\n'], $text);
    }

    /** RFC 5545, 3.1: a line is at most 75 bytes, the rest continues after a space. Characters stay whole. */
    private static function fold(string $line): string
    {
        $folded = '';
        $bytes  = 0;
        foreach (preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
            if ($bytes + strlen($char) > 75) {
                $folded .= "\r\n ";
                $bytes   = 1;
            }
            $folded .= $char;
            $bytes  += strlen($char);
        }

        return $folded;
    }
}
