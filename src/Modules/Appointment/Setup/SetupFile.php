<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Setup;

use MinPin\Modules\Appointment\Rest\Shared\FieldRules;
use MinPin\WordPress\Reference\Currencies;

/**
 * A setup file, version 1: read, checked and cleaned. The format is in setup.schema.json.
 *
 * The file is written by an AI or by hand, so nothing in it is trusted: unknown fields, HTML, too much of
 * anything and references to nowhere are errors. Every error names its place, so it can go back to the AI as it is.
 */
final class SetupFile
{
    public const VERSION   = 1;
    public const MAX_BYTES = 200000;
    public const LIMITS    = ['locations' => 20, 'categories' => 50, 'employees' => 100, 'services' => 200];

    private const NAME_MAX   = 200;
    private const DAY        = 1440;
    private const MAX_ERRORS = 50;
    private const DAYS       = ['sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6];

    /** @var list<string> */
    private array $errors = [];
    /** Where the check is now, like "Service 3 (Beard trim)". */
    private string $place = '';

    public ?string $currency = null;
    /** @var list<array{name: string, address: string, city: string, phone: string}> */
    public array $locations = [];
    /** @var list<string> */
    public array $categories = [];
    /** @var list<array{name: string, email: string, location: string, hours: list<array{days: list<int>, start: int, end: int, breaks: list<array{int, int}>}>}> minutes of the day */
    public array $employees = [];
    /** @var list<array{name: string, category: string, description: string, duration: int, price: string, deposit: array{type: string, amount: string}|null, capacity: int, before: int, after: int, employees: list<string>}> */
    public array $services = [];
    /** @var array{look?: string, color?: string} */
    public array $form = [];

    private function __construct()
    {
    }

    /** @param mixed $given the text of the file, or what was already read from it */
    public static function read(mixed $given): self
    {
        $file = new self();
        $data = is_string($given) ? $file->decode($given) : $given;
        if ($file->errors !== []) {
            return $file;
        }
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            $file->fail(__('The file must hold one JSON object in curly brackets.', 'minpin'));

            return $file;
        }
        if (strlen((string) wp_json_encode($data)) > self::MAX_BYTES) {
            $file->failSize();

            return $file;
        }
        $file->check($data);

        return $file;
    }

    /** @return list<string> */
    public function errors(): array
    {
        $extra = count($this->errors) - self::MAX_ERRORS;
        if ($extra <= 0) {
            return $this->errors;
        }

        return [
            ...array_slice($this->errors, 0, self::MAX_ERRORS),
            /* translators: %d: number of mistakes that are not listed. */
            sprintf(_n('And %d more mistake.', 'And %d more mistakes.', $extra, 'minpin'), $extra),
        ];
    }

    /** Names are compared without regard to case. */
    public static function key(string $name): string
    {
        return mb_strtolower($name);
    }

    /** A mistake in a reference, found only when the records of the site are known. */
    public function failAt(string $kind, int $index, string $message): void
    {
        $this->place = $this->placeOf($kind, $index, $this->{$kind}[$index]['name'] ?? '');
        $this->fail($message);
    }

    /** Answers of an AI often have ``` or a sentence around the JSON. */
    private function decode(string $text): mixed
    {
        if (strlen($text) > self::MAX_BYTES) {
            $this->failSize();

            return null;
        }
        $start = strpos($text, '{');
        $end   = strrpos($text, '}');
        if ($start === false || $end === false || $end < $start) {
            $this->fail(__('There is no JSON here. Copy the whole answer of the AI, from the first { to the last }.', 'minpin'));

            return null;
        }
        $data = json_decode(substr($text, $start, $end - $start + 1), true, 16);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->fail(__('This is not valid JSON, maybe a part is missing. Ask the AI to send the whole file again.', 'minpin'));
        }

