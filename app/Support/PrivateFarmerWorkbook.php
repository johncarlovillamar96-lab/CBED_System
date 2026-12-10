<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class PrivateFarmerWorkbook
{
    private const SHEETS = [
        'inventory' => ['BD_ALL'], 'mating' => ['Mating'],
        'breeding' => ['FHPR_Breeding'], 'health' => ['Health Nutrition'],
        'bcs' => ['BCS'], 'milk' => ['MILK', 'MILK (2)'], 'meat' => ['Meat'],
        'manure' => ['MANURE BASED-PRODUCTS'], 'mtd' => ['MTD'], 'exits' => ['BD_Out'],
    ];

    public static function sheetsForTab(string $tab, ?string $snapshot): array
    {
        $sheets = json_decode($snapshot ?? '[]', true, 512, JSON_THROW_ON_ERROR);

        return array_values(array_filter($sheets, fn ($sheet) =>
            in_array($sheet['title'], self::sheetNames($tab), true)));
    }

    public static function sheetNames(string $tab): array
    {
        return self::SHEETS[$tab] ?? ['Calf Drop'];
    }

    public static function isDateColumn(?string $label): bool
    {
        $label = strtolower(trim((string) $label));

        return preg_match('/\b(?:date|birthday|dob)\b/', $label) === 1
            || in_array($label, ['next heat', 'second heat cycle'], true)
            || str_starts_with($label, 'present calving');
    }

    public static function displayDate(mixed $value): string
    {
        $text = trim((string) $value);
        if ($text === '' || (is_numeric($text) && (float) $text === 0.0)) {
            return '—';
        }

        if (is_numeric($text) && $text >= 10000 && $text <= 2958465) {
            return Date::excelToDateTimeObject((float) $text)->format('j-M-y');
        }

        foreach (['Y-m-d', 'Y-m-d H:i:s', 'Y-m-d\TH:i:s', 'n/j/Y', 'n/j/y', 'j-M-Y', 'j-M-y', 'M j, Y', 'F j, Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $text);
            if ($date && \DateTimeImmutable::getLastErrors() === false) {
                return $date->format('j-M-y');
            }
        }

        return $text;
    }

    public function import(object $farmer, string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setLoadSheetsOnly(array_merge(...array_values(self::SHEETS)));
        $reader->setReadEmptyCells(false);
        $book = $reader->load($path);

        try {
            $inventory = $book->getSheetByName('BD_ALL');
            $codes = [];
            $registries = [];
            $farms = [];
            $calves = [];
            if ($inventory) {
                $inventoryHeader = $this->headerRow($inventory, 'BD_ALL');
                foreach (SpreadsheetWorksheetReader::rows($inventory, $inventoryHeader + 1) as $row) {
                    $registry = strtoupper(trim((string) ($row[6] ?? '')));
                    $code = strtoupper(trim((string) ($row[19] ?? '')));
                    if ($registry !== '' && trim((string) ($row[2] ?? '')) !== '') {
                        if ($code !== '') {
                            $codes[$code] = true;
                        }
                        $registries[$registry] = true;
                        $farm = strtoupper(trim((string) ($row[20] ?? '')));
                        if ($farm !== '') {
                            $farms[$farm] = true;
                        }
                        $dam = trim((string) ($row[16] ?? ''));
                        if ($dam !== '' && $dam !== '-') {
                            $birth = $row[8] ?? null;
                            $calves[] = [$registry, $dam, is_numeric($birth) && $birth > 0
                                ? Date::excelToDateTimeObject((float) $birth)->format('Y-m-d') : $birth, $row[7] ?? null];
                        }
                    }
                }
            }
            $herd = strtoupper(trim((string) $farmer->herd_code));
            if ($herd === '' || array_keys($codes) !== [$herd]) {
                throw ValidationException::withMessages(['file' => 'BD_ALL must contain animal records for herd '.$herd.' only.']);
            }

            $tabs = ['calves' => [['title' => 'Calf Drop', 'headers' => ['Calf Registry Number', 'Mother Registry Number', 'Birth Date', 'Sex'], 'rows' => $calves]]];
            foreach (self::SHEETS as $tab => $names) {
                $tabs[$tab] = [];
                foreach ($names as $name) {
                    if ($sheet = $book->getSheetByName($name)) {
                        $tabs[$tab][] = $this->readSheet($sheet, $name, $registries, $farms, $herd);
                    }
                }
            }
        } finally {
            $book->disconnectWorksheets();
        }

        DB::transaction(function () use ($farmer, $tabs) {
            DB::table('agricultural_contacts')->where('id', $farmer->id)->lockForUpdate()->first();
            foreach ($tabs as $tab => $sheets) {
                DB::table('private_farmer_workbooks')->updateOrInsert(
                    ['contact_id' => $farmer->id, 'tab' => $tab],
                    ['sheets' => json_encode($sheets, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)]
                );
            }
        });

        return array_map(fn ($sheets) => array_sum(array_map(fn ($sheet) => count($sheet['rows']), $sheets)), $tabs);
    }

    private function headerRow($sheet, string $name): int
    {
        $header = match ($name) {
            'BD_ALL' => 'farmer/recipient',
            'Mating' => 'date of ai',
            'MTD' => 'yyyy',
            default => null,
        };
        if ($header !== null) {
            foreach (SpreadsheetWorksheetReader::rows($sheet, 1, 8) as $index => $row) {
                if (collect($row)->contains(fn ($value) => strtolower(trim((string) $value)) === $header)) {
                    return $index + 1;
                }
            }
        }
        return 1;
    }

    private function readSheet($sheet, string $name, array $registries, array $farms, string $herd): array
    {
        $headerRow = $this->headerRow($sheet, $name);
        $values = SpreadsheetWorksheetReader::rows($sheet, $headerRow);
        $headers = array_shift($values) ?? [];
        $codeColumn = collect($headers)->search(fn ($value) => strtolower(trim((string) $value)) === 'herd code');
        $width = count($headers);
        $rows = [];
        foreach ($values as $offset => $row) {
            if ($codeColumn !== false) {
                $code = strtoupper(trim((string) ($row[$codeColumn] ?? '')));
                if ($code !== '' && $code !== $herd) {
                    continue;
                }
            }
            if ($name === 'Mating') {
                if (! collect([3, 8])->contains(fn ($column) => isset($registries[strtoupper(trim((string) ($row[$column] ?? '')))]))) {
                    continue;
                }
            }
            if ($name === 'MILK (2)') {
                $farm = strtoupper(trim((string) ($row[1] ?? '')));
                if ($farm !== $herd && ! isset($farms[$farm])) {
                    continue;
                }
            }
            if (in_array($name, ['BCS', 'MTD', 'BD_Out'], true)) {
                $identifier = strtoupper(trim((string) ($row[$name === 'BD_Out' ? 6 : 1] ?? '')));
                if ($identifier === '' || ($name === 'MTD' && ! isset($registries[$identifier]))) {
                    continue;
                }
            }
            $rowNumber = $headerRow + $offset + 1;
            $hasInput = false;
            foreach ($row as $index => &$value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($index + 1).$rowNumber);
                $hasInput = $hasInput || ! $cell->isFormula();
                if (is_numeric($value) && $value > 0 && Date::isDateTime($cell, $value)) {
                    $value = Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
                }
            }
            unset($value);
            if ($hasInput) {
                $rows[] = array_slice($row, 0, $width);
            }
        }
        return ['title' => $name, 'headers' => $headers, 'rows' => $rows];
    }
}
