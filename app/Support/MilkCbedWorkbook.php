<?php

namespace App\Support;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Reader\Exception as WorkbookException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class MilkCbedWorkbook
{
    private const ROLES = ['milk collector' => 'milk-collectors', 'milk producer' => 'milk-producers'];

    public function preview(string $path): array
    {
        $reader = new Xlsx();
        try {
            $sheet = collect($reader->listWorksheetNames($path))->first(fn ($name) =>
                in_array(strtolower(trim($name)), ['milk cbed 2026', 'cbed_milk'], true));
            if ($sheet === null) {
                throw ValidationException::withMessages(['file' => 'The workbook needs a Milk CBED 2026 or CBED_MILK worksheet.']);
            }
            $reader->setReadDataOnly(true);
            $reader->setLoadSheetsOnly($sheet);
            $book = $reader->load($path);
        } catch (WorkbookException) {
            throw ValidationException::withMessages(['file' => 'The Excel workbook could not be read.']);
        }

        try {
            $rows = SpreadsheetWorksheetReader::rows($book->getSheet(0));
        } finally {
            $book->disconnectWorksheets();
        }
        $headers = array_shift($rows) ?? [];
        foreach ([0 => ['month submitted', 'actual date of collection'], 1 => ['category'], 2 => ['coop/association', 'cooperative name'],
            3 => ['name', 'farmer name'], 15 => ['kilograms'], 16 => ['price'], 21 => ['no. of heads', 'number of cows']] as $column => $labels) {
            if (! in_array(strtolower(trim((string) ($headers[$column] ?? ''))), $labels, true)) {
                throw ValidationException::withMessages(['file' => 'The worksheet headers do not match the expected Milk CBED column layout.']);
            }
        }

        $directory = $this->directory();
        $entries = [];
        foreach ($rows as $index => $row) {
            if (blank($row[1] ?? null) && blank($row[3] ?? null) && blank($row[15] ?? null)) {
                continue;
            }
            $entries[] = $this->prepareRow($row, $index + 2, ...$directory);
        }

        $existing = $this->existingKeys();
        $valuesByKey = [];
        foreach ($entries as $entry) {
            if ($entry['status'] === 'Ready') {
                $valuesByKey[$entry['key']][$this->recordValues($entry['volume'], $entry['price'], $entry['heads'])] = true;
            }
        }
        $seen = [];
        foreach ($entries as &$entry) {
            if ($entry['status'] !== 'Ready') {
                continue;
            }
            $values = $this->recordValues($entry['volume'], $entry['price'], $entry['heads']);
            $importedValues = $existing[$entry['key']] ?? null;
            if ($importedValues !== null && $importedValues !== $values) {
                $entry['status'] = 'Review';
                $entry['note'] = 'An imported record for this source, animal, date and period has different values.';
            } elseif ($importedValues === null && count($valuesByKey[$entry['key']]) > 1) {
                $entry['status'] = 'Review';
                $entry['note'] = 'Rows for this source, animal, date and period have different values.';
            } elseif ($importedValues !== null || isset($seen[$entry['key']])) {
                $entry['status'] = 'Duplicate';
                $entry['note'] = 'This source, animal, date and collection period are already represented.';
            }
            $seen[$entry['key']] = true;
        }
        unset($entry);

        return ['sheet' => $sheet, 'entries' => $entries];
    }

    private function directory(): array
    {
        $farmers = DB::table('farmers')->whereNotNull('cooperative_id')->get(['id', 'cooperative_id', 'first_name', 'middle_name', 'last_name']);
        $farmersByName = collect();
        foreach ($farmers as $farmer) {
            $keys = array_unique([
                MilkProductionRecords::nameKey(implode(' ', [$farmer->first_name, $farmer->middle_name, $farmer->last_name])),
                MilkProductionRecords::nameKey($farmer->first_name.' '.$farmer->last_name),
            ]);
            foreach ($keys as $key) {
                if (str_contains($key, ' ')) {
                    $matches = $farmersByName->get($key, collect());
                    $matches->push($farmer);
                    $farmersByName->put($key, $matches);
                }
            }
        }
        $aliases = collect();
        if (Schema::hasTable('milk_contact_farmer_matches')) {
            $aliases = DB::table('milk_contact_farmer_matches as match')
                ->join('agricultural_contacts as original', 'original.id', '=', 'match.contact_id')
                ->leftJoin('farmers as farmer', 'farmer.id', '=', 'match.farmer_id')
                ->leftJoin('agricultural_contacts as private', fn ($join) => $join->on('private.id', '=', 'match.private_farmer_id')->where('private.role', 'private-farmers'))
                ->where(fn ($query) => $query->whereNotNull('farmer.cooperative_id')->orWhereNotNull('private.id'))
                ->get(['original.name', 'match.original_role', 'farmer.id as farmer_id', 'farmer.cooperative_id', 'private.id as private_farmer_id'])
                ->groupBy('original_role')->map(fn ($matches) => $matches->groupBy(fn ($match) => MilkProductionRecords::nameKey($match->name))
                    ->map(fn ($group) => $group->unique(fn ($match) => [$match->farmer_id, $match->private_farmer_id])));
        }

        return [
            DB::table('cooperatives')->get(['id', 'cooperative_name', 'cooperative_code']),
            $this->contacts(),
            $farmers->groupBy('cooperative_id'), $farmersByName, $aliases,
        ];
    }

