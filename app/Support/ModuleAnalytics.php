<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;

final class ModuleAnalytics
{
    public static function datePart(Builder $query, string $part, string $date): string
    {
        if ($query->getConnection()->getDriverName() !== 'sqlite') {
            return "EXTRACT($part FROM $date)";
        }

        return match ($part) {
            'YEAR' => "CAST(strftime('%Y', $date) AS INTEGER)",
            'MONTH' => "CAST(strftime('%m', $date) AS INTEGER)",
            'QUARTER' => "((CAST(strftime('%m', $date) AS INTEGER) + 2) / 3)",
        };
    }

    public static function period(Builder $query, Request $request, string $date, bool $yearAndQuarter = true): void
    {
        $rules = ['month' => ['nullable', 'integer', 'between:1,12']];
        if ($yearAndQuarter) {
            $rules += ['year' => ['nullable', 'digits:4'], 'quarter' => ['nullable', 'integer', 'between:1,4']];
        }
        $period = $request->validate($rules);

        foreach (['year' => 'YEAR', 'quarter' => 'QUARTER', 'month' => 'MONTH'] as $key => $function) {
            if (isset($period[$key])) {
                $query->whereRaw(self::datePart($query, $function, $date).' = ?', [(int) $period[$key]]);
            }
        }
    }

    public static function monthly(Builder $query, string $date, string $aggregate): array
    {
        $month = $query->getConnection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', $date)"
            : "SUBSTRING(CONCAT('', $date), 1, 7)";

        return (clone $query)->reorder()->select([])
            ->whereRaw("$date IS NOT NULL")
            ->selectRaw("$month as month_key, $aggregate as metric")
            ->groupBy('month_key')->orderBy('month_key')->pluck('metric', 'month_key')->all();
    }

    public static function sort(Builder $query, Request $request, array $fields): void
    {
        $field = $request->query('sort');
        if (is_string($field) && isset($fields[$field])) {
            $query->orderBy($fields[$field], $request->query('direction') === 'asc' ? 'asc' : 'desc');
        }
    }
}
