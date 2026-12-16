<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use App\Support\AnimalClassification;
use App\Support\AnimalExitRecord;
use App\Support\CalfBreedSeries;
use App\Support\CalfInventoryDetails;
use App\Support\CalfRegistryId;
use App\Support\CooperativeReportingCounts;
use App\Support\HealthWorksheetMapping;
use App\Support\InventoryBolusApplication;
use App\Support\MatingCalfReports;
use App\Support\MatingSave;
use App\Support\OverdueCalfNotifications;
use App\Support\TablePagination;
use App\Support\TransactionActivity;

class MonitoringReportController extends Controller
{
    private const SPECIFICATIONS = [
        'calf_monitoring' => 'Calf Drop',
        'breeding' => 'Mating',
        'health_nutrition' => 'Health & Nutrition',
        'nature_of_exit' => 'Nature of Exit',
        'dry_off' => 'MTD',
    ];

    public function activityLogs(Request $request)
    {
        $specifications = self::SPECIFICATIONS + ['other_services' => 'Other Services'];
        $filters = $request->validate([
            'cooperative_id' => ['nullable', 'integer', 'min:1'],
            'report_search' => ['nullable', 'string', 'max:255'],
            'report_specification' => ['nullable', 'in:'.implode(',', array_keys($specifications))],
            'report_availability' => ['nullable', 'in:available,unavailable'],
            'report_status' => ['nullable', 'in:completed,pending,unavailable'],
            'visit_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $cooperatives = DB::table('cooperatives')->orderBy('cooperative_name')->get(['id', 'cooperative_name']);
        $query = DB::table('monitoring_reports as report')->leftJoin('users as creator', 'creator.id', '=', 'report.created_by')
            ->select('report.*', 'creator.name as created_by_name');

        $query->when($filters['cooperative_id'] ?? null, fn ($reports, $id) => $reports->where('report.cooperative_id', $id))
            ->when($filters['visit_date'] ?? null, fn ($reports, $date) => $reports->where('report.report_date', $date));
        $term = trim($filters['report_search'] ?? '');
        if ($term !== '') {
            $query->where(fn ($matching) => $matching->whereLike('report.cooperative_name', '%'.$term.'%')
                ->orWhereLike('creator.name', '%'.$term.'%'));
        }

        $detailQuery = fn ($details) => $details->selectRaw('1')->from('monitoring_report_details as detail')
            ->whereColumn('detail.monitoring_report_id', 'report.id');
        if (isset($filters['report_specification'])) {
            $specification = $filters['report_specification'];
            $query->whereExists(fn ($details) => $detailQuery($details)->where(fn ($matching) =>
                $matching->where('detail.monitoring_specification', $specification)
                    ->orWhereJsonContainsKey('detail.monitoring_data->_additional_services->'.$specification)));
        }
        foreach (['report_availability' => 'availability_status', 'report_status' => 'monitoring_status'] as $filter => $column) {
            if (isset($filters[$filter])) {
                $query->whereExists(fn ($details) => $detailQuery($details)->where('detail.'.$column, $filters[$filter]));
            }
        }

        $reports = $query->orderByDesc('report.report_date')->orderByDesc('report.id')
            ->paginate(TablePagination::size($request))->withQueryString();
        $details = DB::table('monitoring_report_details')->whereIn('monitoring_report_id', $reports->pluck('id'))
            ->get(['monitoring_report_id', 'availability_status', 'monitoring_specification', 'monitoring_data'])
            ->groupBy('monitoring_report_id');
        $reports->through(function ($report) use ($details, $specifications) {
            $rows = $details->get($report->id)?->map(fn ($row) => [
                'availability_status' => $row->availability_status,
                'monitoring_specification' => $row->monitoring_specification,
                'monitoring_data' => json_decode((string) $row->monitoring_data, true) ?: [],
            ]) ?? collect(json_decode((string) $report->report_data, true)['rows'] ?? []);
            $report->animal_count = $rows->count();
            $report->unavailable_count = $rows->where('availability_status', 'unavailable')->count();
            $report->service_labels = $rows->flatMap(fn ($row) => [
                $row['monitoring_specification'] ?? null,
                ...array_keys($row['monitoring_data']['_additional_services'] ?? []),
            ])->filter()->unique()->map(fn ($key) => $specifications[$key] ?? $key)->values();

            return $report;
        });

        return view('activity-logs', compact('reports', 'cooperatives', 'specifications', 'filters'));
    }

    public function bcsScores()
    {
        return response()->json($this->bcsScoreOptions());
    }

    private function bcsScoreOptions(): array
    {
        return DB::table('bcs_records')->whereNotNull('body_condition_score')
            ->distinct()->orderBy('body_condition_score')->pluck('body_condition_score')
            ->map(fn ($score) => number_format((float) $score, 2, '.', ''))->values()->all();
    }

    public function matingPage()
    {
        $diagnoses = DB::table('monitoring_report_details as detail')
            ->join('monitoring_reports as report', 'report.id', '=', 'detail.monitoring_report_id')
            ->join('carabaos as dam', 'dam.id', '=', 'detail.carabao_id')
            ->whereLike('detail.monitoring_data', '%"pd_only"%')
            ->get(['detail.id', 'detail.carabao_id', 'dam.farmer_id', 'dam.animal_id', 'detail.monitoring_specification', 'detail.monitoring_data', 'detail.registry_number',
                'detail.animal_database_id', 'detail.farmer_name', 'report.cooperative_id', 'report.cooperative_name', 'report.report_date'])
            ->map(function ($detail) {
                $data = json_decode((string) $detail->monitoring_data, true) ?: [];
                $diagnosis = $detail->monitoring_specification === 'breeding'
                    ? $data
                    : ($data['_additional_services']['breeding']['data'] ?? []);
                if (! ($diagnosis['pd_only'] ?? false) || empty($diagnosis['pd_date'])) {
                    return null;
                }

                return [
                    'id' => 'pd-' . $detail->id,
                    'carabao_id' => (string) $detail->carabao_id,
                    'farmer_id' => (string) $detail->farmer_id,
                    'animal_registry_id' => $detail->animal_id,
                    'pd_only' => true,
                    'semen_id' => $diagnosis['semen_id'] ?? 'Unknown',
                    'mating_type' => $diagnosis['method'] ?? null,
                    'heat_status' => $diagnosis['estrus_type'] ?? null,
                    'cooperative_id' => $detail->cooperative_id,
                    'animal_id' => $detail->registry_number ?: $detail->animal_database_id,
                    'farmer' => $detail->farmer_name,
                    'cooperative' => $detail->cooperative_name,
                    'monitoring_date' => $detail->report_date,
                    'pd_date' => $diagnosis['pd_date'],
                    'pd_result' => match ($diagnosis['pregnancy_status'] ?? null) {
                        'Pregnant' => 'Positive',
                        'Not Pregnant' => 'Negative',
                        'Under Observation' => 'Under Observation',
                        default => 'Inconclusive',
                    },
                    'pregnancy_months' => $diagnosis['pregnancy_months'] ?? null,
                    'pd_technician' => $diagnosis['pd_technician'] ?? null,
                ];
            })->filter()->sortByDesc('monitoring_date')->values();

        $diagnoses = $this->annotateDiagnoses($diagnoses);
        return view('mating', compact('diagnoses'));
    }

    public function offlineContext(Request $request)
    {
        abort_unless($request->header('X-CBED-Monitoring-Account') === (string) $request->user()->id, 403);

        return response()->json([
            'account' => (string) $request->user()->id,
            'csrf' => $request->session()->token(),
            'cooperatives' => $this->offlineCooperatives(),
            'bcs' => $this->bcsScoreOptions(),
            'bulls' => DB::table('semen_bulls')->whereRaw('LOWER(status) = ?', ['active'])
                ->orderBy('bull_name')->get(['id', 'bull_id', 'bull_name', 'breed', 'status']),
        ], 200, ['Cache-Control' => 'no-store, private']);
    }

    public function offlineShell(Request $request)
    {
        return response()->view('monitoring', ['offlineShell' => true, 'cooperatives' => $this->offlineCooperatives()])
            ->header('X-CBED-Monitoring-Account', (string) $request->user()->id)
            ->header('Cache-Control', 'no-store, private');
    }

    private function offlineCooperatives()
    {
        return DB::table('cooperatives')->orderBy('cooperative_name')->get(['id', 'cooperative_name', 'cooperative_code']);
    }

    public function animals(Request $request, int $cooperative)
    {
        $offline = $request->boolean('offline');
        if ($offline) {
            abort_unless($request->user()->canManageMonitoring(), 403);
            abort_unless($request->header('X-CBED-Monitoring-Account') === (string) $request->user()->id, 403);
        }
        $selection = $request->boolean('selection');
        $metadata = DB::table('cooperatives')->where('id', $cooperative)->select('id');
        // Inspect optional legacy columns in the same round trip as the existence check.
        if (DB::getDriverName() === 'pgsql') {
            foreach (['nature_of_exit' => 'carabaos', 'present_calving_date' => 'fhpr_records', 'dry_off_date' => 'fhpr_records'] as $column => $table) {
                $metadata->selectRaw("EXISTS (SELECT 1 FROM pg_attribute WHERE attrelid = to_regclass(?) AND attname = ? AND NOT attisdropped) AS $column", [$table, $column]);
            }
        }
        $columns = $metadata->first();
        abort_unless($columns, 404);
        $query = $this->eligibleAnimals($cooperative, $columns->nature_of_exit ?? null);
        if ($offline && $request->boolean('history_only')) {
            return $this->offlineHistories($cooperative, $query->get(['animal.id as carabao_id', 'animal.animal_id', 'animal.registry_number', 'animal.sex']), collect());
        }

        $asOf = now()->toDateString();
        $calves = DB::table('calves')->whereColumn('dam_id', 'animal.id')->whereDate('birth_date', '<=', $asOf)
            ->where(fn ($q) => $q->whereNull('birth_outcome')->orWhere('birth_outcome', '<>', 'Abortion'));
        $matings = DB::table('mating_records')->whereColumn('carabao_id', 'animal.id');
        $checks = (clone $matings)->whereIn('pregnancy_result', ['Positive', 'Negative', 'Pregnant', 'Not Pregnant'])
            ->whereDate('pregnancy_check_date', '<=', $asOf)->orderByDesc('pregnancy_check_date')->orderByDesc('id')->limit(1);
        $query
            ->orderBy('animal.registry_number')
            ->orderBy('animal.bolus_id')
            ->orderBy('animal.id')
            ->select([
                'animal.id as carabao_id', 'animal.animal_id', 'animal.bolus_id', 'animal.registry_number',
                'animal.tag_number', 'animal.animal_name', 'animal.sex', 'animal.birth_date', 'animal.breed',
                'animal.classification',
                'animal.farmer_id',
                'animal.province', 'animal.municipality', 'animal.barangay', 'animal.entrustment', 'animal.ownership_status',
                'farmer.first_name', 'farmer.middle_name', 'farmer.last_name',
            ])
            ->addSelect(['existing_mating_record' => DB::table('mating_records')
                ->select('mating_records.id')
                ->where(fn ($query) => $query->whereColumn('mating_records.carabao_id', 'animal.id')
                    ->orWhere(fn ($legacy) => $legacy->whereNull('mating_records.carabao_id')
                        ->where('mating_records.cooperative_id', $cooperative)
                        ->where('mating_records.registry_number', '<>', '')
                        ->where(fn ($registry) => $registry
                            ->whereColumn('mating_records.registry_number', 'animal.registry_number')
                            ->orWhereColumn('mating_records.registry_number', 'animal.animal_id'))))
                ->limit(1)])
            ->selectSub($calves->selectRaw('MAX(birth_date)'), 'calf_date')
            ->selectSub($matings->whereDate('actual_calving_date', '<=', $asOf)->selectRaw('MAX(actual_calving_date)'), 'mating_calving')
            ->selectSub(DB::table('mtd_records')->whereColumn('carabao_id', 'animal.id')->whereDate('dryoff_date', '<=', $asOf)->selectRaw('MAX(dryoff_date)'), 'mtd_dry')
            ->selectSub((clone $checks)->select('pregnancy_check_date'), 'check_date')
            ->selectSub($checks->select('pregnancy_result'), 'check_result');
        foreach (['present_calving_date', 'dry_off_date'] as $column) {
            if ($columns->$column ?? Schema::hasColumn('fhpr_records', $column)) {
                $query->selectSub(DB::table('fhpr_records')->whereColumn('carabao_id', 'animal.id')
                    ->whereDate($column, '<=', $asOf)->selectRaw("MAX($column)"), $column);
            }
        }
        if (!$selection) {
            $bcs = DB::table('bcs_records')->whereColumn('carabao_id', 'animal.id')->whereNotNull('body_condition_score')
                ->orderByDesc('record_date')->orderByDesc('id')->limit(1);
            $query->addSelect(['animal.lactation_status', 'animal.status as inventory_status'])
                ->selectSub((clone $bcs)->select('body_condition_score'), 'latest_bcs')
                ->selectSub($bcs->select('record_date'), 'bcs_date');
        }
        $animals = $query->get();
        $roster = $animals->map(function ($animal) use ($asOf, $selection) {
            $classification = AnimalClassification::classify([
                'sex' => $animal->sex, 'birth_date' => $animal->birth_date,
                'inventory_classification' => $animal->classification,
                'last_calving_date' => max($animal->calf_date, $animal->mating_calving, $animal->present_calving_date ?? null),
                'dry_off_date' => max($animal->mtd_dry, $animal->dry_off_date ?? null),
                'pregnancy_result' => $animal->check_result,
                'pregnancy_date' => $animal->check_date,
                'as_of' => $asOf, 'dryoff_review_dim' => config('cbed.dry_off_review_dim', 280),
            ]);
            return [
                'carabao_id' => (int) $animal->carabao_id,
                'animal_id' => $animal->animal_id,
                'has_mating_record' => $animal->existing_mating_record !== null,
                'bolus_id' => $animal->bolus_id,
                'registry_number' => $animal->registry_number,
                'tag_number' => $animal->tag_number,
                'animal_name' => $animal->animal_name,
                'sex' => $animal->sex,
                'birth_date' => $animal->birth_date,
                'breed' => $animal->breed,
                'classification' => $classification['classification'],
                'last_calving_date' => $classification['last_calving_date'],
                ...($selection ? [] : [
                    'days_in_milk' => $classification['dim'],
                    'dry_off_date' => $classification['dry_off_date'],
                    'dry_off_review' => $classification['dry_off_review'],
                ]),
                'pregnancy_status' => $classification['pregnancy'],
                ...($selection ? [] : [
                    'latest_bcs' => $animal->latest_bcs,
                    'bcs_date' => $animal->bcs_date,
                    'lactation_status' => $animal->lactation_status,
                    'inventory_status' => $animal->inventory_status,
                ]),
                'farmer_id' => $animal->farmer_id,
                'farmer_name' => trim(implode(' ', array_filter([$animal->first_name, $animal->middle_name, $animal->last_name]))),
                'province' => $animal->province, 'municipality' => $animal->municipality, 'barangay' => $animal->barangay,
                'entrustment' => $animal->entrustment, 'ownership_status' => $animal->ownership_status,
            ];
        })->values();

        if (!$offline || $selection) {
            return response()->json($roster, 200, ['Cache-Control' => 'no-store, private'], JSON_INVALID_UTF8_SUBSTITUTE);
        }

        return $this->offlineHistories($cooperative, $animals, $roster);
    }

    private function offlineHistories(int $cooperative, $animals, $roster)
    {
        $dams = $animals->filter(fn ($animal) => in_array(strtolower(trim((string) $animal->sex)), ['female', 'f'], true));
        $identifiers = $dams->flatMap(fn ($animal) => [$animal->animal_id, $animal->registry_number])->filter()->unique()->values();
        $records = $this->matingHistoryQuery()
            ->where(fn ($query) => $query->whereIn('mating.carabao_id', $dams->pluck('carabao_id'))
                ->orWhere(fn ($query) => $query->whereNull('mating.carabao_id')
                    ->where('mating.cooperative_id', $cooperative)->whereIn('mating.registry_number', $identifiers)))
            ->get()->map($this->addPregnancyDetails(...));
        [$linked, $legacy] = $this->annotateMonitoringCalfDrop($records, $dams)
            ->partition(fn ($record) => $record->carabao_id !== null);
        $linked = $linked->groupBy('carabao_id');
        $legacy = $legacy->groupBy(fn ($record) => mb_strtolower((string) $record->registry_number));
        $diagnoses = $this->standalonePregnancyChecks($cooperative, $dams->pluck('carabao_id')->all());
        $histories = $dams->mapWithKeys(function ($dam) use ($linked, $legacy, $diagnoses) {
            $records = $linked->get($dam->carabao_id, collect())
                ->concat($legacy->get(mb_strtolower((string) $dam->animal_id), []))
                ->concat($legacy->get(mb_strtolower((string) $dam->registry_number), []))
                ->unique('id')->sortByDesc(fn ($record) => [$record->mating_date, $record->id])->values();
            return [$dam->carabao_id => $records->concat($diagnoses->get($dam->carabao_id, []))];
        });

        return response()->json(['animals' => $roster, 'matings' => $histories], 200, ['Cache-Control' => 'no-store, private'], JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function animalMatings(int $cooperative, int $animal)
    {
        $dam = $this->eligibleAnimals($cooperative)->where('animal.id', $animal)
            ->whereRaw("LOWER(TRIM(COALESCE(animal.sex, ''))) IN ('female', 'f')")
            ->first(['animal.id as carabao_id', 'animal.animal_id', 'animal.registry_number']);
        abort_unless($dam, 404);

        $identifiers = array_filter([$dam->animal_id, $dam->registry_number]);
        $records = $this->matingHistoryQuery()
            ->where(fn ($query) => $query->where('mating.carabao_id', $animal)
                ->orWhere(fn ($legacy) => $legacy->whereNull('mating.carabao_id')
                    ->where('mating.cooperative_id', $cooperative)
                    ->whereIn('mating.registry_number', $identifiers)))
            ->get()->map($this->addPregnancyDetails(...));

        $records = $this->annotateMonitoringCalfDrop($records, collect([$dam]));
        $diagnoses = $this->standalonePregnancyChecks($cooperative, [$animal]);
        return response()->json($records->concat($diagnoses->get($animal, [])), 200, ['Cache-Control' => 'no-store, private']);
    }

    private function matingHistoryQuery()
    {
        return DB::table('mating_records as mating')
            ->leftJoin('semen_bulls as bull', 'bull.id', '=', 'mating.semen_bull_id')
            ->select('mating.id', 'mating.mating_date', 'mating.mating_type', 'mating.actual_calving_date',
                'mating.pregnancy_result', 'mating.pregnancy_check_date', 'mating.expected_calving_date',
                'mating.source_data', 'mating.carabao_id', 'mating.registry_number',
                'mating.semen_bull_id', 'mating.technician', 'mating.remarks', 'bull.bull_name')
            ->selectRaw("COALESCE(NULLIF(mating.bull_id, ''), bull.bull_id) as bull_id")
            ->orderByDesc('mating.mating_date')->orderByDesc('mating.id');
    }

    private function annotateMonitoringCalfDrop(\Illuminate\Support\Collection $records, \Illuminate\Support\Collection $dams): \Illuminate\Support\Collection
    {
        if ($records->isEmpty()) return $records;

        $damIds = $dams->pluck('animal_id', 'carabao_id');
        $identifiers = $damIds->values()->merge($records->pluck('registry_number'))->filter()->unique();
        foreach ($records as $record) {
            $record->animal_registry_id = $damIds->get($record->carabao_id);
        }

        return OverdueCalfNotifications::annotate(MatingCalfReports::annotate(
            $records,
            DB::table('calves')->whereIn('dam_id', $damIds->keys())->get(['dam_id', 'birth_date']),
            DB::table('carabaos')->whereIn('dam_id', $identifiers)->get(['dam_id as mother_id', 'birth_date']),
        ), includeAwaiting: true);
    }

    private function addPregnancyDetails(object $record): object
    {
        $source = json_decode((string) $record->source_data, true) ?: [];
        $fields = $source['mating_api_fields'] ?? $source['monitoring_fields'] ?? [];
        $record->pregnancy_months = $fields['pregnancy_months'] ?? $source['pregnancy_months'] ?? \App\Support\MatingWorksheetMapping::pregnancyMonthsFromSource($source);
        $record->pd_technician = $source['pd_technician'] ?? $fields['pd_technician'] ?? $source['confirmed by_18'] ?? null;
        $record->estrus_type = $fields['estrus_type'] ?? $source['estrus_type'] ?? $source['type of estrus_7'] ?? null;
        $record->semen_used = $fields['semen_used'] ?? $fields['straws_used'] ?? $source['semen_used'] ?? null;
        $record->record_date = $fields['record_date'] ?? $source['record_date'] ?? null;
        unset($record->source_data);

        return $record;
    }

    private function standalonePregnancyChecks(int $cooperative, array $animalIds)
    {
        $checks = DB::table('monitoring_report_details as detail')
            ->join('monitoring_reports as report', 'report.id', '=', 'detail.monitoring_report_id')
            ->where('report.cooperative_id', $cooperative)
            ->whereIn('detail.carabao_id', $animalIds)
            ->whereLike('detail.monitoring_data', '%"pd_only"%')
            ->orderByDesc('detail.id')
            ->get(['detail.id', 'detail.carabao_id', 'detail.monitoring_specification', 'detail.monitoring_data'])
            ->map(function ($detail) {
                $data = json_decode((string) $detail->monitoring_data, true) ?: [];
                $diagnosis = $detail->monitoring_specification === 'breeding'
                    ? $data
                    : ($data['_additional_services']['breeding']['data'] ?? []);
                if (! ($diagnosis['pd_only'] ?? false) || empty($diagnosis['pd_date'])) return null;

                return [
                    'id' => 'pd-'.$detail->id,
                    'carabao_id' => $detail->carabao_id,
                    'pd_only' => true,
                    'semen_id' => $diagnosis['semen_id'] ?? 'Unknown',
                    'mating_type' => $diagnosis['method'] ?? null,
                    'pregnancy_result' => $diagnosis['pregnancy_status'] ?? null,
                    'pregnancy_check_date' => $diagnosis['pd_date'],
                    'pregnancy_months' => $diagnosis['pregnancy_months'] ?? null,
                    'pd_technician' => $diagnosis['pd_technician'] ?? null,
                ];
            })->filter();
        return $this->annotateDiagnoses($checks)->groupBy('carabao_id');
    }

    private function annotateDiagnoses($checks)
    {
        if ($checks->isEmpty()) return $checks;
        $dams = DB::table('carabaos')->whereIn('id', $checks->pluck('carabao_id'))->get(['id as carabao_id', 'animal_id', 'registry_number'])->keyBy('carabao_id');
        $records = $checks->map(fn ($row) => (object) [
            'id' => $row['id'], 'carabao_id' => $row['carabao_id'], 'mating_date' => null,
            'registry_number' => $dams->get($row['carabao_id'])->registry_number ?? null,
            'pregnancy_check_date' => $row['pd_date'] ?? $row['pregnancy_check_date'],
            'pregnancy_result' => $row['pd_result'] ?? $row['pregnancy_result'],
        ]);
        $this->annotateMonitoringCalfDrop($records, $dams);
        return $checks->map(fn ($row, $key) => $row + [
            'calf_drop_reported' => $records[$key]->calf_drop_reported,
            'calf_drop_report_date' => $records[$key]->calf_drop_report_date,
        ]);
    }

    private function eligibleAnimals(int $cooperativeId, ?bool $hasExit = null): \Illuminate\Database\Query\Builder
    {
        $exitPattern = 'out|dead|deceas|culled|sold|transfer|dispos|exit';
        $animals = DB::table('carabaos as animal')
            ->leftJoin('farmers as farmer', 'farmer.id', '=', 'animal.farmer_id')
            ->whereRaw("LOWER(TRIM(COALESCE(animal.sex, ''))) IN ('female', 'f', 'male', 'm')")
            ->whereRaw("LOWER(TRIM(COALESCE(animal.status, ''))) IN ('live', 'alive', 'active')")
            ->whereNull('animal.death_date')
            ->whereRaw("LOWER(COALESCE(animal.exit_reason, '')) ".(DB::getDriverName() === 'pgsql' ? '!~' : 'NOT REGEXP').' ?', [$exitPattern])
            ->whereNotExists(fn ($query) => $query->from('nature_of_exits')
                ->whereColumn('nature_of_exits.carabao_id', 'animal.id')
                ->whereRaw("LOWER(COALESCE(nature_of_exits.nature_of_exit, '')) ".(DB::getDriverName() === 'pgsql' ? '~' : 'REGEXP').' ?', [$exitPattern]));

        if ($hasExit ?? Schema::hasColumn('carabaos', 'nature_of_exit')) {
            $animals->whereRaw("LOWER(COALESCE(animal.nature_of_exit, '')) ".(DB::getDriverName() === 'pgsql' ? '!~' : 'NOT REGEXP').' ?', [$exitPattern]);
        }

        return CooperativeReportingCounts::whereAnimalMembership($animals, $cooperativeId);
    }

    public function store(Request $request)
    {
        $validated = $this->validateReport($request, true);
        $reportId = DB::transaction(fn () => $this->createReport($validated, (int) $request->user()->id));

        return redirect()->route('ui.monitoring', ['report_id' => $reportId])
            ->with('success', 'Monitoring report saved with the selected animals and service records.');
    }

    public function syncOffline(Request $request)
    {
        $input = $request->validate(['submission_id' => ['required', 'uuid']]);
        $account = (int) $request->user()->id;
        abort_unless($request->header('X-CBED-Monitoring-Account') === (string) $account, 409,
            'Sign in with the account that saved this report.');
        $submission = strtolower($input['submission_id']);
        $fingerprint = hash('sha256', json_encode($request->except('submission_id'), JSON_THROW_ON_ERROR));

        $result = DB::transaction(function () use ($request, $account, $submission, $fingerprint) {
            $key = ['user_id' => $account, 'submission_id' => $submission];
            $new = DB::table('monitoring_submissions')->insertOrIgnore($key + ['payload_hash' => $fingerprint]);
            $receipt = DB::table('monitoring_submissions')->where($key)->lockForUpdate()->first();
            if (! $new) {
                if (! $receipt->report_id) {
                    return ['conflict' => true, 'closed' => true,
                        'message' => 'The previously synced report was deleted. This local copy cannot sync again.'];
                }
                if (! hash_equals($receipt->payload_hash, $fingerprint)) {
                    return ['conflict' => true, 'report_id' => $receipt->report_id,
                        'message' => 'This submission was already processed. Review the saved report before discarding the local copy.'];
                }
                return ['report_id' => (int) $receipt->report_id, 'duplicate' => true];
            }

            $reportId = $this->createReport($this->validateReport($request, true), $account);
            DB::table('monitoring_submissions')->where($key)->update(['report_id' => $reportId]);
            app(TransactionActivity::class)->publish(
                DB::connection(), $request->attributes->get('activity_capture_key'),
                $request->user(), $request->route()->getName(), $submission,
            );
            return ['report_id' => $reportId, 'duplicate' => false];
        }, 3);

        $request->attributes->set('activity_published', true);
        return response()->json($result, isset($result['conflict']) ? 409 : ($result['duplicate'] ? 200 : 201));
    }

    private function createReport(array $validated, int $actor): int
    {
        $cooperative = DB::table('cooperatives')->where('id', $validated['cooperative_id'])->first();
        abort_unless($cooperative, 404);

        $reportId = DB::table('monitoring_reports')->insertGetId([
            'cooperative_id' => $cooperative->id,
            'created_by' => $actor,
            'cooperative_name' => $cooperative->cooperative_name,
            'province' => $cooperative->province,
            'municipality' => $cooperative->municipality,
            'barangay' => $cooperative->barangay,
            'report_date' => $validated['monitoring_date'],
            'monitored_by' => $validated['monitored_by'] ?? null,
            'attested_by' => $validated['attested_by'] ?? null,
            'noted_by' => $validated['noted_by'] ?? null,
            'report_data' => json_encode(['version' => 2, 'rows' => []], JSON_UNESCAPED_UNICODE),
            'remarks' => $validated['remarks'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->saveAnimalDetails($reportId, (int) $cooperative->id, $validated['rows'], $validated['monitoring_date']);

        return $reportId;
    }

    public function update(Request $request, int $report)
    {
        $reportRecord = DB::table('monitoring_reports')->where('id', $report)->first();
        abort_unless($reportRecord, 404);
        $validated = $this->validateReport($request, false);

        DB::transaction(function () use ($validated, $reportRecord) {
            DB::table('monitoring_reports')->where('id', $reportRecord->id)->update([
                'report_date' => $validated['monitoring_date'],
                'monitored_by' => $validated['monitored_by'] ?? null,
                'attested_by' => $validated['attested_by'] ?? null,
                'noted_by' => $validated['noted_by'] ?? null,
                'remarks' => $validated['remarks'] ?? null,
                'updated_at' => now(),
            ]);

            $this->saveAnimalDetails((int) $reportRecord->id, (int) $reportRecord->cooperative_id, $validated['rows'], $validated['monitoring_date'], true);
        });

        return redirect()->route('ui.monitoring', ['report_id' => $reportRecord->id])
            ->with('success', 'Monitoring report and its linked module records were updated.');
    }

    public function editData(int $report)
    {
        $record = DB::table('monitoring_reports')->where('id', $report)->first();
        abort_unless($record, 404);

        return response()->json([
            'report' => [
                'id' => $record->id,
                'cooperative_id' => $record->cooperative_id,
                'cooperative_name' => $record->cooperative_name,
                'monitoring_date' => $record->report_date,
                'monitored_by' => $record->monitored_by,
                'attested_by' => $record->attested_by,
                'noted_by' => $record->noted_by,
                'remarks' => $record->remarks,
            ],
            'rows' => $this->reportRows((int) $record->id, $record->report_data),
        ]);
    }

    public function show(int $report)
    {
        $report = DB::table('monitoring_reports')->where('id', $report)->first();
        abort_unless($report, 404);
        $report->legacy_only = ! DB::table('monitoring_report_details')->where('monitoring_report_id', $report->id)->exists();
        $report->report_data = ['rows' => $this->reportRows((int) $report->id, $report->report_data)];
        $bcsScores = $this->bcsScoreOptions();
        $semenBulls = DB::table('semen_bulls')->whereRaw('LOWER(status) = ?', ['active'])->orderBy('bull_name')->get(['id','bull_id','bull_name','breed']);
        $technicianOptions = DB::table('mating_records')->whereNotNull('technician')->where('technician','<>','')->distinct()->orderBy('technician')->pluck('technician');

        return view('monitoring-report', compact('report', 'bcsScores', 'semenBulls', 'technicianOptions'));
    }

    public function export(int $report)
    {
        $record = DB::table('monitoring_reports')->where('id', $report)->first();
        abort_unless($record, 404);
        $rows = $this->reportRows((int) $record->id, $record->report_data);
        $columns = [
            'No.', 'Cooperative', 'Farmer', 'Bolus ID', 'Registry Number', 'Tag No.', 'Animal Name', 'Sex', 'Birthday', 'Breed',
            'Body Condition Score (BCS)', 'Availability', 'Reason', 'Monitoring Specification', 'Monitoring Status', 'Monitoring Details', 'Remarks',
        ];

        return response()->streamDownload(function () use ($record, $rows, $columns) {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, ['Animal Monitoring Report']);
            fputcsv($file, ['Cooperative/Association', $record->cooperative_name, 'Monitoring Date', $record->report_date]);
            fputcsv($file, ['Province', $record->province, 'Municipality', $record->municipality, 'Barangay', $record->barangay]);
            fputcsv($file, []);
            fputcsv($file, $columns);
            foreach ($rows as $index => $row) {
                fputcsv($file, [
                    $index + 1, $record->cooperative_name, $row['farmer_name'] ?? '', $row['bolus_id'] ?? '',
                    $row['registry_id'] ?? '', $row['tag_number'] ?? '', $row['animal_name'] ?? '', $row['sex'] ?? '',
                    $row['birth_date'] ?? '', $row['breed'] ?? '', $row['body_condition_score'] ?? '', $row['availability_status'] ?? '',
                    $row['unavailability_reason'] ?? '', $row['monitoring_specification'] ?? '',
                    $row['monitoring_status'] ?? '', json_encode($row['monitoring_data'] ?? [], JSON_UNESCAPED_UNICODE),
                    $row['remarks'] ?? '',
                ]);
            }
            fclose($file);
        }, Str::slug($record->cooperative_name).'-monitoring-'.$record->report_date.'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function reportRows(int $reportId, ?string $reportData): array
    {
        $details = DB::table('monitoring_report_details')->where('monitoring_report_id', $reportId)->orderBy('id')->get();
        if ($details->isNotEmpty()) {
            return $details->map(function ($detail) {
                return [
                    'detail_id' => (int) $detail->id,
                    'carabao_id' => $detail->carabao_id,
                    'animal_id' => $detail->animal_database_id,
                    'bolus_id' => $detail->bolus_id,
                    'registry_id' => $detail->registry_number,
                    'tag_number' => $detail->tag_number,
                    'animal_name' => $detail->animal_name,
                    'sex' => $detail->sex,
                    'birth_date' => $detail->birth_date,
                    'breed' => $detail->breed,
                    'body_condition_score' => $detail->body_condition_score,
                    'farmer_name' => $detail->farmer_name ?? '',
                    'availability_status' => $detail->availability_status,
                    'unavailability_reason' => $detail->unavailability_reason,
                    'monitoring_specification' => $detail->monitoring_specification,
                    'destination_module' => $detail->destination_module,
                    'destination_record_id' => $detail->destination_record_id,
                    'destination_inventory_id' => $detail->destination_inventory_id,
                    'monitoring_status' => $detail->monitoring_status,
                    'monitoring_data' => json_decode($detail->monitoring_data, true) ?: [],
                    'remarks' => $detail->remarks,
                ];
            })->all();
        }

        $legacy = json_decode((string) $reportData, true) ?: [];
        return array_values($legacy['rows'] ?? []);
    }

    private function validateReport(Request $request, bool $creating): array
    {
        $rules = [
            'monitoring_date' => ['required', 'date'],
            'monitored_by' => ['nullable', 'string', 'max:255'],
            'attested_by' => ['nullable', 'string', 'max:255'],
            'noted_by' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'rows' => ['required', 'array', 'min:1', 'max:2000'],
            'rows.*.carabao_id' => ['required', 'integer', 'distinct', 'exists:carabaos,id'],
            'rows.*.body_condition_score' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'rows.*.availability_status' => ['required', 'in:available,unavailable'],
            'rows.*.unavailability_reason' => ['nullable', 'in:Not Present,Transferred,Sick,Dead,Sold,Other'],
            'rows.*.monitoring_specification' => ['nullable', 'in:'.implode(',', array_keys(self::SPECIFICATIONS))],
            'rows.*.monitoring_data' => ['nullable', 'array'],
            'rows.*.monitoring_services' => ['nullable', 'array:'.implode(',', array_keys(self::SPECIFICATIONS))],
            'rows.*.monitoring_services.*' => ['required', 'json'],
            'rows.*.remarks' => ['nullable', 'string', 'max:2000'],
        ];
        if ($creating) $rules['cooperative_id'] = ['required', 'integer', 'exists:cooperatives,id'];
        $validated = $request->validate($rules);

        $submittedIds = collect($validated['rows'])->pluck('carabao_id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        if ($creating) {
            $eligibleCount = $this->eligibleAnimals((int) $validated['cooperative_id'])
                ->whereIn('animal.id', $submittedIds)->count();
            abort_unless($eligibleCount === count($submittedIds), 422, 'One or more selected animals are no longer eligible. Reload the cooperative roster.');
        } else {
            $reportId = (int) $request->route('report');
            $reportIds = DB::table('monitoring_report_details')->where('monitoring_report_id', $reportId)
                ->pluck('carabao_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            if ($reportIds !== $submittedIds) abort(422, 'The report animal list changed. Reload the report before saving.');
        }

        foreach ($validated['rows'] as $index => &$row) {
            if (($row['availability_status'] ?? 'available') !== 'unavailable') {
                $this->validateSpecification($row['monitoring_specification'] ?? null, $row['monitoring_data'] ?? [], $index);
                foreach ($row['monitoring_services'] ?? [] as $service => $payload) {
                    $data = json_decode($payload, true);
                    abort_unless(is_array($data), 422, 'Invalid monitoring service details.');
                    $this->validateSpecification($service, $data, $index);
                    $row['monitoring_services'][$service] = $data;
                }
            }
        }
        unset($row);

        return $validated;
    }

    private function validateSpecification(?string $specification, array $data, int $index): void
    {
        if (! $specification) return;
        if ($specification === 'breeding' && isset($data['months_record_id'])) {
            abort_if(array_diff_key($data, array_flip(['months_record_id', 'pregnancy_months'])), 422, MatingSave::MESSAGE);
            validator($data, ['months_record_id' => ['required', 'regex:/^(pd-)?[0-9]+$/'],
                'pregnancy_months' => 'required|integer|between:1,11'])->validate();
            return;
        }
        $rules = match ($specification) {
            'nature_of_exit' => AnimalExitRecord::rules(),
            'calf_monitoring' => [
                'automatic_calf' => ['nullable', 'boolean'], 'monitored_date' => ['nullable', 'date'],
                'mating_method' => ['nullable', 'in:AI,NM'],
                'registry_series' => ['nullable', 'integer', 'between:1,999'],
                'herd_code' => ['nullable', 'string', 'max:16'],
                'reported_year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
                'province' => ['nullable', 'string', 'max:255'], 'municipality' => ['nullable', 'string', 'max:255'],
                'barangay' => ['nullable', 'string', 'max:255'],
                'birth_outcome' => ['nullable', 'in:Live Birth,Stillbirth,Abortion'], 'calf_status' => ['nullable', 'in:Live,Out,Dead'],
                'date_of_birth' => ['nullable', 'date'], 'sex' => ['nullable', 'in:Male,Female'], 'calf_id' => ['nullable', 'string', 'max:255'],
                'breed' => ['nullable', 'string', 'max:255'], 'sire_id' => ['nullable', 'string', 'max:255'],
                'birth_weight' => ['nullable', 'numeric', 'min:0', 'max:1000'], 'findings' => ['nullable', 'string', 'max:2000'], 'remarks' => ['nullable', 'string', 'max:2000'],
            ],
            'breeding' => [
                'pd_only' => ['nullable', 'boolean'],
                'semen_id' => ['nullable', 'string', 'max:255'],
                'existing_mating_id' => ['nullable', 'integer', 'min:1'],
                'mating_form' => ['nullable', 'boolean'], 'bull_name' => ['nullable', 'string', 'max:255'],
                'pd_technician' => ['nullable', 'string', 'max:255'], 'actual_calving' => ['nullable', 'date'],
                'breeding_date' => ['nullable', 'date'], 'method' => ['nullable', 'in:AI,NM'], 'semen_bull_id' => ['nullable', 'integer', 'exists:semen_bulls,id'],
                'bull_id' => ['nullable', 'string', 'max:255'], 'semen_used' => ['nullable', 'integer', 'min:0'], 'pd_date' => ['nullable', 'date'],
                'record_date' => ['nullable', 'date'], 'pregnancy_status' => ['nullable', 'in:Pregnant,Not Pregnant,Inconclusive,Under Observation'],
                'estrus_type' => ['nullable', 'in:ES,NH,FTAI'], 'technician' => ['nullable', 'string', 'max:255'], 'pregnancy_months' => ['nullable', 'integer', 'min:0', 'max:11'],
                'expected_calving' => ['nullable', 'date'], 'natural_mating_details' => ['nullable', 'string', 'max:2000'], 'findings' => ['nullable', 'string', 'max:2000'], 'remarks' => ['nullable', 'string', 'max:2000'],
            ],
            'health_nutrition' => [
                'activity_form' => ['nullable', 'boolean'], 'monitoring_date' => ['nullable', 'date'],
                'health_status' => ['nullable', 'in:Healthy,Under Observation,Under Treatment,Needs Follow-up'], 'body_condition' => ['nullable', 'string', 'max:100'],
                'symptoms' => ['nullable', 'string', 'max:2000'], 'findings' => ['nullable', 'string', 'max:2000'], 'treatment' => ['nullable', 'string', 'max:2000'],
                'medication' => ['nullable', 'string', 'max:1000'], 'recommendations' => ['nullable', 'string', 'max:2000'], 'follow_up_date' => ['nullable', 'date'], 'remarks' => ['nullable', 'string', 'max:2000'],
                'no_of_visits_monitored' => ['nullable', 'integer', 'min:0', 'max:100000'], 'no_of_treatments' => ['nullable', 'integer', 'min:0', 'max:100000'],
                'services' => ['nullable', 'array', 'max:100'],
                'services.*.selected' => ['nullable', 'boolean'],
                'services.*.type' => ['nullable', 'string', 'max:100'],
                'services.*.other_service_name' => ['nullable', 'string', 'max:255'],
                'services.*.dosage_ml' => ['nullable', 'numeric', 'min:0', 'max:100000'],
                'services.*.bolus_number' => ['nullable', 'string', 'max:100'],
                'services.*.remarks' => ['nullable', 'string', 'max:2000'],
            ],
            'dry_off' => [
                'dry_off_confirmed' => ['required', 'in:Yes,No'], 'dry_off_date' => ['nullable', 'date'],
                'days_in_milk' => ['nullable', 'integer', 'min:0', 'max:10000'],
                'findings' => ['nullable', 'string', 'max:2000'], 'remarks' => ['nullable', 'string', 'max:2000'],
            ],
            default => [],
        };
        $validator = Validator::make($data, $rules);
        if ($validator->fails()) abort(422, 'Animal row '.($index + 1).': '.$validator->errors()->first());
        $required = match ($specification) {
            'calf_monitoring' => ['date_of_birth', 'birth_outcome'],
            'breeding' => ($data['pd_only'] ?? false) ? ['pd_date', 'pregnancy_status', 'pd_technician']
                : (($data['mating_form'] ?? false) ? ['breeding_date', 'method'] : ['breeding_date', 'method', 'semen_bull_id']),
            'health_nutrition' => ($data['activity_form'] ?? false) ? ['monitoring_date'] : [],
            default => [],
        };
        foreach ($required as $field) {
            if (trim((string) ($data[$field] ?? '')) === '') abort(422, 'Animal row '.($index + 1).': '.$field.' is required for this monitoring specification.');
        }
        if ($specification === 'calf_monitoring' && ($data['birth_outcome'] ?? null) === 'Live Birth' && empty($data['sex'])) {
            abort(422, 'Animal row '.($index + 1).': calf sex is required for a live birth.');
        }
        if ($specification === 'breeding' && ($data['pd_only'] ?? false)) {
            if ($data['pregnancy_status'] === 'Pregnant' && empty($data['pregnancy_months'])) {
                abort(422, 'Animal row '.($index + 1).' requires pregnancy months for a positive diagnosis.');
            }
        } elseif ($specification === 'breeding' && ($data['mating_form'] ?? false)) {
            $rowNumber = $index + 1;
            if (($data['method'] ?? null) === 'AI' && empty($data['estrus_type'])) {
                abort(422, "Animal row $rowNumber requires an estrus type for AI.");
            }
            $pregnancy = $data['pregnancy_status'] ?? null;
            if (in_array($pregnancy, ['Pregnant', 'Not Pregnant'], true)
                && (empty($data['pd_date']) || trim((string) ($data['pd_technician'] ?? '')) === '')) {
                abort(422, "Animal row $rowNumber requires a PD date and confirming technician.");
            }
            if ($pregnancy === 'Pregnant' && empty($data['pregnancy_months'])) {
                abort(422, "Animal row $rowNumber requires pregnancy months for a positive diagnosis.");
            }
        } elseif ($specification === 'breeding' && ($data['method'] ?? null) === 'AI') {
            foreach (['pregnancy_status'=>'Pregnancy Diagnosis','estrus_type'=>'Type of Estrus','technician'=>'AI Technician'] as $field=>$label) {
                if (trim((string)($data[$field]??''))==='') abort(422,'Animal row '.($index+1).': '.$label.' is required for AI.');
            }
        }
        if ($specification === 'health_nutrition') {
            $services = $this->selectedHealthServices($data['services'] ?? []);
            if ($services === [] && (empty($data['health_status']) || ($data['activity_form'] ?? false))) {
                abort(422, 'Animal row '.($index + 1).': select a health status or at least one Health and Nutrition service.');
            }
            foreach ($services as $service) {
                if ($service['type'] === 'Other Services' && $service['other_service_name'] === '') {
                    abort(422, 'Animal row '.($index + 1).': enter the name of the other service.');
                }
                if (($data['activity_form'] ?? false) && HealthWorksheetMapping::isBolusService($service['type'])
                    && blank($service['bolus_number'])) {
                    abort(422, 'Animal row '.($index + 1).': enter the bolus number for the Bolus service.');
                }
            }
            $types = array_column($services, 'type');
            if (! ($data['activity_form'] ?? false) && count($types) !== count(array_unique($types))) {
                abort(422, 'Animal row '.($index + 1).': each Health and Nutrition service may only be selected once.');
            }
        }
        if ($specification === 'dry_off' && ($data['dry_off_confirmed'] ?? null) === 'Yes' && empty($data['dry_off_date'])) {
            abort(422, 'Animal row '.($index + 1).': enter the actual dry-off date to confirm dry-off.');
        }
    }

    private function selectedHealthServices(array $services): array
    {
        return collect($services)->filter(fn ($service) => is_array($service) && filter_var($service['selected'] ?? false, FILTER_VALIDATE_BOOLEAN))
            ->map(fn ($service) => [
                'type' => trim((string) ($service['type'] ?? '')),
                'other_service_name' => trim((string) ($service['other_service_name'] ?? '')),
                'dosage_ml' => ($service['dosage_ml'] ?? '') !== '' ? (string) $service['dosage_ml'] : null,
                'bolus_number' => HealthWorksheetMapping::isBolusService((string) ($service['type'] ?? ''))
                    ? trim((string) ($service['bolus_number'] ?? '')) : null,
                'remarks' => trim((string) ($service['remarks'] ?? '')),
            ])->values()->all();
    }

    private function saveAnimalDetails(int $reportId, int $cooperativeId, array $rows, string $monitoringDate, bool $updating = false): void
    {
        $heldSeriesByYear = [];
        $assigningCalfIds = false;
        foreach ($rows as $row) {
            if (($row['availability_status'] ?? 'available') === 'unavailable') {
                continue;
            }
            $calf = $row['monitoring_services']['calf_monitoring']
                ?? (($row['monitoring_specification'] ?? null) === 'calf_monitoring' ? ($row['monitoring_data'] ?? []) : []);
            if (($calf['automatic_calf'] ?? false) && ($calf['birth_outcome'] ?? null) === 'Live Birth') {
                $assigningCalfIds = true;
                if (isset($calf['registry_series'], $calf['date_of_birth'])) {
                    $year = date('Y', strtotime($calf['date_of_birth']));
                    $number = sprintf('%03d', $calf['registry_series']);
                    abort_if(isset($heldSeriesByYear[$year][$number]), 422, 'Two monitoring rows chose the same calf series number for the birth year.');
                    $heldSeriesByYear[$year][$number] = $number;
                }
            }
        }
        if ($assigningCalfIds) {
            CalfRegistryId::lockSequence();
            DB::table('cooperatives')->where('id', $cooperativeId)->lockForUpdate()->first(['id']);
        }

        foreach ($rows as $row) {
            $animals = DB::table('carabaos as animal')->leftJoin('farmers as farmer', 'farmer.id', '=', 'animal.farmer_id');
            $animal = CooperativeReportingCounts::whereAnimalMembership($animals, $cooperativeId)
                ->where('animal.id', (int) $row['carabao_id'])
                ->first(['animal.*', 'farmer.cooperative_id as farmer_cooperative_id', 'farmer.first_name', 'farmer.middle_name', 'farmer.last_name']);
            abort_unless($animal, 422, 'An animal is no longer assigned to this cooperative. Reload the report.');
            if (! $updating) {
                $isLive = in_array(mb_strtolower(trim((string) $animal->status)), ['live', 'alive', 'active'], true)
                    && empty($animal->death_date)
                    && ! preg_match('/out|dead|deceas|culled|sold|transfer|dispos|exit/i', (string) ($animal->exit_reason ?? '').' '.(string) ($animal->nature_of_exit ?? ''))
                    && ! DB::table('nature_of_exits')->where('carabao_id', $animal->id)
                        ->whereRaw("LOWER(COALESCE(nature_of_exit, '')) ".(DB::getDriverName() === 'pgsql' ? '~' : 'REGEXP').' ?', ['out|dead|deceas|culled|sold|transfer|dispos|exit'])->exists();
                abort_unless($isLive, 422, 'Only live animals can be added to a monitoring report.');
            }

            $existing = $updating ? DB::table('monitoring_report_details')->where('monitoring_report_id', $reportId)->where('carabao_id', $animal->id)->first() : null;
            $availability = $row['availability_status'] ?? 'available';
            $specification = $availability === 'unavailable' ? null : ($row['monitoring_specification'] ?? null);
            $details = $availability === 'unavailable' ? [] : ($row['monitoring_data'] ?? []);
            $services = $availability === 'available' ? ($row['monitoring_services'] ?? []) : [];
            $previousDetails = json_decode((string) ($existing->monitoring_data ?? ''), true) ?: [];
            $additional = $previousDetails['_additional_services'] ?? [];
            // Process a calf before breeding even when an offline draft lists breeding first.
            if (!$updating && isset($services['calf_monitoring'], $services['breeding'])) {
                $services = ['calf_monitoring' => $services['calf_monitoring']] + $services;
            }
            if ($services !== []) {
                $specification = array_key_first($services);
                $details = $services[$specification];
                unset($services[$specification]);
            }
            $breeding = $specification === 'breeding' ? $details : ($services['breeding'] ?? []);
            // A standalone diagnosis lives in this detail. Check it before replacing the JSON.
            $priorBreeding = ($existing->monitoring_specification ?? null) === 'breeding'
                ? $previousDetails : ($additional['breeding']['data'] ?? []);
            if (!empty($priorBreeding['pd_only'])) {
                if (($breeding['months_record_id'] ?? null) === 'pd-'.$existing->id) {
                    MatingSave::updateMonths($animal, $cooperativeId, $breeding);
                    $priorBreeding['pregnancy_months'] = (int) $breeding['pregnancy_months'];
                    if ($specification === 'breeding') $details = $priorBreeding;
                    else $services['breeding'] = $priorBreeding;
                } elseif ($breeding !== $priorBreeding) {
                    MatingSave::assertOpen($animal, $cooperativeId);
                }
            } elseif (!empty($breeding['pd_only'])) {
                MatingSave::assertOpen($animal, $cooperativeId);
            }
            $hasBcsInput = array_key_exists('body_condition_score', $row);
            $bodyConditionScore = $availability === 'unavailable'
                ? ($existing->body_condition_score ?? null)
                : ($hasBcsInput
                    ? (($row['body_condition_score'] ?? '') !== ''
                        ? number_format((float) $row['body_condition_score'], 2, '.', '')
                        : null)
                    : ($existing->body_condition_score ?? null));
            $payload = [
                'availability_status' => $availability,
                'unavailability_reason' => $availability === 'unavailable' ? ($row['unavailability_reason'] ?? null) : null,
                'monitoring_specification' => $specification,
                'monitoring_data' => json_encode($details, JSON_UNESCAPED_UNICODE),
                'body_condition_score' => $bodyConditionScore,
                'remarks' => $row['remarks'] ?? null,
                'updated_at' => now(),
            ];
            if ($existing) {
                DB::table('monitoring_report_details')->where('id', $existing->id)->update($payload);
                $detailId = (int) $existing->id;
            } else {
                $detailId = DB::table('monitoring_report_details')->insertGetId($payload + [
                    'monitoring_report_id' => $reportId, 'carabao_id' => $animal->id, 'animal_database_id' => $animal->animal_id,
                    'bolus_id' => $animal->bolus_id, 'registry_number' => $animal->registry_number, 'tag_number' => $animal->tag_number,
                    'animal_name' => $animal->animal_name,
                    'farmer_name' => trim(implode(' ', array_filter([$animal->first_name, $animal->middle_name, $animal->last_name]))),
                    'sex' => $animal->sex, 'birth_date' => $animal->birth_date, 'breed' => $animal->breed,
                    'monitoring_status' => $availability === 'unavailable' ? 'unavailable' : 'pending', 'created_at' => now(),
                ]);
            }
            $detail = DB::table('monitoring_report_details')->where('id', $detailId)->first();
            if ($availability === 'available' && $bodyConditionScore !== null) {
                $this->syncBcsRecord($detailId, $cooperativeId, $animal, $monitoringDate, $bodyConditionScore, $reportId);
            } elseif ($availability === 'available' && $hasBcsInput && $existing && $existing->body_condition_score !== null) {
                $this->unlinkBcsRecord($detailId);
            }
            $result = $availability === 'unavailable'
                ? ['monitoring_status' => 'unavailable']
                : $this->syncDestination($detail, $animal, $specification, $details, $monitoringDate, $reportId, $heldSeriesByYear);
            foreach ($services as $service => $data) {
                $serviceDetail = clone $detail;
                $serviceDetail->destination_module = $additional[$service]['destination_module'] ?? null;
                $serviceDetail->destination_record_id = $additional[$service]['destination_record_id'] ?? null;
                $serviceDetail->destination_inventory_id = $additional[$service]['destination_inventory_id'] ?? null;
                $destination = $this->syncDestination(
                    $serviceDetail, $animal, $service, $data, $monitoringDate, $reportId, $heldSeriesByYear
                );
                $additional[$service] = ['data' => $data] + $destination;
            }
            if ($additional !== []) {
                $details['_additional_services'] = $additional;
            }
            $result['monitoring_data'] = json_encode($details, JSON_UNESCAPED_UNICODE);
            DB::table('monitoring_report_details')->where('id', $detailId)->update($result + ['updated_at' => now()]);
            $this->syncInventoryClassification($animal);
        }
    }

    private function syncInventoryClassification(object $animal): void
    {
        $asOf = now()->toDateString();
        $lastCalving = DB::table('calves')->where('dam_id', $animal->id)->whereDate('birth_date', '<=', $asOf)
            ->where(fn ($query) => $query->whereNull('birth_outcome')->orWhere('birth_outcome', '<>', 'Abortion'))->max('birth_date');
        $recordedCalving = DB::table('mating_records')->where('carabao_id', $animal->id)->whereNotNull('actual_calving_date')->whereDate('actual_calving_date', '<=', $asOf)->max('actual_calving_date');
        if ($recordedCalving && (! $lastCalving || $recordedCalving > $lastCalving)) $lastCalving = $recordedCalving;
        if (Schema::hasTable('fhpr_records') && Schema::hasColumn('fhpr_records', 'present_calving_date')) {
            $fhprCalving = DB::table('fhpr_records')->where('carabao_id', $animal->id)->whereNotNull('present_calving_date')
                ->whereDate('present_calving_date', '<=', $asOf)->max('present_calving_date');
            if ($fhprCalving && (! $lastCalving || $fhprCalving > $lastCalving)) $lastCalving = $fhprCalving;
        }

        $dryOff = null;
        if (Schema::hasTable('mtd_records') && Schema::hasColumn('mtd_records', 'dryoff_date')) {
            $dryOff = DB::table('mtd_records')->where('carabao_id', $animal->id)->whereNotNull('dryoff_date')->whereDate('dryoff_date', '<=', $asOf)->max('dryoff_date');
        }
        if (Schema::hasTable('fhpr_records') && Schema::hasColumn('fhpr_records', 'dry_off_date')) {
            $fhprDryOff = DB::table('fhpr_records')->where('carabao_id', $animal->id)->whereNotNull('dry_off_date')->whereDate('dry_off_date', '<=', $asOf)->max('dry_off_date');
            if ($fhprDryOff && (! $dryOff || $fhprDryOff > $dryOff)) $dryOff = $fhprDryOff;
        }

        $pregnancyCheck = DB::table('mating_records')->where('carabao_id', $animal->id)
            ->whereNotNull('pregnancy_check_date')->whereIn('pregnancy_result', ['Positive', 'Negative', 'Pregnant', 'Not Pregnant'])->whereDate('pregnancy_check_date', '<=', $asOf)
            ->orderByDesc('pregnancy_check_date')->orderByDesc('id')->first(['pregnancy_check_date', 'pregnancy_result']);
        $classification = AnimalClassification::classify([
            'sex' => $animal->sex,
            'birth_date' => $animal->birth_date,
            'inventory_classification' => $animal->classification,
            'last_calving_date' => $lastCalving,
            'dry_off_date' => $dryOff,
            'pregnancy_result' => $pregnancyCheck?->pregnancy_result,
            'pregnancy_date' => $pregnancyCheck?->pregnancy_check_date,
            'as_of' => $asOf,
            'dryoff_review_dim' => config('cbed.dry_off_review_dim', 280),
        ]);

        if ($classification['classification'] !== 'Unknown / Needs Verification') {
            DB::table('carabaos')->where('id', $animal->id)->update([
                'classification' => $classification['classification'],
                'updated_at' => now(),
            ]);
        }
    }

    private function syncBcsRecord(int $detailId, int $cooperativeId, object $animal, string $monitoringDate, string $score, int $reportId): void
    {
        $record = DB::table('bcs_records')->where('monitoring_report_detail_id', $detailId)->first();
        if (! $record) {
            $record = DB::table('bcs_records')
                ->where('carabao_id', $animal->id)
                ->where('cooperative_id', $cooperativeId)
                ->where('registry_number', $animal->registry_number)
                ->whereDate('record_date', $monitoringDate)
                ->where('body_condition_score', $score)
                ->whereNull('monitoring_report_detail_id')
                ->orderBy('id')->first();
        }

        $sourceData = $record ? json_decode((string) $record->source_data, true) : [];
        if (! is_array($sourceData)) {
            $sourceData = $record && $record->source_data ? ['original_source_data' => $record->source_data] : [];
        }
        $sourceData['monitoring_report_id'] = $reportId;
        $sourceData['monitoring_report_detail_id'] = $detailId;
        $values = [
            'cooperative_id' => $cooperativeId,
            'carabao_id' => $animal->id,
            'registry_number' => $animal->registry_number,
            'record_date' => $monitoringDate,
            'body_condition_score' => $score,
            'monitoring_report_detail_id' => $detailId,
            'source_data' => json_encode($sourceData, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ];

        if ($record) {
            DB::table('bcs_records')->where('id', $record->id)->update($values);
        } else {
            DB::table('bcs_records')->insert($values + ['created_at' => now()]);
        }
    }

    private function unlinkBcsRecord(int $detailId): void
    {
        $record = DB::table('bcs_records')->where('monitoring_report_detail_id', $detailId)->first();
        if (! $record) return;

        $sourceData = json_decode((string) $record->source_data, true);
        if (is_array($sourceData)) {
            unset($sourceData['monitoring_report_id'], $sourceData['monitoring_report_detail_id']);
            $sourceData = json_encode($sourceData, JSON_UNESCAPED_UNICODE);
        } else {
            $sourceData = $record->source_data;
        }

        DB::table('bcs_records')->where('id', $record->id)->update([
            'monitoring_report_detail_id' => null,
            'source_data' => $sourceData,
            'updated_at' => now(),
        ]);
    }

    private function syncDestination(object $detail, object $animal, ?string $specification, array &$data, string $monitoringDate, int $reportId, array $heldSeriesByYear): array
    {
        $module = $specification ? (self::SPECIFICATIONS[$specification] ?? null) : null;
        $pending = [
            'destination_module' => $module,
            'monitoring_status' => 'pending',
        ];
        if (! $specification || ! $module) return $pending;
        if (in_array($specification, ['calf_monitoring', 'breeding'], true)) {
            abort_unless(in_array(mb_strtolower(trim((string) $animal->sex)), ['female', 'f'], true), 422,
                'Calf Monitoring and Breeding are available only for female animals.');
        }
        $sourceData = ['monitoring_report_id' => $reportId, 'monitoring_detail_id' => $detail->id, 'monitoring_specification' => $specification, 'monitoring_fields' => $data];

        if ($specification === 'nature_of_exit') {
            $savedExitId = $detail->destination_module === $module ? $detail->destination_record_id : null;
            $recordId = AnimalExitRecord::save($animal->id, $data, [
                'cooperative_id' => $animal->cooperative_id ?: $animal->farmer_cooperative_id,
                'farmer_name' => $detail->farmer_name ?: null,
                'registry_number' => $animal->registry_number ?: $animal->animal_id,
            ], $savedExitId ? (int) $savedExitId : null);
            abort_if($recordId === null, 422, 'An exit of this type is already recorded for this animal on that date.');

            return ['destination_module' => $module, 'destination_record_id' => $recordId, 'destination_inventory_id' => null, 'monitoring_status' => 'completed'];
        }

        if ($specification === 'dry_off') {
            if (($data['dry_off_confirmed'] ?? null) !== 'Yes' || empty($data['dry_off_date'])) return $pending;
            $data['service_type'] = 'Dry-off Confirmed';
            $lastCalving = DB::table('calves')->where('dam_id', $animal->id)->whereDate('birth_date', '<=', $data['dry_off_date'])
                ->where(fn ($query) => $query->whereNull('birth_outcome')->orWhere('birth_outcome', '<>', 'Abortion'))->max('birth_date');
            $recordedCalving = DB::table('mating_records')->where('carabao_id', $animal->id)->whereNotNull('actual_calving_date')
                ->whereDate('actual_calving_date', '<=', $data['dry_off_date'])->max('actual_calving_date');
            if ($recordedCalving && (! $lastCalving || $recordedCalving > $lastCalving)) $lastCalving = $recordedCalving;
            if (Schema::hasTable('fhpr_records') && Schema::hasColumn('fhpr_records', 'present_calving_date')) {
                $fhprCalving = DB::table('fhpr_records')->where('carabao_id', $animal->id)->whereNotNull('present_calving_date')
                    ->whereDate('present_calving_date', '<=', $data['dry_off_date'])->max('present_calving_date');
                if ($fhprCalving && (! $lastCalving || $fhprCalving > $lastCalving)) $lastCalving = $fhprCalving;
            }
            $daysInMilk = $lastCalving
                ? (int) max(0, \Carbon\Carbon::parse($lastCalving)->startOfDay()->diffInDays(\Carbon\Carbon::parse($data['dry_off_date'])->startOfDay(), false))
                : null;
            $fields = [
                'carabao_id' => $animal->id,
                'test_date' => $monitoringDate,
                'dryoff_date' => $data['dry_off_date'],
                'days_in_milk' => $daysInMilk,
                'registry_number' => $animal->registry_number,
                'remarks' => trim(implode(' · ', array_filter([$data['findings'] ?? null, $data['remarks'] ?? $detail->remarks]))) ?: null,
                'source_data' => json_encode($sourceData + ['dry_off_confirmed' => true], JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ];
            $existingId = $detail->destination_module === 'MTD' ? $detail->destination_record_id : null;
            if ($existingId && DB::table('mtd_records')->where('id', $existingId)->exists()) {
                DB::table('mtd_records')->where('id', $existingId)->update($fields);
                $recordId = (int) $existingId;
            } else {
                $recordId = (int) DB::table('mtd_records')->insertGetId($fields + ['created_at' => now()]);
            }
            return ['destination_module' => 'MTD', 'destination_record_id' => $recordId, 'destination_inventory_id' => null, 'monitoring_status' => 'completed'];
        }

        if ($specification === 'calf_monitoring') {
            $birthDate = $data['date_of_birth'] ?? null;
            $outcome = $data['birth_outcome'] ?? null;
            $sex = $data['sex'] ?? null;
            if (! $birthDate || ! $outcome || ($outcome === 'Live Birth' && ! $sex)) return $pending;
            $automaticCalf = (bool) ($data['automatic_calf'] ?? false);
            if ($automaticCalf) {
                $sireId = trim((string) ($data['sire_id'] ?? ''));
                abort_if($sireId === '', 422, 'Enter a Sire / Bull ID or choose Unknown sire.');
                [$data['breed'], $data['sire_id']] = CalfBreedSeries::resolveParentage($animal->breed, $sireId, matingMethod: $data['mating_method'] ?? null);
            }
            $calfId = trim((string) ($data['calf_id'] ?? ''));
            $matchingCalf = null;
            if ($detail->destination_module === $module && $detail->destination_record_id) {
                $matchingCalf = DB::table('calves')->where('id', $detail->destination_record_id)->first();
            }
            if (! $matchingCalf && $calfId === '') $matchingCalf = DB::table('calves')->where('dam_id', $animal->id)->where('birth_date', $birthDate)->where('sex', $sex)->first();
            if ($calfId === '' && $matchingCalf?->calf_animal_id) $calfId = (string) $matchingCalf->calf_animal_id;
            if ($calfId === '' && $outcome === 'Live Birth') {
                $existingChild = DB::table('carabaos')->where('dam_id', $animal->animal_id)->where('birth_date', $birthDate)->where('sex', $sex)->first();
                if ($existingChild) $calfId = (string) $existingChild->animal_id;
            }
            $selectedSeries = isset($data['registry_series']) ? (int) $data['registry_series'] : null;
            unset($data['registry_series']);
            abort_if($selectedSeries !== null && (! $automaticCalf || $outcome !== 'Live Birth' || $calfId !== ''), 422,
                'Series selection is available when assigning a new Calf ID for a live birth.');
            if ($calfId === '' && $automaticCalf) {
                if ($outcome === 'Live Birth') {
                    $cooperativeCode = DB::table('monitoring_reports as report')->join('cooperatives as cooperative', 'cooperative.id', '=', 'report.cooperative_id')
                        ->where('report.id', $reportId)->value('cooperative.cooperative_code');
                    $herdCode = CooperativeReportingCounts::calfHerdCode($cooperativeCode, $data['herd_code'] ?? null,
                        $animal->farmer_id, $animal->registry_number ?: $animal->animal_id);
                    $heldSeries = $heldSeriesByYear[date('Y', strtotime($birthDate))] ?? [];
                    $calfId = CalfRegistryId::next($data['breed'], $herdCode, $birthDate, $selectedSeries, $heldSeries);
                } else {
                    $series = CalfBreedSeries::forBreed($data['breed']) ?? '6';
                    $eventCode = $outcome === 'Stillbirth' ? 'SB' : 'AB';
                    $year = substr((string) ($data['reported_year'] ?? date('Y', strtotime($birthDate))), -2);
                    $motherId = preg_replace('/\s+/', '-', trim((string) ($animal->animal_id ?: $animal->registry_number ?: $animal->id)));
                    $eventId = "$series-$eventCode-$year-$motherId";
                    if (! DB::table('calves')->where('calf_animal_id', $eventId)->exists()) $calfId = $eventId;
                }
            }
            if ($calfId === '') $calfId = 'CALF-'.date('Y', strtotime($birthDate)).'-'.strtoupper(Str::random(8));
            $data['calf_id'] = $calfId;
            $calfStatus = $data['calf_status'] ?? match ($outcome) {'Stillbirth' => 'Dead', 'Abortion' => 'Not Applicable', default => 'Live'};
            $calfFields = [
                'calf_animal_id' => $calfId, 'sire_id' => $data['sire_id'] ?? null, 'birth_date' => $birthDate, 'sex' => $sex,
                'birth_weight' => $data['birth_weight'] ?? null, 'monitoring_date' => $data['monitored_date'] ?? $monitoringDate, 'birth_outcome' => $outcome,
                'animal_status' => $calfStatus, 'calf_findings' => $data['findings'] ?? null,
                'remarks' => $data['remarks'] ?? $detail->remarks, 'updated_at' => now(),
            ];
            $calf = $matchingCalf;
            if (! $calf) $calf = DB::table('calves')->where('calf_animal_id', $calfId)->first();
            if (! $calf) $calf = DB::table('calves')->where('dam_id', $animal->id)->where('birth_date', $birthDate)->where('sex', $sex)->first();
            if ($calf) {
                DB::table('calves')->where('id', $calf->id)->update($calfFields);
                $calfRecordId = (int) $calf->id;
            } else {
                $calfRecordId = DB::table('calves')->insertGetId($calfFields + ['dam_id' => $animal->id, 'created_at' => now()]);
            }

            $inventoryId = $detail->destination_inventory_id ? (int) $detail->destination_inventory_id : null;
            if ($outcome === 'Live Birth') {
                $locations = $automaticCalf ? array_intersect_key($data, array_flip(['province', 'municipality', 'barangay'])) : [];
                $child = DB::table('carabaos')->where('animal_id', $calfId)->first();
                if (! $child) {
                    $cooperativeId = $animal->cooperative_id ?: $animal->farmer_cooperative_id;
                    $cooperative = DB::table('cooperatives')->find($cooperativeId);
                    $inventoryId = DB::table('carabaos')->insertGetId(CalfInventoryDetails::forBirth($calfId, $cooperative, $animal, $locations) + $locations + [
                        'animal_id' => $calfId, 'farmer_id' => $animal->farmer_id,
                        'cooperative_id' => $cooperativeId,
                        'animal_name' => $data['animal_name'] ?? null, 'sex' => $sex,
                        'breed' => $data['breed'] ?? $animal->breed, 'classification' => $sex === 'Male' ? 'Male Calf' : 'Female Calf',
                        'birth_date' => $birthDate, 'status' => $calfStatus, 'sire_id' => $data['sire_id'] ?? null,
                        'dam_id' => $animal->animal_id, 'dam_name' => $animal->animal_name,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                } else {
                    abort_unless((string) $child->dam_id === (string) $animal->animal_id, 422, 'Calf ID is already assigned to another dam.');
                    $inventoryId = (int) $child->id;
                    DB::table('carabaos')->where('id', $inventoryId)->update($locations + [
                        'sex' => $sex, 'breed' => $data['breed'] ?? $animal->breed, 'birth_date' => $birthDate,
                        'status' => $calfStatus, 'sire_id' => $data['sire_id'] ?? null, 'updated_at' => now(),
                    ]);
                }
            }
            return ['destination_module' => $module, 'destination_record_id' => $calfRecordId, 'destination_inventory_id' => $inventoryId, 'monitoring_status' => 'completed'];
        }

        if ($specification === 'breeding') {
            if (isset($data['months_record_id'])) {
                $id = MatingSave::updateMonths($animal, $animal->cooperative_id ?: $animal->farmer_cooperative_id, $data);
                return ['destination_module' => $module, 'destination_record_id' => is_numeric($id) ? (int) $id : null,
                    'destination_inventory_id' => null, 'monitoring_status' => 'completed'];
            }
            if ($data['pd_only'] ?? false) {
                $semenId = trim($data['semen_id'] ?? '');
                $data['semen_id'] = $semenId === '' ? 'Unknown' : $semenId;
                return ['destination_module' => $module, 'destination_record_id' => null, 'destination_inventory_id' => null, 'monitoring_status' => 'completed'];
            }
            $breedingDate = $data['breeding_date'] ?? null;
            $method = $data['method'] ?? null;
            if (! $breedingDate || ! $method) return $pending;
            $bull = ! empty($data['semen_bull_id']) ? DB::table('semen_bulls')->where('id', $data['semen_bull_id'])->first() : null;
            $existingId = $detail->destination_module === $module ? $detail->destination_record_id : null;
            $requestedId = $data['existing_mating_id'] ?? null;
            if ($requestedId) {
                abort_if($existingId && (int) $existingId !== (int) $requestedId, 422, 'This monitoring service already links to another mating record.');
                $existingId = $requestedId;
            }
            $reportCooperativeId = $existingId ? DB::table('monitoring_reports')->where('id', $reportId)->value('cooperative_id') : null;
            $bullCode = $bull?->bull_id ?: ($data['bull_id'] ?? null);
            $existing = MatingSave::target($animal, $reportCooperativeId ?? $animal->cooperative_id ?? $animal->farmer_cooperative_id,
                $existingId, $breedingDate, $method, $bullCode, $bull?->id);
            if ($existingId && !$existing) {
                MatingSave::resetDiagnosis($data);
                $sourceData['monitoring_fields'] = $data;
            }
            $recordDate = $data['record_date'] ?? $monitoringDate;
            $sourceData['record_date'] = $recordDate;
            $sourceData['monitoring_date'] = $recordDate;
            $sourceData['estrus_type'] = $data['estrus_type'] ?? null;
            $sourceData['ai_technician'] = $data['technician'] ?? null;
            $sourceData['pregnancy_status'] = $data['pregnancy_status'] ?? null;
            $recordFields = [
                'carabao_id' => $animal->id, 'cooperative_id' => $animal->cooperative_id ?: $animal->farmer_cooperative_id,
                'registry_number' => $animal->registry_number, 'mating_date' => $breedingDate,
                'mating_type' => $method === 'AI' ? 'AI' : 'NM', 'bull_id' => $bullCode,
                'semen_bull_id' => $bull?->id, 'technician' => $method === 'AI' || ($data['mating_form'] ?? false) ? ($data['technician'] ?? null) : null,
                'pregnancy_check_date' => $data['pd_date'] ?? null,
                'pregnancy_result' => match ($data['pregnancy_status'] ?? null) {'Pregnant' => 'Positive', 'Not Pregnant' => 'Negative', 'Inconclusive' => 'Inconclusive', 'Under Observation' => 'Under Observation', default => ($data['mating_form'] ?? false) ? 'Pending' : null},
                'expected_calving_date' => $data['expected_calving'] ?? null,
                'remarks' => trim(implode(' · ', array_filter([$data['natural_mating_details'] ?? null, $data['findings'] ?? null, $data['remarks'] ?? $detail->remarks]))) ?: null,
                'source_data' => json_encode($sourceData + ['semen_used' => $data['semen_used'] ?? null, 'pregnancy_months' => $data['pregnancy_months'] ?? null], JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ];
            if ($data['mating_form'] ?? false) $recordFields['actual_calving_date'] = $data['actual_calving'] ?? null;
            if ($existing) {
                $previousSource = json_decode((string) $existing->source_data, true) ?: [];
                $recordFields['source_data'] = json_encode(array_replace($previousSource, json_decode($recordFields['source_data'], true)), JSON_UNESCAPED_UNICODE);
                DB::table('mating_records')->where('id', $existing->id)->update($recordFields);
                $recordId = (int) $existing->id;
            } else {
                $recordId = DB::table('mating_records')->insertGetId($recordFields + ['created_at' => now()]);
            }
            return ['destination_module' => $module, 'destination_record_id' => $recordId, 'destination_inventory_id' => null, 'monitoring_status' => 'completed'];
        }

        if ($specification === 'health_nutrition') {
            $category = 'health_nutrition';
            $services = $this->selectedHealthServices($data['services'] ?? []);
            if ($data['activity_form'] ?? false) {
                $data['no_of_visits_monitored'] = 1;
                $data['no_of_treatments'] = count($services);
                $sourceData['monitoring_fields'] = $data;
            }
            $serviceSummary = collect($services)->map(function ($service) {
                $name = $service['type'] === 'Other Services' ? $service['other_service_name'] : $service['type'];
                $dosage = $service['dosage_ml'] !== null ? $service['dosage_ml'].' mL' : null;
                return trim(implode(' — ', array_filter([$name, $dosage, $service['bolus_number'], $service['remarks']], fn ($value) => filled($value))));
            })->values()->all();
            $healthStatus = trim((string) ($data['health_status'] ?? '')) ?: ($services ? 'Services Provided' : null);
            if (empty($healthStatus) && $services === []) return $pending;
            $findings = trim(implode(' · ', array_filter([
                $data['symptoms'] ?? null, $data['findings'] ?? null, $data['body_condition'] ?? null,
            ])));
            $recordFields = [
                'carabao_id' => $animal->id, 'cooperative_id' => $animal->cooperative_id ?: $animal->farmer_cooperative_id,
                'registry_number' => $animal->registry_number, 'monitoring_date' => ($data['activity_form'] ?? false) ? $data['monitoring_date'] : $monitoringDate,
                'health_status' => $healthStatus, 'findings' => $findings ?: null,
                'treatment' => trim(implode(' · ', array_filter([$data['treatment'] ?? null, $data['medication'] ?? null]))) ?: null,
                'follow_up_date' => $data['follow_up_date'] ?? null, 'record_category' => $category,
                'remarks' => $data['remarks'] ?? $detail->remarks,
                'source_data' => json_encode($sourceData + [
                    'record_category' => $category, 'recommendations' => $data['recommendations'] ?? null,
                'services' => $services, 'services_display' => $serviceSummary,
                'health_activity' => ['no_of_visits_monitored' => ($data['no_of_visits_monitored'] ?? '') !== '' ? (int) $data['no_of_visits_monitored'] : null, 'no_of_treatments' => ($data['no_of_treatments'] ?? '') !== '' ? (int) $data['no_of_treatments'] : null],
                ], JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ];
            $existingId = $detail->destination_module === $module ? $detail->destination_record_id : null;
            $previous = $existingId ? DB::table('health_records')->where('id', $existingId)->lockForUpdate()->first(['carabao_id', 'source_data']) : null;
            $previousSource = $previous ? json_decode((string) $previous->source_data, true) : [];
            $previousServices = (int) ($previous->carabao_id ?? 0) === (int) $animal->id ? ($previousSource['services'] ?? []) : [];
            InventoryBolusApplication::sync((int) $animal->id, $services, $previousServices);
            if ($previous) {
                DB::table('health_records')->where('id', $existingId)->update($recordFields);
                $recordId = (int) $existingId;
            } else {
                $recordId = DB::table('health_records')->insertGetId($recordFields + ['created_at' => now()]);
            }
            return ['destination_module' => $module, 'destination_record_id' => $recordId, 'destination_inventory_id' => null, 'monitoring_status' => 'completed'];
        }

        return $pending;
    }
}