    private function prepareRow(
        array $row, int $line, Collection $cooperatives, Collection $contacts, Collection $farmers,
        Collection $farmersByName, Collection $aliases
    ): array
    {
        $company = trim((string) ($row[2] ?? ''));
        $name = trim((string) ($row[3] ?? ''));
        $animal = trim((string) ($row[8] ?? ''));
        $period = trim((string) ($row[11] ?? ''));
        $date = $this->date($row[0] ?? null);
        $volume = $this->amount($row[15] ?? null, 999999.99);
        $price = $this->amount($row[16] ?? null, 99999999.99);
        $volume = $volume === null ? null : round($volume, 2);
        $price = $price === null ? null : round($price, 2);
        $heads = $this->amount($row[21] ?? null, 4294967295);
        $role = self::ROLES[strtolower(trim((string) ($row[1] ?? '')))] ?? null;
        $entry = compact('line', 'company', 'name', 'animal', 'period', 'date', 'volume', 'price', 'heads', 'role')
            + ['status' => 'Review', 'note' => '', 'source' => null, 'cooperative_id' => null, 'farmer_id' => null, 'contact_id' => null,
                'original' => array_intersect_key($row, array_flip([0, 1, 2, 3, 8, 11, 15, 16, 21]))];
        if ($name === '' || mb_strlen($name) > 160 || $date === null || $volume === null || $price === null
            || (($row[21] ?? null) !== null && trim((string) $row[21]) !== '' && ($heads === null || floor($heads) !== $heads))) {
            $entry['note'] = 'Check the farmer name, column A date, kilograms, price, and whole-number cow count.';
            return $entry;
        }

        $companyKey = $this->normalize($company);
        $matches = $companyKey === '' ? collect() : $cooperatives->filter(fn ($coop) =>
            in_array($companyKey, [$this->normalize($coop->cooperative_name), $this->normalize($coop->cooperative_code)], true));
        if ($matches->count() > 1) {
            $entry['note'] = 'More than one cooperative matches column C.';
            return $entry;
        }
        $nameKey = MilkProductionRecords::nameKey($name);
        if ($cooperative = $matches->first()) {
            $entry['source'] = 'cooperative';
            $entry['cooperative_id'] = $cooperative->id;
            $farmerMatches = $farmers->get($cooperative->id, collect())->filter(fn ($farmer) =>
                MilkProductionRecords::nameKey(implode(' ', [$farmer->first_name, $farmer->middle_name, $farmer->last_name])) === $nameKey);
            $entry['farmer_id'] = $farmerMatches->count() === 1 ? $farmerMatches->first()->id : null;
        } else {
            $private = $contacts->get('private-farmers', collect())->get($nameKey, collect());
            if ($private->count() > 1) {
                $entry['note'] = 'More than one private farmer matches column D.';
                return $entry;
            }
            if ($private->isNotEmpty()) {
                $entry['source'] = 'private-farmers';
                $entry['contact_id'] = $private->first()->id;
            } else {
                $matchedAlias = $aliases->get($role, collect())->get($nameKey, collect());
                $matchedFarmers = $farmersByName->get($nameKey, collect());
                if ($matchedAlias->count() > 1 || ($matchedAlias->isEmpty() && $matchedFarmers->count() > 1)) {
                    $entry['note'] = 'More than one farmer matches column D. Confirm the cooperative or farmer name.';
                    return $entry;
                }
                $alias = $matchedAlias->first();
                $matchedFarmer = $alias ?? $matchedFarmers->first();
                if ($alias?->private_farmer_id) {
                    $entry['source'] = 'private-farmers';
                    $entry['contact_id'] = $alias->private_farmer_id;
                } elseif ($matchedFarmer?->cooperative_id) {
                    $entry['source'] = 'cooperative';
                    $entry['cooperative_id'] = $matchedFarmer->cooperative_id;
                    $entry['farmer_id'] = $alias ? $alias->farmer_id : $matchedFarmer->id;
                }
            }
            if ($entry['source'] === null) {
                if ($role === null) {
                    $entry['note'] = 'Column B needs Milk Collector or Milk Producer for an unmatched name.';
                    return $entry;
                }
                $matches = $contacts->get($role, collect())->get($nameKey, collect());
                if ($matches->count() > 1) {
                    $entry['note'] = 'More than one milk contact matches column D.';
                    return $entry;
                }
                $entry['source'] = 'milk-contacts';
                $entry['contact_id'] = $matches->first()?->id;
                $entry['note'] = $entry['contact_id'] ? '' : 'Creates a milk contact on import.';
            }
        }

        $entry['key'] = hash('sha256', json_encode([
            $companyKey, $nameKey, $this->normalize($animal), $date, $this->normalize($period), $this->normalize($row[1] ?? ''),
        ], JSON_THROW_ON_ERROR));
        $entry['status'] = 'Ready';

        return $entry;
    }