        return $data;
    }

    /** @param array<mixed> $data */
    private function check(array $data): void
    {
        $version = FieldRules::whole($data['minpin_setup'] ?? null);
        if ($version !== self::VERSION) {
            /* translators: %1$s: name of a field, %2$d: its value. */
            $this->fail(sprintf(__('“%1$s” must be %2$d: it says which version of the format this is.', 'minpin'), 'minpin_setup', self::VERSION));
        }
        $this->onlyKnown($data, ['minpin_setup', 'currency', 'locations', 'categories', 'employees', 'services', 'form']);

        if (isset($data['currency'])) {
            $code = is_string($data['currency']) ? strtoupper(trim($data['currency'])) : '';
            if (isset(Currencies::shared()->symbols()[$code])) {
                $this->currency = $code;
            } else {
                /* translators: %s: name of a field. */
                $this->fail(sprintf(__('“%s” must be a currency code of three letters, like EUR.', 'minpin'), 'currency'));
            }
        }
        foreach ($this->records($data, 'locations') as $i => $row) {
            $this->locations[] = $this->location($i, $row);
        }
        foreach ($this->rows($data, 'categories', self::LIMITS['categories']) as $i => $name) {
            $this->place        = $this->placeOf('categories', $i, '');
            $this->categories[] = $this->text(['name' => $name], 'name', self::NAME_MAX, true);
        }
        foreach ($this->records($data, 'employees') as $i => $row) {
            $this->employees[] = $this->employee($i, $row);
        }
        foreach ($this->records($data, 'services') as $i => $row) {
            $this->services[] = $this->service($i, $row);
        }
        $this->place = '';
        $this->form($data['form'] ?? []);
        $this->noTwins();

        if ($this->errors === [] && $this->locations === [] && $this->categories === [] && $this->employees === [] && $this->services === [] && $this->form === [] && $this->currency === null) {
            $this->fail(__('The file is empty: it has no services, employees or anything else to create.', 'minpin'));
        }
    }

    /**
     * @param array<mixed> $row
     * @return array{name: string, address: string, city: string, phone: string}
     */
    private function location(int $i, array $row): array
    {
        $this->at('locations', $i, $row, ['name', 'address', 'city', 'phone']);

        return [
            'name'    => $this->text($row, 'name', self::NAME_MAX, true),
            'address' => $this->text($row, 'address', 500),
            'city'    => $this->text($row, 'city', 100),
            'phone'   => $this->text($row, 'phone', 50),
        ];
    }

    /**
     * @param array<mixed> $row
     * @return array{name: string, email: string, location: string, hours: list<array{days: list<int>, start: int, end: int, breaks: list<array{int, int}>}>}
     */
    private function employee(int $i, array $row): array
    {
        $this->at('employees', $i, $row, ['name', 'email', 'location', 'hours']);
        $email = $this->text($row, 'email', 255);
        if ($email !== '' && !is_email($email)) {
            /* translators: %s: name of a field. */
            $this->fail(sprintf(__('“%s” is not a correct email address. Leave it out if you do not know it.', 'minpin'), 'email'));
        }

        return [
            'name'     => $this->text($row, 'name', self::NAME_MAX, true),
            'email'    => $email,
            'location' => $this->text($row, 'location', self::NAME_MAX),
            'hours'    => $this->hours($row),
        ];
    }

    /**
     * @param array<mixed> $row
     * @return list<array{days: list<int>, start: int, end: int, breaks: list<array{int, int}>}>
     */
    private function hours(array $row): array
    {
        $place = $this->place;
        $hours = [];
        $week  = [];
        foreach ($this->rows($row, 'hours', 28, true) as $n => $shift) {
            /* translators: %1$s: place in the file, like "Employee 2 (Ben)", %2$d: number of the row of hours. */
            $this->place = sprintf(__('%1$s, hours %2$d', 'minpin'), $place, $n + 1);
            if (!$this->isRecord($shift)) {
                continue;
            }
            $this->onlyKnown($shift, ['days', 'from', 'to', 'breaks']);
            $days = [];
            foreach ($this->rows($shift, 'days', 7, true) as $day) {
                $number = is_string($day) ? self::DAYS[strtolower(trim($day))] ?? null : null;
                if ($number === null) {
                    /* translators: %1$s: name of a field, %2$s: list of allowed values. */
                    $this->fail(sprintf(__('“%1$s” can only have %2$s.', 'minpin'), 'days', 'mon, tue, wed, thu, fri, sat, sun'));
                    break;
                }
                $days[$number] = $number;
            }
            $span = $this->span($shift);
            if ($span === null) {
                continue;
            }
            $breaks = [];
            foreach ($this->rows($shift, 'breaks', 10) as $break) {
                if (!$this->isRecord($break)) {
                    continue;
                }
                $this->onlyKnown($break, ['from', 'to']);
                $pause = $this->span($break);
                if ($pause === null) {
                    continue;
                }
                if ($pause[0] < $span[0] || $pause[1] > $span[1]) {
                    $this->fail(__('a break must be inside the working hours.', 'minpin'));
                } elseif (self::overlaps($pause, $breaks)) {
                    $this->fail(__('two breaks are at the same time.', 'minpin'));
                }
                $breaks[] = $pause;
            }
            foreach ($days as $day) {
                if (self::overlaps($span, $week[$day] ?? [])) {
                    /* translators: %s: day of the week, like "mon". */
                    $this->fail(sprintf(__('the hours on “%s” overlap with other hours of the same person.', 'minpin'), (string) array_search($day, self::DAYS, true)));
                }
                $week[$day][] = $span;
            }
            $hours[] = ['days' => array_values($days), 'start' => $span[0], 'end' => $span[1], 'breaks' => $breaks];
        }
        $this->place = $place;

        return $hours;
    }

    /**
     * @param array<mixed> $row
     * @return array{name: string, category: string, description: string, duration: int, price: string, deposit: array{type: string, amount: string}|null, capacity: int, before: int, after: int, employees: list<string>}
     */
    private function service(int $i, array $row): array
    {
        $this->at('services', $i, $row, ['name', 'category', 'description', 'duration', 'price', 'deposit', 'capacity', 'buffer_before', 'buffer_after', 'employees']);
        /* translators: %s: name of a field. */
        $price     = $this->money($row, 'price', __('“%s” must be a number like 25 or 25.50, and 0 for a free service.', 'minpin'));
        $employees = [];
        foreach ($this->rows($row, 'employees', self::LIMITS['employees'], true) as $name) {
            $name = $this->text(['employees' => $name], 'employees', self::NAME_MAX, true);
            $employees[self::key($name)] = $name;
        }

        return [
            'name'        => $this->text($row, 'name', self::NAME_MAX, true),
            'category'    => $this->text($row, 'category', self::NAME_MAX),
            'description' => $this->text($row, 'description', 2000, lines: true),
            'duration'    => $this->whole($row, 'duration', 1, self::DAY),
            'price'       => $price,
            'deposit'     => $this->deposit($row['deposit'] ?? null, $price),
            'capacity'    => $this->whole($row, 'capacity', 1, 1000, 1),
            'before'      => $this->whole($row, 'buffer_before', 0, self::DAY, 0),
            'after'       => $this->whole($row, 'buffer_after', 0, self::DAY, 0),
            'employees'   => array_values($employees),
        ];
    }

    /** @return array{type: string, amount: string}|null */
    private function deposit(mixed $given, string $price): ?array
    {
        if ($given === null) {
            return null;
        }
        if (!is_array($given)) {
            /* translators: %s: name of a field. */
            $this->fail(sprintf(__('“%s” must be an object with “type” and “amount”.', 'minpin'), 'deposit'));

            return null;
        }
        $this->onlyKnown($given, ['type', 'amount']);
        $type = $given['type'] ?? null;
        if ($type !== 'fixed' && $type !== 'percentage') {
            /* translators: %1$s: name of a field, %2$s: list of allowed values. */
            $this->fail(sprintf(__('“%1$s” can only have %2$s.', 'minpin'), 'deposit type', 'fixed, percentage'));

            return null;
        }
        /* translators: %s: name of a field. */
        $amount = $this->money($given, 'amount', __('“%s” of the deposit must be a number like 10 or 10.50.', 'minpin'));
        if (bccomp($amount, '0', 2) <= 0) {
            $this->fail(__('the deposit must be more than 0. Leave it out if there is none.', 'minpin'));
        } elseif ($type === 'percentage' && bccomp($amount, '100', 2) > 0) {
            $this->fail(__('the deposit cannot be more than 100 percent.', 'minpin'));
        } elseif ($type === 'fixed' && bccomp($amount, $price, 2) > 0) {
            $this->fail(__('the deposit cannot be more than the price.', 'minpin'));
        }

        return ['type' => $type, 'amount' => $amount];
    }

    private function form(mixed $given): void
    {
        $this->place = __('Form', 'minpin');
        if (!$this->isRecord($given)) {
            return;
        }
        $this->onlyKnown($given, ['look', 'color']);
        $looks = self::looks();
        if (isset($given['look'])) {
            if (is_string($given['look']) && in_array($given['look'], $looks, true)) {
                $this->form['look'] = $given['look'];
            } else {
                /* translators: %1$s: name of a field, %2$s: list of allowed values. */
                $this->fail(sprintf(__('“%1$s” can only have %2$s.', 'minpin'), 'look', implode(', ', $looks)));
            }
        }
        if (isset($given['color'])) {
            $color = FieldRules::color($given['color']);
            if ($color === null) {
                /* translators: %s: name of a field. */
                $this->fail(sprintf(__('“%s” must be a colour like #1F7A5C.', 'minpin'), 'color'));
            } else {
                $this->form['color'] = $color;
            }
        }
        $this->place = '';
    }

    /** @return list<string> the looks the plugin always has; those of other plugins may go away */
    public static function looks(): array
    {
        return ['clean', 'ticket', 'soft', 'night', 'line'];
    }

    /** Records are told apart by their names, so a name can be used once. */
    private function noTwins(): void
    {
        foreach (array_keys(self::LIMITS) as $kind) {
            $seen = [];
            foreach ($this->{$kind} as $i => $row) {
                $name = is_array($row) ? $row['name'] : $row;
                if ($name !== '' && isset($seen[self::key($name)])) {
                    $this->place = $this->placeOf($kind, $i, $name);
                    /* translators: %d: number of the other record in the list. */
                    $this->fail(sprintf(__('number %d in the list has the same name. Give each its own name.', 'minpin'), $seen[self::key($name)] + 1));
                }
                $seen[self::key($name)] ??= $i;
            }
        }
        $this->place = '';
    }

    /**
     * @param array<mixed> $row
     * @param list<string> $known
     */
    private function at(string $kind, int $i, array $row, array $known): void
    {
        $name        = is_string($row['name'] ?? null) ? mb_substr(self::clean($row['name']), 0, 60) : '';
        $this->place = $this->placeOf($kind, $i, $name);
        $this->onlyKnown($row, $known);
    }

    private function placeOf(string $kind, int $i, string $name): string
    {
        $place = sprintf(match ($kind) {
            /* translators: %d: number in the list. */
            'locations'  => __('Location %d', 'minpin'),
            /* translators: %d: number in the list. */
            'categories' => __('Category %d', 'minpin'),
            /* translators: %d: number in the list. */
            'employees'  => __('Employee %d', 'minpin'),
            /* translators: %d: number in the list. */
            default      => __('Service %d', 'minpin'),
        }, $i + 1);

        return $name === '' ? $place : "{$place} ({$name})";
    }

    /**
     * @param array<mixed> $data
     * @return array<int, array<mixed>>
     */
    private function records(array $data, string $kind): array
    {
        $rows = $this->rows($data, $kind, self::LIMITS[$kind]);
        foreach ($rows as $i => $row) {
            $this->place = $this->placeOf($kind, $i, '');
            // An empty one stays, so that its missing fields are named.
            $rows[$i] = $this->isRecord($row) ? $row : [];
        }
        $this->place = '';

        return $rows;
    }

    /**
     * @param array<mixed> $row
     * @return list<mixed>
     */
    private function rows(array $row, string $field, int $max, bool $required = false): array
    {
        $rows = $row[$field] ?? null;
        if ($rows === null && !$required) {
            return [];
        }
        if (!is_array($rows) || !array_is_list($rows) || ($required && $rows === [])) {
            $this->fail($required
                /* translators: %s: name of a field. */
                ? sprintf(__('“%s” must be a list with at least one entry.', 'minpin'), $field)
                /* translators: %s: name of a field. */
                : sprintf(__('“%s” must be a list.', 'minpin'), $field));

            return [];
        }
        if (count($rows) > $max) {
            /* translators: %1$s: name of a field, %2$d: number of entries. */
            $this->fail(sprintf(__('“%1$s” can have %2$d entries at most.', 'minpin'), $field, $max));

            return [];
        }

        return $rows;
    }

    /** @phpstan-assert-if-true array<mixed> $given */
    private function isRecord(mixed $given): bool
    {
        if (is_array($given) && ($given === [] || !array_is_list($given))) {
            return true;
        }
        $this->fail(__('must be an object in curly brackets.', 'minpin'));

        return false;
    }

    /**
     * @param array<mixed> $row
     * @param list<string> $known
     */
    private function onlyKnown(array $row, array $known): void
    {
        foreach (array_diff(array_map('strval', array_keys($row)), $known) as $field) {
            /* translators: %1$s: name of a field, %2$s: list of allowed names. */
            $this->fail(sprintf(__('“%1$s” is not a field of the format. There can be: %2$s.', 'minpin'), mb_substr(str_replace(['<', '>'], '', self::clean($field)), 0, 40), implode(', ', $known)));
        }
    }

    /** @param array<mixed> $row */
    private function text(array $row, string $field, int $max, bool $required = false, bool $lines = false): string
    {
        $value = $row[$field] ?? null;
        if ($value === null && !$required) {
            return '';
        }
        if ($value !== null && !is_string($value)) {
            /* translators: %s: name of a field. */
            $this->fail(sprintf(__('“%s” must be text in quotes.', 'minpin'), $field));

            return '';
        }
        $value = self::clean((string) $value, $lines);
        if ($value === '' && $required) {
            /* translators: %s: name of a field. */
            $this->fail(sprintf(__('“%s” is missing.', 'minpin'), $field));
        } elseif (mb_strlen($value) > $max) {
            /* translators: %1$s: name of a field, %2$d: number of characters. */
            $this->fail(sprintf(__('“%1$s” can have %2$d characters at most.', 'minpin'), $field, $max));
        } elseif (preg_match('/[<>]/', $value) === 1) {
            /* translators: %s: name of a field. */
            $this->fail(sprintf(__('“%s” must be plain text, without HTML and the signs < and >.', 'minpin'), $field));

            return '';
        }

        return $value;
    }

    /** @param array<mixed> $row */
    private function whole(array $row, string $field, int $min, int $max, ?int $default = null): int
    {
        if (!isset($row[$field]) && $default !== null) {
            return $default;
        }
        $value = $row[$field] ?? null;
        $whole = FieldRules::whole(is_float($value) && floor($value) === $value && abs($value) < 1e9 ? (int) $value : $value, $min, $max);
        if ($whole === null) {
            $this->fail($max === self::DAY
                /* translators: %1$s: name of a field, %2$d: smallest number, %3$d: largest number. */
                ? sprintf(__('“%1$s” must be a whole number of minutes from %2$d to %3$d.', 'minpin'), $field, $min, $max)
                /* translators: %1$s: name of a field, %2$d: smallest number, %3$d: largest number. */
                : sprintf(__('“%1$s” must be a whole number from %2$d to %3$d.', 'minpin'), $field, $min, $max));
        }

        return $whole ?? $min;
    }

    /**
     * @param array<mixed> $row
     * @return string like "25.50"
     */
    private function money(array $row, string $field, string $refusal): string
    {
        $value = $row[$field] ?? null;
        $text  = is_int($value) || is_float($value) || is_string($value) ? trim((string) $value) : '';
        if (preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $text) !== 1) {
            $this->fail(sprintf($refusal, $field));

            return '0.00';
        }

        return bcadd($text, '0', 2);
    }

    /**
     * @param array<mixed> $row
     * @return array{int, int}|null minutes of the day
     */
    private function span(array $row): ?array
    {
        $span = [];
        foreach (['from', 'to'] as $field) {
            $value = $row[$field] ?? null;
            if (!is_string($value) || preg_match('/^(?:([01]?\d|2[0-3]):([0-5]\d)|24:00)$/D', trim($value), $m) !== 1) {
                /* translators: %s: name of a field. */
                $this->fail(sprintf(__('“%s” must be a time like 09:00 or 18:30.', 'minpin'), $field));

                return null;
            }
            $span[] = isset($m[1]) ? 60 * (int) $m[1] + (int) $m[2] : self::DAY;
        }
        if ($span[0] >= $span[1]) {
            $this->fail(__('“to” must be later than “from”. Write midnight as 24:00, and split hours that go past it into two days.', 'minpin'));

            return null;
        }

        return [$span[0], $span[1]];
    }

    /**
     * @param array{int, int} $span
     * @param list<array{int, int}> $others
     */
    private static function overlaps(array $span, array $others): bool
    {
        foreach ($others as $other) {
            if ($span[0] < $other[1] && $other[0] < $span[1]) {
                return true;
            }
        }

        return false;
    }

    /** One line (or lines) of text: no control or invisible formatting characters, single spaces. */
    private static function clean(string $text, bool $lines = false): string
    {
        $text = (string) preg_replace($lines ? '/[^\P{C}\n\x{200D}]+/u' : '/[^\P{C}\x{200D}]+/u', $lines ? '' : ' ', str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $text));

        return trim((string) preg_replace($lines ? '/[^\S\n]+/u' : '/\s+/u', ' ', $text));
    }

    private function failSize(): void
    {
        /* translators: %d: size in kilobytes. */
        $this->fail(sprintf(__('The file is too large: %d KB at most.', 'minpin'), intdiv(self::MAX_BYTES, 1000)));
    }

    private function fail(string $message): void
    {
        $this->errors[] = $this->place === '' ? $message : "{$this->place}: {$message}";
    }
}
