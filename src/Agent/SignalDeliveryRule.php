<?php

declare(strict_types=1);

namespace Nexia\Agent;

use InvalidArgumentException;

final readonly class SignalDeliveryRule
{
    /** @param array<string, mixed> $schedule */
    public function __construct(
        public string $key,
        public SignalQueryMode $query,
        public SignalDeliveryTiming $timing,
        public SignalDeliveryRepeat $repeat,
        public array $schedule = [],
    ) {
        $relative = $timing === SignalDeliveryTiming::Relative;
        $changeDriven = in_array($timing, [SignalDeliveryTiming::NextBriefing, SignalDeliveryTiming::Delay], true);
        if (! preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/D', $key)
            || $relative !== ($query === SignalQueryMode::Anchor)
            || ($changeDriven && $query !== SignalQueryMode::Changes)
            || ($repeat === SignalDeliveryRepeat::OncePerChange && $query !== SignalQueryMode::Changes)
            || ($repeat === SignalDeliveryRepeat::WhilePending && ($query !== SignalQueryMode::Current || $changeDriven))
            || ! $this->validSchedule()) {
            throw new InvalidArgumentException('Invalid Signal delivery rule.');
        }
    }

    public static function fromArray(array $data): self
    {
        $query = is_string($data['query'] ?? null) ? SignalQueryMode::tryFrom($data['query']) : null;
        $timing = is_string($data['timing'] ?? null) ? SignalDeliveryTiming::tryFrom($data['timing']) : null;
        $repeat = is_string($data['repeat'] ?? null) ? SignalDeliveryRepeat::tryFrom($data['repeat']) : null;
        if (array_diff(array_keys($data), ['key', 'query', 'timing', 'repeat', 'schedule']) !== []
            || ! is_string($data['key'] ?? null) || $query === null || $timing === null || $repeat === null
            || (array_key_exists('schedule', $data) && ! is_array($data['schedule']))) {
            throw new InvalidArgumentException('Invalid Signal delivery rule.');
        }

        return new self($data['key'], $query, $timing, $repeat, $data['schedule'] ?? []);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'query' => $this->query->value,
            'timing' => $this->timing->value,
            'repeat' => $this->repeat->value,
            ...($this->schedule === [] ? [] : ['schedule' => $this->schedule]),
        ];
    }

    private function validSchedule(): bool
    {
        $schedule = $this->schedule;
        $fields = match ($this->timing) {
            SignalDeliveryTiming::NextBriefing => [],
            SignalDeliveryTiming::Delay => ['minutes'],
            SignalDeliveryTiming::Daily => ['time', 'timezone', 'weekdays'],
            SignalDeliveryTiming::Weekly => ['time', 'timezone', 'weekdays', 'interval_weeks', 'start_date'],
            SignalDeliveryTiming::Monthly => ['time', 'timezone', 'days', 'missing_day'],
            SignalDeliveryTiming::Quarterly => ['time', 'timezone', 'days', 'missing_day', 'quarter_month'],
            SignalDeliveryTiming::Relative => ['time', 'timezone', 'anchor', 'offsets_days', 'catch_up'],
        };
        if (array_diff(array_keys($schedule), $fields) !== []) {
            return false;
        }
        if ($this->timing === SignalDeliveryTiming::NextBriefing) {
            return true;
        }
        if ($this->timing === SignalDeliveryTiming::Delay) {
            return self::integerBetween($schedule['minutes'] ?? null, 1, 525600);
        }

        $time = $schedule['time'] ?? null;
        if (! is_string($time) || ! preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/D', $time)
            || ! in_array($schedule['timezone'] ?? null, ['user', 'legal_entity'], true)) {
            return false;
        }

        $weekdays = static fn (mixed $value): bool => self::validList($value, 7,
            static fn (mixed $day): bool => self::integerBetween($day, 1, 7));
        $monthDays = static fn (mixed $value): bool => self::validList($value, 32,
            static fn (mixed $day): bool => $day === 'last' || self::integerBetween($day, 1, 31));
        $missingDay = ! array_key_exists('missing_day', $schedule)
            || in_array($schedule['missing_day'], ['skip', 'last'], true);

        return match ($this->timing) {
            SignalDeliveryTiming::Daily => ! array_key_exists('weekdays', $schedule) || $weekdays($schedule['weekdays']),
            SignalDeliveryTiming::Weekly => $weekdays($schedule['weekdays'] ?? null) && self::validWeeklyInterval($schedule),
            SignalDeliveryTiming::Monthly => $monthDays($schedule['days'] ?? null) && $missingDay,
            SignalDeliveryTiming::Quarterly => $monthDays($schedule['days'] ?? null) && $missingDay
                && self::integerBetween($schedule['quarter_month'] ?? null, 1, 3),
            SignalDeliveryTiming::Relative => is_string($schedule['anchor'] ?? null)
                && preg_match('/\A[a-z][a-z0-9_]{0,63}\z/D', $schedule['anchor'])
                && (! array_key_exists('catch_up', $schedule) || is_bool($schedule['catch_up']))
                && self::validList($schedule['offsets_days'] ?? null, 32,
                    static fn (mixed $days): bool => self::integerBetween($days, -3660, 3660)),
            default => false,
        };
    }

    private static function validWeeklyInterval(array $schedule): bool
    {
        $interval = array_key_exists('interval_weeks', $schedule) ? $schedule['interval_weeks'] : 1;
        if (! self::integerBetween($interval, 1, 52)) {
            return false;
        }
        if (! array_key_exists('start_date', $schedule)) {
            return $interval === 1;
        }

        $date = $schedule['start_date'];

        return is_string($date) && preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/D', $date, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    private static function integerBetween(mixed $value, int $minimum, int $maximum): bool
    {
        return is_int($value) && $value >= $minimum && $value <= $maximum;
    }

    private static function validList(mixed $items, int $max, callable $valid): bool
    {
        if (! is_array($items) || ! array_is_list($items) || $items === [] || count($items) > $max) {
            return false;
        }
        foreach ($items as $index => $item) {
            if (! $valid($item) || in_array($item, array_slice($items, 0, $index), true)) {
                return false;
            }
        }

        return true;
    }
}