    public function import(array $entries, string $workbook, string $sheet): array
    {
        return DB::transaction(function () use ($entries, $workbook, $sheet) {
            $existing = $this->existingKeys();
            $contacts = $this->contacts();
            $imported = $queued = 0;
            foreach ($entries as $entry) {
                if ($entry['status'] === 'Duplicate') {
                    continue;
                }
                $key = $entry['key'] ?? null;
                $values = $this->recordValues($entry['volume'], $entry['price'], $entry['heads']);
                if ($entry['status'] === 'Review') {
                    $queued += $this->queue($entry, $workbook, $sheet);
                    continue;
                }
                if (isset($existing[$key])) {
                    if ($existing[$key] !== $values) {
                        $entry['note'] = 'A matching record was imported with different values after this preview was generated.';
                        $queued += $this->queue($entry, $workbook, $sheet);
                    }
                    continue;
                }
                $this->writeRecord($entry, $contacts);
                $existing[$key] = $values;
                $imported++;
            }

            return compact('imported', 'queued');
        });
    }

    private function queue(array $entry, string $workbook, string $sheet): int
    {
        $identity = json_encode([$sheet, $entry['line'], $entry['original'] ?? $entry], JSON_THROW_ON_ERROR);
        $entry['status'] = 'Review';

        return DB::table('milk_cbed_import_reviews')->insertOrIgnore([
            'review_key' => hash('sha256', $identity), 'record_key' => $entry['key'] ?? null,
            'workbook' => $workbook, 'worksheet' => $sheet, 'source_row' => $entry['line'],
            'entry' => json_encode($entry, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function resolveReview(int $id, ?array $correction, int $userId): bool
    {
        return DB::transaction(function () use ($id, $correction, $userId) {
            $review = DB::table('milk_cbed_import_reviews')->lockForUpdate()->find($id);
            abort_if($review === null, 404);
            if ($review->status !== 'pending') {
                throw ValidationException::withMessages(['review' => 'This row has already been reviewed.']);
            }

            if ($correction === null) {
                $record = $this->matchingRecord($review->record_key);
                if ($record === null) {
                    throw ValidationException::withMessages(['review' => 'Import a corrected row for this record before marking this one as a duplicate.']);
                }
                $status = 'duplicate';
                $recordId = $record->id;
            } else {
                $directory = $this->directory();
                $entry = $this->prepareRow([
                    0 => $correction['date'], 1 => $correction['category'] ?? '', 2 => $correction['company'] ?? '',
                    3 => $correction['name'], 8 => $correction['animal'] ?? '', 11 => $correction['period'] ?? '',
                    15 => $correction['volume'], 16 => $correction['price'], 21 => $correction['heads'] ?? null,
                ], $review->source_row, ...$directory);
                if ($entry['status'] !== 'Ready') {
                    throw ValidationException::withMessages(['review' => $entry['note']]);
                }
                if ($this->matchingRecord($entry['key'])) {
                    throw ValidationException::withMessages(['review' => 'This source, animal, date and period already have an imported record. Correct the identifiers for a distinct record or mark the original row as a duplicate.']);
                }
                $status = 'imported';
                $recordId = $this->writeRecord($entry, $directory[1]);
                $correction = $entry;
            }

            DB::table('milk_cbed_import_reviews')->where('id', $id)->update([
                'status' => $status, 'milk_record_id' => $recordId, 'resolved_by' => $userId, 'resolved_at' => now(),
                'correction' => $correction === null ? null : json_encode($correction, JSON_THROW_ON_ERROR), 'updated_at' => now(),
            ]);

            return $status === 'imported';
        });
    }

    public function matchingRecord(?string $key): ?object
    {
        return $key === null ? null : DB::table('milk_records')->whereRaw('('.$this->keyExpression().') = ?', [$key])
            ->first(['id', 'total_liters', 'number_of_cows', 'price_per_kg']);
    }

    private function writeRecord(array $entry, Collection $contacts): int
    {
        $contactId = $entry['contact_id'];
        if ($entry['source'] === 'milk-contacts' && $contactId === null) {
            $role = $entry['role'];
            $nameKey = MilkProductionRecords::nameKey($entry['name']);
            $matches = $contacts->get($role, collect())->get($nameKey, collect());
            if ($matches->count() > 1) {
                throw ValidationException::withMessages(['file' => 'More than one milk contact now matches this name.']);
            }
            $contactId = $matches->first()?->id ?? DB::table('agricultural_contacts')->insertGetId([
                'role' => $role, 'name' => $entry['name'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($matches->isEmpty()) {
                $roleContacts = $contacts->get($role, collect());
                $roleContacts->put($nameKey, collect([(object) ['id' => $contactId]]));
                $contacts->put($role, $roleContacts);
            }
        }

        return DB::table('milk_records')->insertGetId([
            'cooperative_id' => $entry['cooperative_id'], 'farmer_id' => $entry['farmer_id'], 'farmer_name' => $entry['name'],
            'record_date' => $entry['date'], 'collection_period' => 'AM', 'total_liters' => $entry['volume'],
            'number_of_cows' => $entry['heads'], 'price_per_kg' => $entry['price'], 'milk_traded' => $entry['volume'],
            'source_data' => json_encode([
                'milk_source' => $entry['source'], 'agricultural_contact_id' => $contactId, 'contact_role' => $entry['role'],
                'cooperative_name' => $entry['company'], 'animal_id' => $entry['animal'], 'collection_range' => $entry['period'],
                'milk_import_key' => $entry['key'], 'worksheet_row' => $entry['line'],
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function contacts(): Collection
    {
        return DB::table('agricultural_contacts')->whereIn('role', ['private-farmers', ...array_values(self::ROLES)])
            ->get(['id', 'name', 'role'])->groupBy('role')
            ->map(fn ($group) => $group->groupBy(fn ($contact) => MilkProductionRecords::nameKey($contact->name)));
    }

    private function existingKeys(): array
    {
        $key = $this->keyExpression();

        return DB::table('milk_records')->whereRaw("($key) IS NOT NULL")
            ->select('total_liters', 'price_per_kg', 'number_of_cows')->selectRaw("$key as import_key")->get()
            ->mapWithKeys(fn ($row) => [$row->import_key => $this->recordValues($row->total_liters, $row->price_per_kg, $row->number_of_cows)])->all();
    }

    private function keyExpression(): string
    {
        if (DB::getDriverName() === 'pgsql') {
            return "source_data->>'milk_import_key'";
        }

        return "CASE WHEN JSON_VALID(source_data) THEN JSON_UNQUOTE(JSON_EXTRACT(source_data, '$.milk_import_key')) END";
    }

    private function recordValues(mixed $volume, mixed $price, mixed $heads): string
    {
        return implode('|', [number_format((float) $volume, 2, '.', ''), number_format((float) $price, 2, '.', ''),
            $heads === null ? '' : (string) (int) $heads]);
    }

    private function normalize(mixed $value): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii((string) $value))));
    }

    private function date(mixed $value): ?string
    {
        if (is_numeric($value) && $value >= 20000 && $value <= 80000) {
            return Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }

        foreach (['Y-m-d', 'n/j/Y', 'n/j/y', 'j-M-y', 'j-M-Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, trim((string) $value));
            if ($date && DateTimeImmutable::getLastErrors() === false) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private function amount(mixed $value, float $max): ?float
    {
        $value = str_replace([',', '₱', ' '], '', trim((string) $value));

        return is_numeric($value) && $value >= 0 && $value <= $max ? (float) $value : null;
    }
}
