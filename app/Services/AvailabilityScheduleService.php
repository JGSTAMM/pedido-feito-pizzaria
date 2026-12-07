<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StoreSetting;
use Carbon\CarbonInterface;

class AvailabilityScheduleService
{
    private const DAY_ALIASES = [
        '0' => 0, 'dom' => 0, 'domingo' => 0, 'sun' => 0, 'sunday' => 0,
        '1' => 1, 'seg' => 1, 'segunda' => 1, 'mon' => 1, 'monday' => 1,
        '2' => 2, 'ter' => 2, 'terca' => 2, 'terça' => 2, 'tue' => 2, 'tuesday' => 2,
        '3' => 3, 'qua' => 3, 'quarta' => 3, 'wed' => 3, 'wednesday' => 3,
        '4' => 4, 'qui' => 4, 'quinta' => 4, 'thu' => 4, 'thursday' => 4,
        '5' => 5, 'sex' => 5, 'sexta' => 5, 'fri' => 5, 'friday' => 5,
        '6' => 6, 'sab' => 6, 'sábado' => 6, 'sabado' => 6, 'sat' => 6, 'saturday' => 6,
    ];

    private const DAY_LABELS = [
        0 => 'Dom', 1 => 'Seg', 2 => 'Ter', 3 => 'Qua', 4 => 'Qui', 5 => 'Sex', 6 => 'Sáb',
    ];

    /**
     * Normalizes raw schedule windows into clean [{ days: int[], start: 'HH:MM', end: 'HH:MM' }].
     *
     * @param  array<int, mixed>|null  $windows
     * @return array<int, array{days: array<int, int>, start: string, end: string}>
     */
    public function normalizeSchedule(?array $windows): array
    {
        if (empty($windows)) {
            return [];
        }

        $normalized = [];
        foreach ($windows as $window) {
            if (! is_array($window)) {
                continue;
            }

            $days = [];
            foreach ((array) ($window['days'] ?? []) as $rawDay) {
                $key = strtolower(trim((string) $rawDay));
                if (isset(self::DAY_ALIASES[$key])) {
                    $days[] = self::DAY_ALIASES[$key];
                } elseif (is_numeric($rawDay) && (int) $rawDay >= 0 && (int) $rawDay <= 6) {
                    $days[] = (int) $rawDay;
                }
            }
            $days = array_values(array_unique($days));
            sort($days);

            $start = trim((string) ($window['start'] ?? ''));
            $end = trim((string) ($window['end'] ?? ''));

            if ($days === [] || ! preg_match('/^\d{2}:\d{2}$/', $start) || ! preg_match('/^\d{2}:\d{2}$/', $end)) {
                continue;
            }

            $normalized[] = [
                'days' => $days,
                'start' => $start,
                'end' => $end,
            ];
        }

        return $normalized;
    }

    /**
     * Evaluates whether a list of day+time windows permits display/sale at $now.
     * Null or empty windows mean "always available".
     *
     * @param  array<int, mixed>|null  $windows
     */
    public function isScheduleActive(?array $windows, ?CarbonInterface $now = null): bool
    {
        $normalized = $this->normalizeSchedule($windows);
        if ($normalized === []) {
            return true;
        }

        $moment = ($now ?? now())->copy();
        $currentDay = (int) $moment->dayOfWeek;
        $prevDay = ($currentDay + 6) % 7;
        $currentHm = $moment->format('H:i');

        foreach ($normalized as $window) {
            $days = $window['days'];
            $start = $window['start'];
            $end = $window['end'];

            if ($start <= $end) {
                if (in_array($currentDay, $days, true) && $currentHm >= $start && $currentHm <= $end) {
                    return true;
                }
            } else {
                // Overnight window (e.g. 18:00 -> 02:00)
                if (in_array($currentDay, $days, true) && $currentHm >= $start) {
                    return true;
                }
                if (in_array($prevDay, $days, true) && $currentHm <= $end) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Checks stock availability + category schedule + product-level schedule.
     */
    public function isProductAvailableNow(
        Product $product,
        ?StoreSetting $settings = null,
        ?CarbonInterface $now = null
    ): bool {
        if ((bool) $product->is_out_of_stock) {
            return false;
        }

        if ((bool) $product->track_stock && (int) ($product->stock_quantity ?? 0) <= 0) {
            return false;
        }

        $settings ??= StoreSetting::current();
        $catSchedules = is_array($settings?->category_schedules) ? $settings->category_schedules : [];

        if ($product->category && isset($catSchedules[$product->category]) && is_array($catSchedules[$product->category])) {
            if (! $this->isScheduleActive($catSchedules[$product->category], $now)) {
                return false;
            }
        }

        if (is_array($product->availability_schedule) && $product->availability_schedule !== []) {
            if (! $this->isScheduleActive($product->availability_schedule, $now)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Builds a short readable label for schedule badges (e.g. "Seg, Ter 11:00-14:30").
     *
     * @param  array<int, mixed>|null  $windows
     */
    public function formatScheduleSummary(?array $windows): ?string
    {
        $normalized = $this->normalizeSchedule($windows);
        if ($normalized === []) {
            return null;
        }

        $parts = [];
        foreach ($normalized as $window) {
            $dayStr = implode(', ', array_map(fn (int $d): string => self::DAY_LABELS[$d] ?? (string) $d, $window['days']));
            $parts[] = "{$dayStr} {$window['start']}–{$window['end']}";
        }

        return implode(' | ', $parts);
    }
}
