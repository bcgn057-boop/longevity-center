<?php

namespace App\Prescriptions;

use App\Models\Prescription;
use App\Models\ProtocolWeeklyCheckin;
use Illuminate\Support\Carbon;

/**
 * A protocol runs in weeks from its start date. A week's check-in opens on
 * its last day and stays open for a further week; after that it is missed.
 */
final class WeeklyCheckins
{
    public const GRACE_DAYS = 7;

    public const DEFAULT_WEEKS = 13;

    public const RATINGS = ['full', 'partial', 'none'];

    public static function totalWeeks(Prescription $prescription): int
    {
        if ($prescription->ends_on === null) {
            return self::DEFAULT_WEEKS;
        }

        return max(1, (int) ceil(($prescription->starts_on->diffInDays($prescription->ends_on) + 1) / 7));
    }

    /**
     * @return array{0: string, 1: string} first and last day of the week
     */
    public static function range(Prescription $prescription, int $week): array
    {
        $start = Carbon::parse($prescription->starts_on->toDateString())->addDays(($week - 1) * 7);

        return [$start->toDateString(), $start->copy()->addDays(6)->toDateString()];
    }

    /**
     * checked_in, ready, in_progress, missed or upcoming.
     */
    public static function state(string $start, string $end, bool $checkedIn, string $today): string
    {
        return match (true) {
            $checkedIn => 'checked_in',
            $today < $start => 'upcoming',
            $today < $end => 'in_progress',
            $today <= Carbon::parse($end)->addDays(self::GRACE_DAYS)->toDateString() => 'ready',
            default => 'missed',
        };
    }

    /**
     * Whether a check-in for the week can be given or changed today.
     */
    public static function isOpen(Prescription $prescription, int $week, string $today): bool
    {
        if ($week < 1 || $week > self::totalWeeks($prescription)) {
            return false;
        }

        [, $end] = self::range($prescription, $week);

        return $today >= $end && $today <= Carbon::parse($end)->addDays(self::GRACE_DAYS)->toDateString();
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(Prescription $prescription, string $today): array
    {
        $given = $prescription->weeklyCheckins->keyBy('week');
        $total = self::totalWeeks($prescription);
        $weeks = [];
        $current = null;
        $needs = null;

        for ($number = 1; $number <= $total; $number++) {
            [$start, $end] = self::range($prescription, $number);
            $checkin = $given->get($number);
            $state = self::state($start, $end, $checkin !== null, $today);

            if ($today >= $start && $today <= $end) {
                $current = $number;
            }

            if ($state === 'ready' && $needs === null) {
                $needs = $number;
            }

            $weeks[] = [
                'number' => $number,
                'start' => $start,
                'end' => $end,
                'state' => $state,
                'open' => $state === 'ready' || ($checkin !== null && self::isOpen($prescription, $number, $today)),
                'checked_in_on' => $checkin instanceof ProtocolWeeklyCheckin ? $checkin->checked_in_at->setTimezone((string) config('clinic.timezone'))->toDateString() : null,
                'ratings' => $checkin?->ratings,
            ];
        }

        $current ??= $today < $weeks[0]['start'] ? 1 : $total;

        return [
            'weeks' => $weeks,
            'total_weeks' => $total,
            'current_week' => $current,
            'default_week' => $needs ?? $current,
            'checked_count' => $given->count(),
        ];
    }
}
