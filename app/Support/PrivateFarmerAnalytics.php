<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Shared\Date;

class PrivateFarmerAnalytics
{
    public static function forSheet(string $tab, ?array $sheet): ?array
    {
        if (! in_array($tab, ['calves', 'milk'], true) || ! $sheet || $sheet['rows'] === []) {
            return null;
        }

        $headers = array_flip(array_map(fn ($header) => strtolower(trim((string) $header)), $sheet['headers']));
        $column = function (array $aliases) use ($headers): ?int {
            foreach ($aliases as $alias) {
                if (isset($headers[$alias])) {
                    return $headers[$alias];
                }
            }

            return null;
        };

        return $tab === 'calves'
            ? self::calves($sheet['rows'], $column(['birth date', 'date of birth']), $column(['sex']))
            : self::milk($sheet['rows'], $column(['actual date of collection', 'record date', 'date']),
                $column(['total', 'total liters']), $column(['milk traded']), isset($headers['total liters']) ? 'L' : 'kg');
    }

    private static function calves(array $rows, ?int $date, ?int $sex): array
    {
        $counts = ['Female' => 0, 'Male' => 0, 'Unrecorded' => 0];
        $years = [];
        foreach ($rows as $row) {
            $category = match (strtolower(trim((string) ($row[$sex] ?? '')))) {
                'f', 'female' => 'Female',
                'm', 'male' => 'Male',
                default => 'Unrecorded',
            };
            $counts[$category]++;
            if ($birth = self::period($row[$date] ?? null)) {
                $year = substr($birth, 0, 4);
                $years[$year] = ($years[$year] ?? 0) + 1;
            }
        }
        ksort($years);

        return [
            'title' => 'Calf Drop Analytics',
            'cards' => ['Calf records' => number_format(count($rows)), 'Female' => number_format($counts['Female']),
                'Male' => number_format($counts['Male']), 'Sex unrecorded' => number_format($counts['Unrecorded'])],
            'chartTitle' => 'Calves by birth year',
            'chartNote' => 'Most recent 8 recorded years · '.number_format(count($rows) - array_sum($years)).' without a birth date',
            'series' => array_slice($years, -8, null, true),
            'unit' => '',
        ];
    }

    private static function milk(array $rows, ?int $date, ?int $totalColumn, ?int $tradedColumn, string $unit): array
    {
        $months = [];
        $total = $traded = $dated = 0;
        foreach ($rows as $row) {
            $volume = self::amount($row[$totalColumn] ?? null);
            $total += $volume;
            $traded += self::amount($row[$tradedColumn] ?? null);
            if ($month = self::period($row[$date] ?? null)) {
                $months[$month] = ($months[$month] ?? 0) + $volume;
                $dated++;
            }
        }
        ksort($months);
        $lastMonth = array_key_last($months);

        return [
            'title' => 'Milk Production Analytics',
            'cards' => [
                'Total production' => number_format($total, 2).' '.$unit,
                'Milk traded' => $tradedColumn === null ? '—' : number_format($traded, 2).' '.$unit,
                'Collection records' => number_format(count($rows)),
                'Latest month' => $lastMonth ? number_format($months[$lastMonth], 2).' '.$unit : '—',
            ],
            'chartTitle' => 'Production by collection month',
            'chartNote' => 'Most recent 12 recorded months · '.number_format(count($rows) - $dated).' without a collection date',
            'series' => array_slice($months, -12, null, true),
            'unit' => $unit,
        ];
    }

    private static function amount(mixed $value): float
    {
        $value = str_replace(',', '', trim((string) $value));

        return is_numeric($value) ? max(0, (float) $value) : 0;
    }

    private static function period(mixed $value): ?string
    {
        if (is_numeric($value) && $value > 1000 && $value < 100000) {
            return Date::excelToDateTimeObject((float) $value)->format('Y-m');
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:$|[ T])/', trim((string) $value), $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return $parts[1].'-'.$parts[2];
        }

        return null;
    }
}
