<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\StoreSetting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class StoreAvailabilityService
{
    private const DAY_MAP = [
        0 => 'sunday',
        1 => 'monday',
        2 => 'tuesday',
        3 => 'wednesday',
        4 => 'thursday',
        5 => 'friday',
        6 => 'saturday',
    ];

    private const DAY_PT = [
        'sunday' => 'domingo',
        'monday' => 'segunda-feira',
        'tuesday' => 'terça-feira',
        'wednesday' => 'quarta-feira',
        'thursday' => 'quinta-feira',
        'friday' => 'sexta-feira',
        'saturday' => 'sábado',
    ];

    /**
     * Evaluate whether the digital menu can accept online orders right now.
     *
     * @return array<string, mixed>
     */
    public function evaluate(?StoreSetting $setting = null, ?CarbonInterface $now = null): array
    {
        $setting ??= StoreSetting::first();
        $timezone = config('app.timezone', 'America/Sao_Paulo');
        $currentTime = $now
            ? CarbonImmutable::instance($now)->setTimezone($timezone)
            : CarbonImmutable::now($timezone);

        $isStoreOpen = $setting ? (bool) $setting->is_open : true;
        $allowPreorderWhenClosed = $setting ? (bool) ($setting->allow_preorder_when_closed ?? false) : false;
        $activeRegister = CashRegister::where('status', 'open')->latest()->first();
        $isCashRegisterOpen = $activeRegister !== null;

        $openingHours = $setting?->opening_hours;
        $isWithinHours = $this->isWithinOpeningHours(
            is_array($openingHours) ? $openingHours : null,
            $currentTime
        );
        $todayHours = $this->formatTodayHours(
            is_array($openingHours) ? $openingHours : null,
            $currentTime
        );
        $nextOpening = $this->resolveNextOpening(
            is_array($openingHours) ? $openingHours : null,
            $currentTime
        );

        $reason = $this->resolveClosedReason($isStoreOpen, $isCashRegisterOpen, $isWithinHours);
        $isAcceptingOrders = $reason === null;
        $canAcceptPreorder = ! $isAcceptingOrders && $allowPreorderWhenClosed && $nextOpening !== null;

        return [
            'is_accepting_orders' => $isAcceptingOrders,
            'is_accepting_table_qr' => $isCashRegisterOpen,
            'reason' => $reason,
            'message' => $this->resolveMessage($reason, $todayHours),
            'is_store_open' => $isStoreOpen,
            'is_cash_register_open' => $isCashRegisterOpen,
            'is_within_opening_hours' => $isWithinHours,
            'cash_register_id' => $activeRegister?->id,
            'today_hours' => $todayHours,
            'allow_preorder_when_closed' => $allowPreorderWhenClosed,
            'can_accept_preorder' => $canAcceptPreorder,
            'next_opening' => $nextOpening,
        ];
    }

    /**
     * Resolves the next upcoming opening shift window based on opening_hours.
     *
     * @return array<string, string>|null
     */
    public function resolveNextOpening(?array $openingHours, ?CarbonInterface $now = null): ?array
    {
        $timezone = config('app.timezone', 'America/Sao_Paulo');
        $currentTime = $now
            ? CarbonImmutable::instance($now)->setTimezone($timezone)
            : CarbonImmutable::now($timezone);

        if (empty($openingHours)) {
            $fallbackStart = $currentTime->addHour()->startOfHour();
            if ($fallbackStart->lessThanOrEqualTo($currentTime->addMinutes(15))) {
                $fallbackStart = $fallbackStart->addHour();
            }
            $fallbackEnd = $fallbackStart->endOfDay();

            return [
                'date' => $fallbackStart->format('Y-m-d'),
                'date_br' => $fallbackStart->format('d/m'),
                'open_time' => $fallbackStart->format('H:i'),
                'close_time' => $fallbackEnd->format('H:i'),
                'open_at' => $fallbackStart->toIso8601String(),
                'close_at' => $fallbackEnd->toIso8601String(),
                'relative_day' => $fallbackStart->isSameDay($currentTime) ? 'today' : 'tomorrow',
                'day_label' => $fallbackStart->isSameDay($currentTime) ? 'hoje' : 'amanhã',
                'natural_phrase' => ($fallbackStart->isSameDay($currentTime) ? 'hoje' : 'amanhã').' a partir das '.$fallbackStart->format('H:i'),
            ];
        }

        for ($offset = 0; $offset <= 7; $offset++) {
            $candidateDay = $currentTime->addDays($offset);
            $dayKey = self::DAY_MAP[$candidateDay->dayOfWeek] ?? null;
            $config = $dayKey ? ($openingHours[$dayKey] ?? null) : null;

            if (! is_array($config) || ! empty($config['closed']) || empty($config['open']) || empty($config['close'])) {
                continue;
            }

            $openStr = trim((string) $config['open']);
            $closeStr = trim((string) $config['close']);
            if (
                ! preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $openStr)
                || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $closeStr)
            ) {
                continue;
            }

            try {
                $start = $candidateDay->setTimeFromTimeString($openStr);
                $end = $candidateDay->setTimeFromTimeString($closeStr);
            } catch (\Throwable) {
                continue;
            }

            if ($end->lessThanOrEqualTo($start)) {
                $end = $end->addDay();
            }

            // If today's shift is paused manually (is_open=false) during active hours or hasn't opened yet, today still counts!
            if ($currentTime->greaterThanOrEqualTo($end)) {
                continue;
            }

            $relativeDay = $offset === 0 ? 'today' : ($offset === 1 ? 'tomorrow' : 'weekday');
            $dayLabel = match ($offset) {
                0 => 'hoje',
                1 => 'amanhã',
                default => self::DAY_PT[$dayKey] ?? 'no próximo dia de abertura',
            };
            $openHhMm = $start->format('H:i');
            $closeHhMm = $end->format('H:i');

            return [
                'date' => $start->format('Y-m-d'),
                'date_br' => $start->format('d/m'),
                'open_time' => $openHhMm,
                'close_time' => $closeHhMm,
                'open_at' => $start->toIso8601String(),
                'close_at' => $end->toIso8601String(),
                'relative_day' => $relativeDay,
                'day_label' => $dayLabel,
                'natural_phrase' => "{$dayLabel} a partir das {$openHhMm}",
            ];
        }

        return null;
    }

    /**
     * Validates a customer's requested pre-order time against upcoming real store opening shifts.
     *
     * @return array<string, mixed>
     */
    public function validatePreorderTime(CarbonInterface $requestedAt, ?array $openingHours, ?CarbonInterface $now = null): array
    {
        $timezone = config('app.timezone', 'America/Sao_Paulo');
        $currentTime = $now
            ? CarbonImmutable::instance($now)->setTimezone($timezone)
            : CarbonImmutable::now($timezone);
        $target = CarbonImmutable::instance($requestedAt)->setTimezone($timezone);

        if ($target->lessThanOrEqualTo($currentTime->addMinutes(5))) {
            return [
                'ok' => false,
                'error' => 'Esse horário já passou ou está muito em cima. Qual horário depois da abertura você prefere?',
            ];
        }

        if (empty($openingHours)) {
            $dayLabel = $target->isSameDay($currentTime)
                ? 'hoje'
                : ($target->isSameDay($currentTime->addDay()) ? 'amanhã' : $target->format('d/m'));

            return [
                'ok' => true,
                'scheduled_for' => $target,
                'date_br' => $target->format('d/m'),
                'time_br' => $target->format('H:i'),
                'day_label' => $dayLabel,
            ];
        }

        foreach ([$target->subDay(), $target] as $referenceDay) {
            $dayKey = self::DAY_MAP[$referenceDay->dayOfWeek] ?? null;
            $config = $dayKey ? ($openingHours[$dayKey] ?? null) : null;
            if (! is_array($config) || ! empty($config['closed']) || empty($config['open']) || empty($config['close'])) {
                continue;
            }

            try {
                $start = $referenceDay->setTimeFromTimeString(trim((string) $config['open']));
                $end = $referenceDay->setTimeFromTimeString(trim((string) $config['close']));
            } catch (\Throwable) {
                continue;
            }

            if ($end->lessThanOrEqualTo($start)) {
                $end = $end->addDay();
            }

            if ($target->greaterThanOrEqualTo($start) && $target->lessThanOrEqualTo($end->subMinutes(15))) {
                $dayLabel = $target->isSameDay($currentTime)
                    ? 'hoje'
                    : ($target->isSameDay($currentTime->addDay()) ? 'amanhã' : (self::DAY_PT[$dayKey] ?? $target->format('d/m')));

                return [
                    'ok' => true,
                    'scheduled_for' => $target,
                    'date_br' => $target->format('d/m'),
                    'time_br' => $target->format('H:i'),
                    'day_label' => $dayLabel,
                    'open_time' => $start->format('H:i'),
                    'close_time' => $end->format('H:i'),
                ];
            }
        }

        $next = $this->resolveNextOpening($openingHours, $currentTime);
        $windowHint = $next
            ? "vamos atender {$next['day_label']} das *{$next['open_time']} às {$next['close_time']}*"
            : 'estamos fora do horário de funcionamento';

        return [
            'ok' => false,
            'error' => "Nesse horário ainda não estamos abertos — {$windowHint}. Qual horário dentro dessa faixa funciona melhor pra você?",
            'next_opening' => $next,
        ];
    }

    private function resolveClosedReason(bool $isStoreOpen, bool $isCashRegisterOpen, bool $isWithinHours): ?string
    {
        if (! $isStoreOpen) {
            return 'store_closed';
        }

        if (! $isCashRegisterOpen) {
            return 'cash_register_closed';
        }

        if (! $isWithinHours) {
            return 'outside_hours';
        }

        return null;
    }

    private function resolveMessage(?string $reason, ?string $todayHours): ?string
    {
        if ($reason === null) {
            return null;
        }

        if ($reason === 'outside_hours' && $todayHours) {
            return __('digital_menu.availability.outside_hours_with_schedule', ['hours' => $todayHours]);
        }

        return __("digital_menu.availability.{$reason}");
    }

    private function isWithinOpeningHours(?array $openingHours, CarbonImmutable $now): bool
    {
        if (empty($openingHours)) {
            return true;
        }

        foreach ([$now, $now->subDay()] as $referenceDay) {
            $dayKey = self::DAY_MAP[$referenceDay->dayOfWeek] ?? null;
            $config = $dayKey ? ($openingHours[$dayKey] ?? null) : null;

            if (is_array($config) && $this->matchesWindow($referenceDay, $config, $now)) {
                return true;
            }
        }

        return false;
    }

    private function matchesWindow(CarbonImmutable $dayDate, array $config, CarbonImmutable $now): bool
    {
        if (! empty($config['closed']) || empty($config['open']) || empty($config['close'])) {
            return false;
        }

        $openStr = trim((string) $config['open']);
        $closeStr = trim((string) $config['close']);

        if (
            ! preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $openStr)
            || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $closeStr)
        ) {
            return false;
        }

        try {
            $start = $dayDate->setTimeFromTimeString($openStr);
            $end = $dayDate->setTimeFromTimeString($closeStr);
        } catch (\Throwable) {
            return false;
        }

        // Overnight windows (e.g. 18:00 - 00:00 or 18:00 - 02:00) end on the next calendar day.
        if ($end->lessThanOrEqualTo($start)) {
            $end = $end->addDay();
        }

        return $now->greaterThanOrEqualTo($start) && $now->lessThan($end);
    }

    private function formatTodayHours(?array $openingHours, CarbonImmutable $now): ?string
    {
        if (empty($openingHours)) {
            return null;
        }

        $todayKey = self::DAY_MAP[$now->dayOfWeek] ?? null;
        $todayConfig = $todayKey ? ($openingHours[$todayKey] ?? null) : null;

        if (! is_array($todayConfig) || ! empty($todayConfig['closed']) || empty($todayConfig['open']) || empty($todayConfig['close'])) {
            return null;
        }

        return "{$todayConfig['open']} – {$todayConfig['close']}";
    }
}
