<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Http\Request;

class ExportPeriod
{
    /**
     * Resolve start/end Carbon bounds and a clean filename slug from an export request.
     *
     * @return array{period: string, from: ?Carbon, to: ?Carbon, slug: string}
     */
    public static function resolve(Request $request, string $defaultPeriod = 'monthly'): array
    {
        $period = strtolower(trim((string) $request->input('period', $defaultPeriod)));
        $allowed = ['daily', 'weekly', 'monthly', 'yearly', 'custom', 'all'];
        if (! in_array($period, $allowed, true)) {
            $period = $defaultPeriod;
        }

        $now = now();

        if ($period === 'all') {
            return [
                'period' => 'all',
                'from' => null,
                'to' => null,
                'slug' => 'all_dates',
            ];
        }

        if ($period === 'daily') {
            $date = self::parseDate($request->input('reference_date') ?: $request->input('date'), $now);
            return [
                'period' => 'daily',
                'from' => $date->copy()->startOfDay(),
                'to' => $date->copy()->endOfDay(),
                'slug' => 'daily_' . $date->format('Y-m-d'),
            ];
        }

        if ($period === 'weekly') {
            $date = self::parseDate($request->input('reference_date') ?: $request->input('date'), $now);
            $from = $date->copy()->startOfWeek();
            $to = $date->copy()->endOfWeek();
            return [
                'period' => 'weekly',
                'from' => $from,
                'to' => $to,
                'slug' => 'weekly_' . $from->format('Y-m-d') . '_to_' . $to->format('Y-m-d'),
            ];
        }

        if ($period === 'yearly') {
            $yearInput = $request->input('year');
            $year = is_numeric($yearInput) ? max(2000, min(2100, (int) $yearInput)) : (int) self::parseDate($request->input('reference_date'), $now)->year;
            $from = Carbon::create($year, 1, 1)->startOfDay();
            $to = Carbon::create($year, 12, 31)->endOfDay();
            return [
                'period' => 'yearly',
                'from' => $from,
                'to' => $to,
                'slug' => 'yearly_' . $year,
            ];
        }

        if ($period === 'custom') {
            $from = self::parseDate($request->input('date_from'), $now->copy()->subDays(29))->startOfDay();
            $to = self::parseDate($request->input('date_to'), $now)->endOfDay();
            if ($from->gt($to)) {
                [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
            }
            return [
                'period' => 'custom',
                'from' => $from,
                'to' => $to,
                'slug' => $from->format('Y-m-d') . '_to_' . $to->format('Y-m-d'),
            ];
        }

        // Default: monthly
        $monthInput = trim((string) $request->input('month', ''));
        if (preg_match('/^\d{4}-\d{2}$/', $monthInput)) {
            $ref = Carbon::createFromFormat('Y-m', $monthInput)->startOfMonth();
        } else {
            $ref = self::parseDate($request->input('reference_date'), $now);
        }

        return [
            'period' => 'monthly',
            'from' => $ref->copy()->startOfMonth(),
            'to' => $ref->copy()->endOfMonth(),
            'slug' => 'monthly_' . $ref->format('Y-m'),
        ];
    }

    private static function parseDate($value, Carbon $fallback): Carbon
    {
        if (empty($value)) {
            return $fallback->copy();
        }

        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            return $fallback->copy();
        }
    }
}
