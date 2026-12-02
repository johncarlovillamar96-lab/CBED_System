<?php

namespace App\Http\Controllers;

use App\Support\FarmerDuplicateReview;
use App\Support\FarmerImportAddress;
use App\Support\ImportAcquisition;
use App\Support\SpreadsheetWorksheetReader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class FarmerSpreadsheetController extends Controller
{
    public function template()
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Farmers');
        $sheet->fromArray([
            'First Name', 'Middle Name', 'Last Name', 'Birthday', 'Sex', 'Cell Number',
            'Civil Status', 'Occupation', 'Position', 'Spouse Name', 'Spouse Occupation',
            ...array_map('ucfirst', array_keys(FarmerImportAddress::HEADERS)),
            'Acquisition Date', 'Acquisition Cost',
        ]);
        $sheet->getStyle('A1:R1')->getFont()->setBold(true);

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, 'farmers-template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function import(Request $request, FarmerDuplicateReview $duplicates)
    {
        $validated = $request->validate([
            'cooperative_id' => ['required', 'integer', 'exists:cooperatives,id'],
            'file' => ['required', 'file', 'mimes:xlsx,xls,xlsm', 'max:20480'],
            'duplicate_confirmation' => ['nullable', 'string', 'size:64'],
            'duplicate_action' => ['nullable', 'in:skip'],
        ]);

        abort_unless(
            Schema::hasColumns('farmers', ['cooperative_sequence', 'cooperative_id', ...array_keys(FarmerImportAddress::HEADERS), ...ImportAcquisition::FIELDS]),
            422,
            'Run the latest database migrations before importing farmers.'
        );

        $book = IOFactory::load($request->file('file')->getRealPath());
        $inventorySheet = $book->getSheetByName('BD_ALL');
        $sheet = $inventorySheet ?? $book->getActiveSheet();
        $rows = $inventorySheet ? SpreadsheetWorksheetReader::rows($sheet) : $sheet->toArray(null, true, true, false);
        [$headerIndex, $headers] = $this->findHeaderRow($rows);
        abort_if($headerIndex === null, 422, 'Could not find farmer name headers. Use Farmer Name, or separate first_name and last_name columns.');

        $records = [];
        foreach (array_slice($rows, $headerIndex + 1, null, true) as $index => $values) {
            $get = fn (array $keys) => $this->firstValue($values, $headers, $keys);
            $fullName = $get(['farmer name', 'name of farmer', 'farmer recipient', 'name']);
            $first = $get(['first name', 'firstname']);
            $middle = $get(['middle name', 'middlename']);
            $last = $get(['last name', 'lastname', 'surname']);

            if ($fullName === '' && $first === '' && $last === '') continue;
            if ($first === '' && $last === '' && $fullName !== '') {
                [$first, $middle, $last] = $this->splitName($fullName);
            }
            if ($first === '' && $last === '') continue;

            $records[] = [
                'first_name' => $first,
                'middle_name' => $middle ?: null,
                'last_name' => $last,
                'birthday' => $inventorySheet ? null : $this->date($get(['birthday', 'birth date', 'date of birth'])),
                'sex' => $inventorySheet ? null : ($get(['sex', 'gender']) ?: null),
                'cell_number' => $get(['cell number', 'contact number', 'phone', 'mobile']) ?: null,
                'civil_status' => $get(['civil status']) ?: null,
                'occupation' => $get(['occupation']) ?: null,
                'position' => $get(['position']) ?: null,
                'spouse_name' => $get(['spouse name']) ?: null,
                'spouse_occupation' => $get(['spouse occupation']) ?: null,
                '_review_row' => $index + 1,
                '_sort_name' => trim($last.' '.$first.' '.$middle),
                ...FarmerImportAddress::fromHeaders($get),
                'acquisition_date' => $this->date($get(ImportAcquisition::DATE_HEADERS)),
                'acquisition_cost' => ImportAcquisition::cost($get(ImportAcquisition::COST_HEADERS)),
            ];
        }

        abort_if(! count($records), 422, 'No farmer names were found in the selected workbook.');
        usort($records, fn ($a, $b) => strnatcasecmp($this->normalize($a['_sort_name']), $this->normalize($b['_sort_name'])));

        $book->disconnectWorksheets();
        $cooperativeId = (int) $validated['cooperative_id'];
        $records = array_map(fn ($record) => [...$record, 'cooperative_id' => $cooperativeId], $records);
        [$notices, $firstCode, $lastCode, $skipped] = DB::transaction(function () use ($records, $cooperativeId, $duplicates, $validated) {
            DB::table('cooperatives')->where('id', $cooperativeId)->lockForUpdate()->first();
            $review = $duplicates->check($records, $validated['duplicate_confirmation'] ?? null);
            $skippedRows = ($validated['duplicate_action'] ?? null) === 'skip' ? array_flip($review['flagged_rows']) : [];
            $sequence = (int) DB::table('farmers')->where('cooperative_id', $cooperativeId)->max('cooperative_sequence');
            $firstCode = $lastCode = null;
            foreach ($records as $record) {
                if (isset($skippedRows[$record['_review_row']])) {
                    continue;
                }
                unset($record['_review_row'], $record['_sort_name']);
                do {
                    $sequence++;
                    $code = $cooperativeId.'-'.$sequence;
                } while (DB::table('farmers')->where('farmer_code', $code)->exists());
                DB::table('farmers')->insert($record + [
                    'cooperative_sequence' => $sequence,
                    'farmer_code' => $code,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $firstCode ??= $code;
                $lastCode = $code;
            }

            $notices = array_values(array_filter($review['notices'], fn ($entry) =>
                ! isset($skippedRows[$entry['incoming']['row']]) && ! isset($skippedRows[$entry['match']['row']])
            ));

            return [$notices, $firstCode, $lastCode, count($skippedRows)];
        }, 3);

        $created = count($records) - $skipped;
        $request->attributes->set('activity_import_totals', ['successful' => $created, 'skipped' => $skipped]);
        $message = "Imported {$created} farmer(s).";
        if ($skipped) $message .= " Skipped {$skipped} flagged row(s).";
        if ($firstCode) {
            $message .= ' New Farmer IDs: '.$firstCode.($lastCode !== $firstCode ? " to {$lastCode}" : '').'.';
        }

        return response()->json([
            'success' => true, 'count' => $created, 'skipped' => $skipped, 'updated' => 0,
            'message' => $message, 'duplicate_notices' => $notices,
        ]);
    }


    private function findHeaderRow(array $rows): array
    {
        foreach (array_slice($rows, 0, 10, true) as $index => $values) {
            $headers = [];
            foreach ($values as $column => $value) {
                $header = $this->normalizeHeader((string) $value);
                if ($header !== '') $headers[$header] = $column;
            }
            $hasFullName = isset($headers['farmer name']) || isset($headers['name of farmer']) || isset($headers['farmer recipient']) || isset($headers['name']);
            $hasParts = (isset($headers['first name']) || isset($headers['firstname'])) && (isset($headers['last name']) || isset($headers['lastname']) || isset($headers['surname']));
            if ($hasFullName || $hasParts) return [$index, $headers];
        }
        return [null, []];
    }

    private function firstValue(array $values, array $headers, array $keys): string
    {
        foreach ($keys as $key) {
            $normalized = $this->normalizeHeader($key);
            if (isset($headers[$normalized])) return trim((string) ($values[$headers[$normalized]] ?? ''));
        }
        return '';
    }

    private function splitName(string $name): array
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        if (str_contains($name, ',')) {
            [$last, $given] = array_map('trim', explode(',', $name, 2));
            $parts = preg_split('/\s+/', $given, -1, PREG_SPLIT_NO_EMPTY);
            return [$parts[0] ?? '', isset($parts[1]) ? implode(' ', array_slice($parts, 1)) : '', $last];
        }
        $parts = preg_split('/\s+/', $name, -1, PREG_SPLIT_NO_EMPTY);
        if (count($parts) === 1) return ['', '', $parts[0]];
        return [$parts[0], count($parts) > 2 ? implode(' ', array_slice($parts, 1, -1)) : '', $parts[count($parts) - 1]];
    }

    private function normalizeHeader(string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower(trim($value)))));
    }

    private function normalize(string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower(trim($value)))));
    }

    private function date(string $value): ?string
    {
        if ($value === '') return null;
        if (is_numeric($value)) return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
        try { return \Illuminate\Support\Carbon::parse($value)->format('Y-m-d'); } catch (\Throwable) { return null; }
    }
}
