<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Reports;

/** Whole days of the site, both ends included, cut into hours, days, weeks, months, quarters or years. */
final class AnalyticsPeriod
{
    public const GROUPS = ['hour', 'day', 'week', 'month', 'quarter', 'year'];
    /** Ten years; also what keeps the day-by-day walk over schedules short. */
    public const MAX_DAYS    = 3660;
    public const MAX_BUCKETS = 400;

    /** @var list<\DateTimeImmutable>|null */
    private ?array $starts = null;

    /**
     * @param \DateTimeImmutable $from the first moment of the first day, in the site's zone
     * @param \DateTimeImmutable $to   the first moment of the last day, in the site's zone
     * @param int $weekStart 0 (Sunday) to 6, the site's "Week Starts On"
     */
    private function __construct(
        public readonly \DateTimeImmutable $from,
        public readonly \DateTimeImmutable $to,
        public readonly string $group,
        private readonly int $weekStart,
    ) {
    }

    /** Null for a day that does not exist, a period that ends before it starts, or one with too many parts. */
    public static function of(string $from, string $to, ?string $group, \DateTimeZone $zone, int $weekStart = 1): ?self
    {
        $first = self::day($from, $zone);
        $last  = self::day($to, $zone);
        if ($first === null || $last === null || $first > $last) {
            return null;
        }
        $days = (int) $first->diff($last)->days + 1;
        if ($days > self::MAX_DAYS) {
            return null;
        }
        $group ??= match (true) {
            $days === 1  => 'hour',
            $days <= 45  => 'day',
            $days <= 184 => 'week',
            $days <= 1100 => 'month',
            default      => 'year',
        };
        if (!in_array($group, self::GROUPS, true)) {
            return null;
        }
        $period = new self($first, $last, $group, (($weekStart % 7) + 7) % 7);

        return count($period->starts()) > self::MAX_BUCKETS ? null : $period;
    }

    private static function day(string $day, \DateTimeZone $zone): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, $zone);

        return $date !== false && $date->format('Y-m-d') === $day ? $date : null;
    }

    public function startGmt(): string
    {
        return self::gmt($this->from);
    }

    /** The first moment after the period. */
    public function endGmt(): string
    {
        return self::gmt($this->end());
    }

    private function end(): \DateTimeImmutable
    {
        return $this->to->modify('+1 day');
    }

    /**
     * When each part starts. The first and the last part may be shorter than a whole week or month.
     *
     * @return list<\DateTimeImmutable>
     */
    public function starts(): array
    {
        if ($this->starts === null) {
            $this->starts = [];
            for ($at = $this->from, $end = $this->end(); $at < $end && count($this->starts) <= self::MAX_BUCKETS; $at = $this->next($at)) {
                $this->starts[] = $at;
            }
        }

        return $this->starts;
    }

    private function next(\DateTimeImmutable $at): \DateTimeImmutable
    {
        return match ($this->group) {
            // By the clock of the world: the day the clocks change has 23 or 25 hours.
            'hour'    => $at->setTimestamp($at->getTimestamp() + 3600),
            'day'     => $at->modify('+1 day'),
            'week'    => $at->modify('+' . (7 - ((int) $at->format('w') - $this->weekStart + 7) % 7) . ' days'),
            'month'   => $at->modify('first day of next month'),
            'quarter' => $at->modify('first day of +' . (3 - ((int) $at->format('n') - 1) % 3) . ' months'),
            default   => $at->setDate((int) $at->format('Y') + 1, 1, 1),
        };
    }

    /** @return list<array{from: string, to: string}> site days; for hours `from` is a moment with its offset */
    public function parts(): array
    {
        $starts = $this->starts();
        $parts  = [];
        foreach ($starts as $i => $start) {
            $last    = isset($starts[$i + 1]) ? $starts[$i + 1]->modify('-1 second') : $this->to;
            $parts[] = [
                'from' => $start->format($this->group === 'hour' ? \DateTimeInterface::ATOM : 'Y-m-d'),
                'to'   => $last->format('Y-m-d'),
            ];
        }

        return $parts;
    }

    /** The number of the part a day belongs to. Days come in order: $after is the answer for an earlier one. */
    public function partOf(\DateTimeImmutable $day, int $after = 0): int
    {
        $starts = $this->starts();
        while (isset($starts[$after + 1]) && $starts[$after + 1] <= $day) {
            $after++;
        }

        return $after;
    }

    /**
     * SQL for the number of the part a UTC column falls into, from 0. Site days are not UTC days
     * and the offset changes twice a year, so the starts are counted here and not by the database,
     * which may have no time zone tables. Halving the list every time, a year of days takes nine
     * comparisons; functions of MySQL alone (INTERVAL, TO_SECONDS) do not work in WordPress Playground.
     */
    public function partSql(string $column): string
    {
        $starts = $this->starts();
        $find   = static function (int $first, int $last) use (&$find, $starts, $column): string {
            if ($first === $last) {
                return (string) $first;
            }
            $middle = intdiv($first + $last + 1, 2);

            return "CASE WHEN {$column} < '" . gmdate('Y-m-d H:i:s', $starts[$middle]->getTimestamp()) . "' THEN "
                . $find($first, $middle - 1) . ' ELSE ' . $find($middle, $last) . ' END';
        };

        return $find(0, count($starts) - 1);
    }

    /**
     * The period to compare with. Whole calendar months (a month, a quarter, a year) and months up
     * to today are compared with the same days of the months before; anything else with as many
     * days right before it.
     */
    public function previous(\DateTimeImmutable $today): self
    {
        $wholeMonths = $this->to->format('j') === $this->to->format('t');
        $toDate      = $this->to->format('Y-m-d') === $today->format('Y-m-d');
        if ($this->from->format('j') === '1' && ($wholeMonths || $toDate)) {
            $months = ((int) $this->to->format('Y') - (int) $this->from->format('Y')) * 12
                + (int) $this->to->format('n') - (int) $this->from->format('n') + 1;
            if ($toDate && $months > 1 && $this->from->format('n') === '1') {
                $months = (int) ceil($months / 12) * 12; // the year so far: against the year before
            }
            $from  = $this->from->modify("-{$months} months");
            $month = $this->to->modify('first day of this month')->modify("-{$months} months");
            $days  = (int) $month->format('t');
            $to    = $month->setDate((int) $month->format('Y'), (int) $month->format('n'), $wholeMonths ? $days : min($days, (int) $this->to->format('j')));

            return new self($from, $to, $this->group, $this->weekStart);
        }
        $days = (int) $this->from->diff($this->to)->days + 1;

        return new self($this->from->modify("-{$days} days"), $this->from->modify('-1 day'), $this->group, $this->weekStart);
    }

    private static function gmt(\DateTimeImmutable $at): string
    {
        return $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
