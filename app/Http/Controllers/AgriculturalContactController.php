<?php

namespace App\Http\Controllers;

use App\Support\InventoryClassification;
use App\Support\MilkProductionRecords;
use App\Support\PrivateFarmerAnalytics;
use App\Support\PrivateFarmerWorkbook;
use App\Support\TablePagination;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AgriculturalContactController extends Controller
{
    public const DIRECTORIES = [
        'private-farmers' => ['Private Farmers', 'Private Farmer'],
        'milk-contacts' => ['Milk Collectors and Producers', 'Milk Contact'],
    ];

    private const MILK_ROLES = ['milk-collectors' => 'Milk Collector', 'milk-producers' => 'Milk Producer'];

    private const INVENTORY_COLUMNS = [
        'farmer/recipient' => 'Farmer',
        'bolus id/rfid' => 'Bolus ID',
        'registry no.' => 'Registry Number',
        'tag no.' => 'Tag No.',
        'sex' => 'Sex',
        'birthday' => 'Birthday',
        'age (mo.)' => 'Age',
        'breed' => 'Breed',
        'status' => 'Classification',
        'sire registry id no.' => 'Sire ID',
        'sire name' => 'Sire Name',
        'dam registry id no.' => 'Dam ID',
        'dam name' => 'Dam Name',
        'birth place' => 'Birthday Place',
        'breeder' => 'Breeder',
        'name of association/coop/institution' => 'Association / Coop / Institution',
        'barangay' => 'Barangay',
        'municipality' => 'Municipality',
        'province' => 'Province',
        'district' => 'District',
        'region' => 'Region',
        'date of acquisition' => 'Date of Acquisition',
        'acquisition cost' => 'Acquisition Cost',
    ];

    private const FARMER_TABS = [
        'inventory' => ['Carabao Inventory', 'carabaos', ['registry_number' => 'Registry Number', 'animal_name' => 'Animal Name', 'sex' => 'Sex', 'breed' => 'Breed', 'status' => 'Status']],
        'mating' => ['Mating', 'mating_records', ['registry_number' => 'Registry Number', 'mating_date' => 'Mating Date', 'mating_type' => 'Method', 'pregnancy_check_date' => 'PD Date', 'pregnancy_result' => 'PD Result']],
        'breeding' => ['Breeding Summary', 'fhpr_records', ['registry_number' => 'Registry Number', 'status_updated' => 'Classification', 'last_ai_date' => 'Last AI Date', 'pregnancy_status' => 'Pregnancy Status']],
        'calves' => ['Calf Drop', 'calves', ['calf_animal_id' => 'Calf ID', 'birth_date' => 'Birth Date', 'sex' => 'Sex', 'birth_outcome' => 'Birth Outcome']],
        'health' => ['Health & Nutrition', 'health_records', ['registry_number' => 'Registry Number', 'monitoring_date' => 'Monitoring Date', 'health_status' => 'Health Status', 'treatment' => 'Treatment']],
        'bcs' => ['Body Condition Score (BCS)', 'bcs_records', ['registry_number' => 'Registry Number', 'record_date' => 'Record Date', 'body_condition_score' => 'Score']],
        'milk' => ['Milk Production', 'milk_records', ['record_date' => 'Record Date', 'farmer_name' => 'Farmer Name', 'total_liters' => 'Total Liters', 'milk_traded' => 'Milk Traded']],
        'meat' => ['Meat Production', 'cooperative_product_records', ['actual_date' => 'Actual Date', 'volume_kg' => 'Volume (kg)', 'price_per_kg' => 'Price per kg', 'value_php' => 'Value (PHP)']],
        'manure' => ['Manure-Based Products', 'cooperative_product_records', ['actual_date' => 'Actual Date', 'volume_kg' => 'Volume (kg)', 'price_per_kg' => 'Price per kg', 'value_php' => 'Value (PHP)']],
        'mtd' => ['Milk Test Day (MTD)', 'mtd_records', ['registry_number' => 'Registry Number', 'test_date' => 'Test Date', 'milk_yield_liters' => 'Milk Yield (L)', 'days_in_milk' => 'Days in Milk']],
        'exits' => ['Nature of Exit', 'nature_of_exits', ['registry_number' => 'Registry Number', 'exit_date' => 'Exit Date', 'nature_of_exit' => 'Nature of Exit', 'reason_of_exit' => 'Reason']],
    ];

    public function index(Request $request, string $role)
    {
        $directory = self::DIRECTORIES[$role];
        $milkRoles = $role === 'milk-contacts' ? self::MILK_ROLES : [];
        $selectedRole = $request->string('contact_role')->toString();
        if (! isset($milkRoles[$selectedRole])) {
            $selectedRole = '';
        }
        $search = trim($request->string('q')->toString());
        $roles = $milkRoles ? ($selectedRole ? [$selectedRole] : array_keys($milkRoles)) : [$role];
        $directoryQuery = DB::table('agricultural_contacts')->whereIn('role', $roles);
        $filterOptions = [];
        $filters = [];
        $filterFields = $milkRoles ? ['municipality', 'province'] : ['herd_code', 'barangay', 'municipality', 'province'];
        $optionQuery = DB::table('agricultural_contacts')->whereIn('role', $milkRoles ? array_keys($milkRoles) : [$role]);
        foreach ($filterFields as $field) {
            $filterOptions[$field] = (clone $optionQuery)->whereNotNull($field)->where($field, '!=', '')
                ->distinct()->orderBy($field)->pluck($field);
            $filters[$field] = trim($request->string($field)->toString());
        }
        $sortColumns = $milkRoles
            ? ['name' => 'Name', 'role' => 'Role']
            : ['name' => 'Farmer Name', 'herd_code' => 'Herd Code', 'barangay' => 'Barangay'];
        $sortColumns += ['municipality' => 'Municipality', 'province' => 'Province', 'phone' => 'Phone Number'];
        $requestedSort = $request->string('sort')->toString();
        $sort = isset($sortColumns[$requestedSort]) ? $requestedSort : 'name';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';
        $filtered = clone $directoryQuery;
        foreach (array_filter($filters, fn ($value) => $value !== '') as $field => $value) {
            $filtered->where($field, $value);
        }
        $filtered->when($search !== '', function ($query) use ($search, $role) {
                $pattern = '%'.$search.'%';
                $query->where(fn ($matches) => $matches->whereLike('name', $pattern)
                    ->orWhereLike('municipality', $pattern)->orWhereLike('province', $pattern)->orWhereLike('phone', $pattern)
                    ->when($role === 'private-farmers', fn ($private) => $private
                        ->orWhereLike('herd_code', $pattern)->orWhereLike('barangay', $pattern)));
            });
        $filtered->orderBy($sort, $direction)->orderBy('id');
        if ($request->routeIs('ui.private-farmers.print-table')) {
            $farmers = $filtered->get(['id', 'name', 'herd_code']);
            $breedingTotals = array_map(fn ($groups) => array_map('count', $groups), $this->privateFarmerBreedingGroups($farmers));

            return view('private-farmers-table-print', compact('farmers', 'breedingTotals'));
        }

        $contacts = $filtered->paginate(TablePagination::size($request))
            ->withQueryString()->fragment($milkRoles ? 'milk-contact-records' : 'private-farmer-records');
        $breedingTotals = $role === 'private-farmers'
            ? array_map(fn ($groups) => array_map('count', $groups), $this->privateFarmerBreedingGroups($contacts->getCollection()))
            : [];

        return view('agricultural-contacts', compact(
            'directory', 'contacts', 'role', 'search', 'milkRoles', 'selectedRole', 'filters', 'filterOptions', 'sort', 'direction', 'sortColumns', 'breedingTotals'
        ));
    }

    private function privateFarmerBreedingGroups(\Illuminate\Support\Collection $contacts): array
    {
        $herdCodes = $contacts->pluck('herd_code', 'id')->map(fn ($code) => trim((string) $code));
        $workbooks = DB::table('private_farmer_workbooks')->whereIn('contact_id', $herdCodes->keys())
            ->whereIn('tab', ['inventory', 'breeding'])->get(['contact_id', 'tab', 'sheets'])
            ->groupBy('contact_id')->map(fn ($rows) => $rows->pluck('sheets', 'tab'));
        $linkedHerdCodes = $herdCodes->filter(fn ($code, $id) => $code !== '' && ! $workbooks->get($id)?->has('inventory'));
        $linkedAnimals = $linkedHerdCodes->isEmpty() ? collect() : InventoryClassification::breedingInventoryQuery()
            ->join('cooperatives as herd', 'herd.id', '=', 'animal.cooperative_id')
            ->whereIn('herd.cooperative_code', $linkedHerdCodes)
            ->addSelect('herd.cooperative_code', 'animal.registry_number', 'animal.animal_id', 'animal.tag_number',
                'animal.bolus_id', 'animal.animal_name', 'animal.breed', 'animal.birth_date')->get()
            ->groupBy(fn ($animal) => mb_strtolower($animal->cooperative_code));

        return $herdCodes->map(function ($herdCode, $contactId) use ($workbooks, $linkedAnimals) {
            $sheets = $workbooks->get($contactId);
            $animals = $sheets?->has('inventory')
                ? PrivateFarmerAnalytics::workbookAnimals($sheets['inventory'], $sheets->get('breeding'))
                : $linkedAnimals->get(mb_strtolower($herdCode), []);

            return PrivateFarmerAnalytics::breedingGroups($animals);
        })->all();
    }

    public function printPrivateFarmerSummary(int $contact)
    {
        $farmer = DB::table('agricultural_contacts')->where('role', 'private-farmers')->find($contact);
        abort_if($farmer === null, 404);

        $groups = $this->privateFarmerBreedingGroups(collect([$farmer]))[$contact];
        $totals = array_map('count', $groups);

        return view('private-farmer-print', compact('farmer', 'totals', 'groups'));
    }

    public function privateFarmerProfile(Request $request, int $contact)
    {
        $farmer = DB::table('agricultural_contacts')->where('role', 'private-farmers')->find($contact);
        abort_if($farmer === null, 404);

        $tabs = self::FARMER_TABS;
        $tab = $request->string('tab', 'inventory')->toString();
        $milkView = $request->query('milk_view');
        $legacyMilkWorksheet = $milkView === null && $request->hasAny(['sheet', 'mode', 'record', 'revision', 'column', 'q', 'sort']);
        $databaseMilk = $tab === 'milk' && $milkView !== 'workbook' && ! $legacyMilkWorksheet;
        if ($tab === 'dashboard' || $databaseMilk) {
            $milkQuery = MilkProductionRecords::forPrivateFarmer($farmer);
            $milkTotals = $milkQuery === null ? null : (clone $milkQuery)->selectRaw(
                'COUNT(*) as records, COALESCE(SUM(record.total_liters), 0) as production, COALESCE(SUM(record.milk_traded), 0) as traded, '
                .MilkProductionRecords::TOTAL_VALUE.' as total_value'
            )->first();
            $hasWorkbook = DB::table('private_farmer_workbooks')->where('contact_id', $contact)->exists();
        }
        if ($tab === 'dashboard') {
            $breedingTotals = array_map('count', $this->privateFarmerBreedingGroups(collect([$farmer]))[$contact]);
            $productionYear = $request->integer('year', 2026);
            abort_if($productionYear < 1900 || $productionYear > 2100, 422, 'Enter a valid production year.');
            $monthlyMilkProduction = [];
            foreach (range(1, 12) as $month) {
                $start = sprintf('%04d-%02d-01', $productionYear, $month);
                $monthlyMilkProduction[\Illuminate\Support\Carbon::createFromDate($productionYear, $month, 1)->format('F')] = $milkQuery === null
                    ? 0
                    : (float) (clone $milkQuery)->whereBetween('record.record_date', [$start, \Illuminate\Support\Carbon::parse($start)->endOfMonth()->toDateString()])->sum('record.total_liters');
            }
            return view('private-farmer-profile', compact('farmer', 'tabs', 'tab', 'hasWorkbook', 'breedingTotals', 'milkTotals', 'productionYear', 'monthlyMilkProduction'));
        }
        if ($databaseMilk) {
            $size = TablePagination::size($request);
            $records = $milkQuery === null ? new LengthAwarePaginator([], 0, $size) : $milkQuery
                ->leftJoin('cooperatives as herd', 'herd.id', '=', 'record.cooperative_id')
                ->orderByDesc('record.record_date')->orderByDesc('record.id')->paginate($size, [
                    'record.record_date', 'record.collection_period', 'record.total_liters', 'record.number_of_cows',
                    'record.price_per_kg', 'record.milk_traded', 'record.source_data', 'herd.cooperative_name',
                ])->withQueryString()->fragment('private-milk-records');

            return view('private-farmer-profile', compact('farmer', 'tabs', 'tab', 'hasWorkbook', 'databaseMilk', 'records', 'milkTotals'));
        }

        abort_unless(isset($tabs[$tab]), 404);
        [$tabTitle, $table, $columns] = $tabs[$tab];
        $snapshot = DB::table('private_farmer_workbooks')->where('contact_id', $contact)->where('tab', $tab)->value('sheets');
        $sheets = PrivateFarmerWorkbook::sheetsForTab($tab, $snapshot);
        $sheetIndex = $request->integer('sheet');
        $sheetIndex = isset($sheets[$sheetIndex]) ? $sheetIndex : 0;
        $sheet = $sheets[$sheetIndex] ?? null;
        $analytics = \App\Support\PrivateFarmerAnalytics::forSheet($tab, $sheet);
        $hasWorkbook = $snapshot !== null;
        $search = trim($request->string('q')->toString());
        $searchColumn = $sheet !== null ? $request->integer('column', -1) : $request->string('column', '-1')->toString();
        $sort = $request->string('sort')->toString();
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';
        $mode = $request->string('mode')->toString();
        $selectedIndex = $request->integer('record', -1);
        $revision = $snapshot !== null ? hash('sha256', $snapshot) : null;
        $selectedRow = null;
        if (in_array($mode, ['view', 'edit', 'delete'], true)) {
            abort_if($revision === null || ! hash_equals($revision, $request->string('revision')->toString()),
                409, 'The worksheet changed. Open the record again from the profile table.');
            $selectedRow = $sheet['rows'][$selectedIndex] ?? null;
            abort_if($selectedRow === null, 404);
        }
        if ($sheet !== null) {
            $columns = $sheet['headers'];
            if ($tab === 'inventory') {
                $headerPositions = array_flip(array_map(fn ($label) => mb_strtolower(trim((string) $label)), $columns));
                $inventoryColumns = [];
                foreach (self::INVENTORY_COLUMNS as $source => $label) {
                    if (isset($headerPositions[$source])) {
                        $inventoryColumns[$headerPositions[$source]] = $label;
                    }
                }
                if (count($inventoryColumns) > 1) {
                    $columns = $inventoryColumns;
                }
            }
            $rows = collect($sheet['rows']);
            if ($search !== '') {
                $rows = $rows->filter(fn ($row) => isset($columns[$searchColumn])
                    ? mb_stripos((string) ($row[$searchColumn] ?? ''), $search) !== false
                    : collect($row)->contains(fn ($value) => mb_stripos((string) $value, $search) !== false));
            }
            if (isset($columns[$sort]) && filled($columns[$sort])) {
                $rows = $rows->sort(function ($left, $right) use ($sort, $direction) {
                    $a = $left[$sort] ?? null;
                    $b = $right[$sort] ?? null;
                    if (blank($a) || blank($b)) {
                        return (int) blank($a) <=> (int) blank($b);
                    }
                    $order = is_numeric($a) && is_numeric($b) ? $a <=> $b : strnatcasecmp((string) $a, (string) $b);

                    return $direction === 'desc' ? -$order : $order;
                });
            } else {
                $sort = '';
            }
            $size = TablePagination::size($request);
            $page = min(max(1, LengthAwarePaginator::resolveCurrentPage()), max(1, (int) ceil($rows->count() / $size)));
            $records = (new LengthAwarePaginator(
                $rows->forPage($page, $size), $rows->count(), $size, $page,
                ['path' => $request->url()]
            ))->appends($request->except(['mode', 'record', 'revision']))->fragment('private-worksheet');

            return view('private-farmer-profile', compact('farmer', 'tabs', 'tab', 'tabTitle', 'columns', 'records', 'sheets', 'sheet', 'hasWorkbook',
                'search', 'searchColumn', 'mode', 'selectedIndex', 'selectedRow', 'revision', 'analytics', 'sort', 'direction', 'sheetIndex'));
        }
        if ($tab === 'milk') {
            $records = new LengthAwarePaginator([], 0, TablePagination::size($request));

            return view('private-farmer-profile', compact('farmer', 'tabs', 'tab', 'tabTitle', 'columns', 'records', 'sheets', 'sheet', 'hasWorkbook',
                'search', 'searchColumn', 'mode', 'selectedIndex', 'selectedRow', 'revision', 'analytics', 'sort', 'direction', 'sheetIndex'));
        }

        $herdCode = trim((string) $farmer->herd_code);
        $herdIds = $herdCode === '' ? collect() : DB::table('cooperatives')->where('cooperative_code', $herdCode)->pluck('id');
        $animals = DB::table('carabaos')->whereIn('cooperative_id', $herdIds)->select('id');
        $query = DB::table($table);
        if ($tab === 'calves') {
            $query->whereIn('dam_id', $animals);
        } elseif (in_array($tab, ['inventory', 'meat', 'manure'], true)) {
            $query->whereIn('cooperative_id', $herdIds);
            if ($tab !== 'inventory') {
                $query->where('product_type', $tab);
            }
        } else {
            $query->where(fn ($records) => $records->whereIn('carabao_id', $animals)
                ->orWhere(fn ($unlinked) => $unlinked->whereNull('carabao_id')->whereIn('cooperative_id', $herdIds)));
        }
        if ($search !== '') {
            $searchFields = isset($columns[$searchColumn]) ? [$searchColumn] : array_keys($columns);
            $query->where(function ($matches) use ($searchFields, $search) {
                foreach ($searchFields as $field) {
                    $matches->orWhereLike($field, '%'.$search.'%');
                }
            });
        }
        if (isset($columns[$sort])) {
            $query->orderBy($sort, $direction);
        } else {
            $sort = '';
        }
        $records = $query->orderByDesc('id')->paginate(TablePagination::size($request), array_keys($columns))
            ->withQueryString()->fragment('private-worksheet');

        return view('private-farmer-profile', compact('farmer', 'tabs', 'tab', 'tabTitle', 'columns', 'records', 'sheets', 'sheet', 'hasWorkbook',
            'search', 'searchColumn', 'mode', 'selectedIndex', 'selectedRow', 'revision', 'analytics', 'sort', 'direction', 'sheetIndex'));
    }

    public function importPrivateFarmerWorkbook(Request $request, int $contact, PrivateFarmerWorkbook $importer)
    {
        $farmer = DB::table('agricultural_contacts')->where('role', 'private-farmers')->find($contact);
        abort_if($farmer === null, 404);
        $request->validate(['file' => ['required', 'file', 'extensions:xlsx,xlsm', 'max:51200']]);
        try {
            $totals = $importer->import($farmer, $request->file('file')->getRealPath());
        } catch (\PhpOffice\PhpSpreadsheet\Reader\Exception) {
            throw \Illuminate\Validation\ValidationException::withMessages(['file' => 'The workbook could not be read.']);
        }

        return redirect()->route('ui.private-farmers.profile', $contact)
            ->with('success', number_format(array_sum($totals)).' worksheet rows imported.');
    }

    public function storePrivateFarmerRecord(Request $request, int $contact, string $tab)
    {
        abort_unless(isset(self::FARMER_TABS[$tab]), 404);
        $operation = match ($request->method()) {
            'PATCH' => 'edit', 'DELETE' => 'delete', default => 'add',
        };
        $existingRecord = in_array($operation, ['edit', 'delete'], true);
        $data = $request->validateWithBag('privateRecord', [
            'sheet_title' => ['required', 'string', \Illuminate\Validation\Rule::in(PrivateFarmerWorkbook::sheetNames($tab))],
            'record' => [$existingRecord ? 'required' : 'nullable', 'integer', 'min:0'],
            'revision' => [$existingRecord ? 'required' : 'nullable', 'string', 'size:64'],
            'values' => [in_array($operation, ['add', 'edit'], true) ? 'required' : 'nullable', 'array'],
            'values.*' => ['nullable', 'string', 'max:1000'],
        ]);
        $sheetIndex = DB::transaction(function () use ($contact, $tab, $data, $operation, $existingRecord) {
            $farmer = DB::table('agricultural_contacts')->where('role', 'private-farmers')->where('id', $contact)->lockForUpdate()->first();
            abort_if($farmer === null, 404);
            $key = ['contact_id' => $contact, 'tab' => $tab];
            $snapshot = DB::table('private_farmer_workbooks')->where($key)->value('sheets');
            if ($existingRecord) {
                abort_if($snapshot === null || ! hash_equals(hash('sha256', $snapshot), $data['revision']),
                    409, 'The worksheet changed. Reload the profile and try again.');
            }
            $sheets = PrivateFarmerWorkbook::sheetsForTab($tab, $snapshot);
            if ($sheets === []) {
                $sheets[] = ['title' => PrivateFarmerWorkbook::sheetNames($tab)[0], 'headers' => array_values(self::FARMER_TABS[$tab][2]), 'rows' => []];
            }
            $index = array_search($data['sheet_title'], array_column($sheets, 'title'), true);
            abort_if($index === false, 409, 'The worksheet changed. Reload the profile and try again.');
            $rows = &$sheets[$index]['rows'];
            $offset = $data['record'] ?? null;
            abort_if($existingRecord && ! isset($rows[$offset]), 404);
            if ($operation === 'delete') {
                array_splice($rows, $offset, 1);
            } else {
                $row = [];
                foreach ($sheets[$index]['headers'] as $column => $header) {
                    $value = trim((string) ($data['values'][$column] ?? ''));
                    $previous = $rows[$offset][$column] ?? null;
                    $row[] = trim((string) $header) === '' || ($operation === 'edit' && (string) $previous === $value)
                        ? $previous : ($value === '' ? null : $value);
                }
                if (array_filter($row, fn ($value) => $value !== null) === []) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['values' => 'Enter at least one worksheet field.'])->errorBag('privateRecord');
                }
                if ($operation === 'edit') {
                    $rows[$offset] = $row;
                } else {
                    array_unshift($rows, $row);
                }
            }
            DB::table('private_farmer_workbooks')->updateOrInsert($key, ['sheets' => json_encode($sheets, JSON_THROW_ON_ERROR)]);

            return $index;
        });

        $profile = ['contact' => $contact, 'tab' => $tab, 'sheet' => $sheetIndex] + ($tab === 'milk' ? ['milk_view' => 'workbook'] : []);

        return redirect()->route('ui.private-farmers.profile', $profile)
            ->with('success', match ($operation) {
                'edit' => 'Record updated.', 'delete' => 'Record deleted.', default => 'Record added.',
            });
    }

    public function exportPrivateFarmerWorkbook(int $contact)
    {
        $farmer = DB::table('agricultural_contacts')->where('role', 'private-farmers')->find($contact);
        abort_if($farmer === null, 404);
        $snapshots = DB::table('private_farmer_workbooks')->where('contact_id', $contact)->pluck('sheets', 'tab');
        $sheets = [];
        foreach (array_keys(self::FARMER_TABS) as $key) {
            array_push($sheets, ...PrivateFarmerWorkbook::sheetsForTab($key, $snapshots[$key] ?? null));
        }
        abort_if($sheets === [], 404);

        return response()->streamDownload(function () use ($sheets) {
            $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
            $book->removeSheetByIndex(0);
            try {
                foreach ($sheets as $data) {
                        $sheet = $book->createSheet()->setTitle($data['title']);
                        foreach ([$data['headers'], ...$data['rows']] as $row => $values) {
                            foreach ($values as $column => $value) {
                                if ($value !== null && $value !== '') {
                                    $sheet->setCellValueExplicit([$column + 1, $row + 1], $value, is_numeric($value) && ! is_string($value)
                                        ? \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC
                                        : \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                                }
                            }
                        }
                        $sheet->freezePane('A2');
                        $sheet->getStyle('1:1')->getFont()->setBold(true);
                }
                $book->setActiveSheetIndex(0);
                (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, 'private-herd-'.\Illuminate\Support\Str::slug($farmer->herd_code).'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function store(Request $request, string $role)
    {
        $rules = [
            'name' => ['required', 'string', 'max:160'],
            'municipality' => ['nullable', 'string', 'max:120'],
            'province' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
        ];
        if ($role === 'milk-contacts') {
            $rules['contact_role'] = ['required', \Illuminate\Validation\Rule::in(array_keys(self::MILK_ROLES))];
        }
        if ($role === 'private-farmers') {
            $rules['herd_code'] = ['nullable', 'string', 'max:60'];
            $rules['barangay'] = ['nullable', 'string', 'max:120'];
        }
        $contact = $request->validateWithBag('contactEntry', $rules);
        $contactRole = $contact['contact_role'] ?? $role;
        unset($contact['contact_role']);

        DB::table('agricultural_contacts')->insert([
            ...$contact, 'role' => $contactRole, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return redirect()->route('ui.'.$role)->with('success', (self::MILK_ROLES[$contactRole] ?? self::DIRECTORIES[$role][1]).' added.');
    }
}
