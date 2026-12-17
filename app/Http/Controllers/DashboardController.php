<?php

namespace App\Http\Controllers;

use App\Support\InventoryClassification;
use App\Support\MilkProductionRecords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    private const MALE_CLASSIFICATIONS = ['Male Calf', 'Yearling Bull', 'Junior Bull', 'Senior Bull'];
    private const FEMALE_CLASSIFICATIONS = [
        'femalecalf' => 'Female Calf',
        'yearlingheifer' => 'Yearling Heifer',
        'heifer' => 'Heifer',
        'heiferpregnant' => 'Heifer Pregnant',
        'cowlactating' => 'Cow Lactating',
        'cowlactatingpregnant' => 'Cow Lactating Pregnant',
        'cowdry' => 'CowDry',
        'cowdrypregnant' => 'CowDryPregnant',
    ];

    public function index(Request $request)
    {
        $tables = [
            'farmers',
            'cooperatives',
            'carabaos',
            'mating_records',
            'calves',
            'milk_records',
            'health_records',
        ];

        $schema = Schema::getFacadeRoot();
        $available = array_fill_keys($schema->getTableListing($schema->getCurrentSchemaName(), schemaQualified: false), true);
        $counts = array_fill_keys($tables, 0);
        $countQueries = null;
        foreach ($tables as $table) {
            if (! isset($available[$table]) || $table === 'carabaos') {
                continue;
            }
            $query = DB::table($table)->selectRaw('? AS source_table, COUNT(*) AS total', [$table]);
            if ($countQueries === null) {
                $countQueries = $query;
            } else {
                $countQueries->unionAll($query);
            }
        }
        foreach ($countQueries?->get() ?? [] as $count) {
            $counts[$count->source_table] = (int) $count->total;
        }
        $currentYear = now('Asia/Manila')->year;
        $milkYear = $currentYear;
        $milkYears = collect([$currentYear]);
        $cooperativeMilk = collect();
        $monthlyMilk = array_fill(0, 12, null);
        if (isset($available['milk_records'])) {
            $milkYearsQuery = DB::table('milk_records');
            $milkYears = $milkYearsQuery
                ->whereNotNull('record_date')
                ->whereNotNull('total_liters')
                ->selectRaw(\App\Support\ModuleAnalytics::datePart($milkYearsQuery, 'YEAR', 'record_date').' as production_year')
                ->distinct()
                ->pluck('production_year')
                ->map(fn ($year) => (int) $year)
                ->push($currentYear)
                ->unique()
                ->sortDesc()
                ->values();

            $requestedYear = $request->query('milk_year');
            if (in_array($requestedYear, $milkYears->map(fn ($year) => (string) $year)->all(), true)) {
                $milkYear = (int) $requestedYear;
            }

            $milkRecords = MilkProductionRecords::query()
                ->where('record.record_date', '>=', sprintf('%04d-01-01', $milkYear))
                ->where('record.record_date', '<', sprintf('%04d-01-01', $milkYear + 1))
                ->whereNotNull('record.total_liters');
            $cooperativeMilk = (clone $milkRecords)
                ->select('cooperative.cooperative_name')
                ->selectRaw('SUM(record.total_liters) as total_liters')
                ->groupBy('cooperative.id', 'cooperative.cooperative_name')
                ->orderByRaw('CASE WHEN cooperative.id IS NULL THEN 1 ELSE 0 END')
                ->orderBy('cooperative.cooperative_name')
                ->get();
            $productionMonth = \App\Support\ModuleAnalytics::datePart($milkRecords, 'MONTH', 'record.record_date');
            foreach ($milkRecords->selectRaw("$productionMonth as production_month, SUM(record.total_liters) as total_liters")
                ->groupByRaw($productionMonth)->get() as $month) {
                $monthlyMilk[(int) $month->production_month - 1] = (float) $month->total_liters;
            }
        }
        $milkTotal = $cooperativeMilk->sum('total_liters');

        $animalSummary = [
            'live' => 0, 'dead' => 0, 'out' => 0, 'culled' => 0, 'transfer' => 0,
            'pregnant' => 0, 'breedable' => 0, 'lactating' => 0, 'dry' => 0,
            'parity' => 0, 'animals' => 0, 'parity_0' => 0, 'parity_1' => 0,
            'parity_2' => 0, 'parity_3' => 0, 'parity_4_plus' => 0,
        ];
        $classificationSummary = [];
        $provincialSummary = [];
        $pregnancyMethods = ['AI' => 0, 'NM' => 0, 'Unknown' => 0];
        $pregnantAnimals = [];
        if (isset($available['carabaos'])) {
            $statusExpr = "LOWER(TRIM(COALESCE(status, '')))";
            $exitExpr = Schema::hasColumn('carabaos', 'nature_of_exit')
                ? "LOWER(TRIM(COALESCE(nature_of_exit, '')))"
                : "''";
            $effectiveExitExpr = "CASE WHEN {$statusExpr} = 'dead' OR {$exitExpr} = 'dead' THEN 'dead' WHEN {$exitExpr} <> '' THEN {$exitExpr} ELSE {$statusExpr} END";
            $totals = DB::table('carabaos')->selectRaw(
                'COUNT(*) AS animals,
                COUNT(CASE WHEN status = ? THEN 1 END) AS live,
                COUNT(CASE WHEN '.$effectiveExitExpr.' = \'dead\' THEN 1 END) AS dead,
                COUNT(CASE WHEN '.$effectiveExitExpr.' NOT IN (\'\', \'live\') THEN 1 END) AS out,
                COUNT(CASE WHEN '.$effectiveExitExpr.' LIKE \'cull%\' THEN 1 END) AS culled,
                COUNT(CASE WHEN '.$effectiveExitExpr.' LIKE \'transf%\' THEN 1 END) AS transfer,
                COUNT(CASE WHEN LOWER(lactation_status) LIKE ? THEN 1 END) AS lactating,
                COUNT(CASE WHEN LOWER(lactation_status) LIKE ? THEN 1 END) AS dry,
                COALESCE(SUM(parity), 0) AS parity,
                COUNT(CASE WHEN parity = 0 THEN 1 END) AS parity_0,
                COUNT(CASE WHEN parity = 1 THEN 1 END) AS parity_1,
                COUNT(CASE WHEN parity = 2 THEN 1 END) AS parity_2,
                COUNT(CASE WHEN parity = 3 THEN 1 END) AS parity_3,
                COUNT(CASE WHEN parity >= 4 THEN 1 END) AS parity_4_plus',
                ['Live', '%lactat%', '%dry%']
            )->first();
            $animalSummary = array_replace($animalSummary, array_map('intval', (array) $totals));
            $counts['carabaos'] = $animalSummary['animals'];

            $classificationSummary = DB::table('carabaos')
                ->get(['classification', 'sex'])
                ->map(function ($animal) {
                    $animal->classification = trim((string) $animal->classification);
                    $animal->sex = match (strtolower(trim((string) $animal->sex))) {
                        'm', 'male' => 'male',
                        'f', 'female' => 'female',
                        default => 'unknown',
                    };
                    if ($animal->sex === 'male') {
                        $animal->classification = match (preg_replace('/[^a-z]/', '', strtolower($animal->classification))) {
                            'malecalf' => 'Male Calf',
                            'yearlingbull' => 'Yearling Bull',
                            'juniorbull', 'jrbull' => 'Junior Bull',
                            'seniorbull', 'srbull' => 'Senior Bull',
                            default => '',
                        };
                    } elseif ($animal->sex === 'female') {
                        $key = preg_replace('/[^a-z]/', '', strtolower($animal->classification));
                        $animal->classification = self::FEMALE_CLASSIFICATIONS[$key] ?? $animal->classification;
                    }

                    return $animal;
                })
                ->reject(fn ($animal) => $animal->classification === '' || strcasecmp($animal->classification, 'Unclassified') === 0)
                ->groupBy(['sex', 'classification'])
                ->map(fn ($group) => $group->map(fn ($animals, $classification) => [
                    'classification' => $classification, 'total' => $animals->count(),
                ])->sortKeys()->sortByDesc('total')->values()->all());
            $maleCounts = array_column($classificationSummary->get('male', []), 'total', 'classification');
            $classificationSummary->put('male', array_map(fn ($label) => [
                'classification' => $label, 'total' => $maleCounts[$label] ?? 0,
            ], self::MALE_CLASSIFICATIONS));
            $femaleCounts = array_column($classificationSummary->get('female', []), 'total', 'classification');
            $femaleOrder = array_values(self::FEMALE_CLASSIFICATIONS);
            $classificationSummary->put('female', array_map(fn ($label) => [
                'classification' => $label, 'total' => $femaleCounts[$label] ?? 0,
            ], [...$femaleOrder, ...array_values(array_diff(array_keys($femaleCounts), $femaleOrder))]));

            $animals = InventoryClassification::breedingInventoryQuery()->addSelect('animal.id', 'animal.province');

            foreach ($animals->get() as $animal) {
                $province = trim((string) $animal->province);
                $province = match (preg_replace('/[^a-z]/', '', strtolower($province))) {
                    'aurora' => 'Aurora',
                    'bataan' => 'Bataan',
                    'bulacan' => 'Bulacan',
                    'nuevaecija', 'nuevaecjia', 'nuevaecijaprovince' => 'Nueva Ecija',
                    'pampanga' => 'Pampanga',
                    'tarlac' => 'Tarlac',
                    'zambales' => 'Zambales',
                    default => $province !== '' ? $province : 'Unknown Province',
                };
                $provincialSummary[$province] ??= [
                    'province' => $province,
                    'live' => 0,
                    'dead_or_out' => 0,
                    'breedable' => 0,
                    'pregnant' => 0,
                    'lactating' => 0,
                ];

                $status = strtolower(trim((string) ($animal->status ?? '')));
                $isLive = InventoryClassification::isLiveInInventorySummary($animal);
                if ($isLive) {
                    $provincialSummary[$province]['live']++;
                }
                if (in_array($status, ['dead', 'out'], true)) {
                    $provincialSummary[$province]['dead_or_out']++;
                }

                if ($isLive) {
                    $classification = preg_replace('/[\s_-]+/', '', strtolower(trim((string) ($animal->classification ?? ''))));
                    $isPregnant = str_contains($classification, 'pregnant');
                    if ($isPregnant) {
                        $animalSummary['pregnant']++;
                        $provincialSummary[$province]['pregnant']++;
                    $pregnantAnimals[] = $animal->id;
                    }

                    if (InventoryClassification::isLiveBreedableFemale($animal)) {
                        $animalSummary['breedable']++;
                        $provincialSummary[$province]['breedable']++;
                    }
                    if (in_array($classification, ['cowlactating', 'cowlactatingpregnant'], true)) {
                        $provincialSummary[$province]['lactating']++;
                    }
                }
            }

            ksort($provincialSummary, SORT_NATURAL | SORT_FLAG_CASE);
            $provincialSummary = array_values($provincialSummary);
        }

        $latestDiagnoses = collect();
        if ($pregnantAnimals !== [] && isset($available['mating_records'])) {
            $latestDiagnoses = DB::table('mating_records')
                ->whereIntegerInRaw('carabao_id', $pregnantAnimals)
                ->whereNotNull('pregnancy_check_date')
                ->where('pregnancy_check_date', '<=', now('Asia/Manila')->toDateString())
                ->orderByDesc('pregnancy_check_date')->orderByDesc('id')
                ->get(['carabao_id', 'mating_type', 'mating_date', 'pregnancy_check_date', 'pregnancy_result', 'actual_calving_date'])
                ->unique('carabao_id')->keyBy('carabao_id');
        }
        $lastBirths = collect();
        if ($latestDiagnoses->isNotEmpty() && isset($available['calves'])) {
            $lastBirths = DB::table('calves')->whereIntegerInRaw('dam_id', $pregnantAnimals)
                ->selectRaw('dam_id, MAX(birth_date) as latest_birth')->groupBy('dam_id')->pluck('latest_birth', 'dam_id');
        }
        foreach ($pregnantAnimals as $animalId) {
            $diagnosis = $latestDiagnoses->get($animalId);
            $method = 'Unknown';
            if ($diagnosis?->mating_date
                && $diagnosis->mating_date <= $diagnosis->pregnancy_check_date
                && ! $diagnosis->actual_calving_date
                && $lastBirths->get($animalId, '') <= $diagnosis->mating_date
                && in_array(strtolower(trim((string) $diagnosis->pregnancy_result)), ['+', 'positive', 'pregnant', 'p', 'yes'], true)) {
                $method = match (strtoupper(trim((string) $diagnosis->mating_type))) {
                    'AI', 'ARTIFICIAL INSEMINATION' => 'AI',
                    'N', 'NM', 'NS', 'NATURAL', 'NATURAL MATING', 'NATURAL SERVICE' => 'NM',
                    default => 'Unknown',
                };
            }
            $pregnancyMethods[$method]++;
        }

        return view('dashboard', compact(
            'counts', 'animalSummary', 'classificationSummary', 'provincialSummary',
            'milkTotal', 'milkYear', 'milkYears', 'cooperativeMilk', 'monthlyMilk', 'currentYear', 'pregnancyMethods',
        ));
    }
}
