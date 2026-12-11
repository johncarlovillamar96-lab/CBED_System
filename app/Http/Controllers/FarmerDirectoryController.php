<?php

namespace App\Http\Controllers;

use App\Support\TablePagination;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FarmerDirectoryController extends Controller
{
    private const LOCATIONS = ['region', 'province', 'municipality', 'barangay'];

    public function data(Request $request)
    {
        $query = DB::table('farmers as farmer')
            ->leftJoin('cooperatives as cooperative', 'cooperative.id', '=', 'farmer.cooperative_id');

        if ($request->query('directory') !== '1') {
            $cooperatives = DB::table('cooperatives')->get()->keyBy('id');

            return DB::table('farmers')->orderBy('last_name')->get()->map(function ($farmer) use ($cooperatives) {
                $farmer->cooperative_record = $cooperatives->get($farmer->cooperative_id);

                return $farmer;
            });
        }

        $filters = $request->validate([
            'search' => 'nullable|string|max:200',
            'region' => 'nullable|string|max:255',
            'province' => 'nullable|string|max:255',
            'municipality' => 'nullable|string|max:255',
            'barangay' => 'nullable|string|max:255',
            'cooperative' => 'nullable|integer',
            'sex' => 'nullable|in:Male,Female',
            'animals' => 'nullable|in:with,without',
            'year' => 'nullable|digits:4',
            'quarter' => 'nullable|integer|between:1,4',
            'month' => 'nullable|integer|between:1,12',
            'dateFrom' => 'nullable|date_format:Y-m-d',
            'dateTo' => 'nullable|date_format:Y-m-d',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|in:'.implode(',', TablePagination::SIZES),
            'direction' => 'nullable|in:asc,desc',
            'sort' => 'nullable|string',
            'export' => 'nullable|in:1',
            'analytics' => 'nullable|in:1',
        ]);
        $date = Schema::hasColumn('farmers', 'registration_date')
            ? "COALESCE(NULLIF(farmer.registration_date, ''), farmer.created_at)"
            : 'farmer.created_at';
        $postgres = DB::getDriverName() === 'pgsql';
        $dateText = $postgres ? "CAST($date AS text)" : $date;
        $region = "CASE WHEN LOWER(TRIM(farmer.region)) IN ('3', '6th', 'iii', 'lll') THEN 'III' ELSE farmer.region END";
        $animals = fn (Builder $animals) => $animals->selectRaw('1')->from('carabaos')
            ->whereColumn('carabaos.farmer_id', 'farmer.id')
            ->whereRaw("TRIM(carabaos.registry_number) <> ''");

        $matching = clone $query;
        $locations = DB::table('farmers as farmer');
        $options = [];
        foreach (self::LOCATIONS as $field) {
            $column = DB::raw("TRIM(farmer.{$field})");
            if (empty($filters['export'])) {
                $options[$field] = (clone $locations)->where($column, '<>', '')
                    ->selectRaw("TRIM(farmer.{$field}) as label")->distinct()->orderBy('label')->pluck('label');
            }
            if (isset($filters[$field])) {
                $hasMunicipality = $field === 'municipality' && $filters[$field] === '__has_municipality__';
                $operator = $hasMunicipality ? '<>' : '=';
                $value = $hasMunicipality ? '' : $filters[$field];
                $locations->where($column, $operator, $value);
                $matching->where($column, $operator, $value);
            }
        }

        foreach (preg_split('/\s+/u', trim($filters['search'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $term) {
            $pattern = '%'.strtr(mb_strtolower($term), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $matching->where(function (Builder $search) use ($pattern) {
                foreach (['first_name', 'middle_name', 'last_name', 'farmer_code', 'cell_number', 'sex', 'civil_status',
                    'position', 'occupation', 'spouse_name', 'spouse_occupation', 'district', ...self::LOCATIONS] as $field) {
                    $search->orWhereRaw("LOWER(farmer.{$field}) LIKE ? ESCAPE '!'", [$pattern]);
                }
                $search->orWhereRaw("LOWER(cooperative.cooperative_name) LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        $matching->when($filters['cooperative'] ?? null, fn ($q, $id) => $q->where('farmer.cooperative_id', $id))
            ->when($filters['sex'] ?? null, fn ($q, $sex) => $q->whereRaw('LOWER(TRIM(farmer.sex)) = ?', [strtolower($sex)]))
            ->when($filters['year'] ?? null, fn ($q, $year) => $q->whereRaw("SUBSTR({$dateText}, 1, 4) = ?", [$year]))
            ->when($filters['month'] ?? null, fn ($q, $month) => $q->whereRaw("SUBSTR({$dateText}, 6, 2) = ?", [sprintf('%02d', $month)]))
            ->when($filters['quarter'] ?? null, fn ($q, $quarter) => $q->whereBetween(DB::raw("SUBSTR({$dateText}, 6, 2)"), [
                sprintf('%02d', $quarter * 3 - 2), sprintf('%02d', $quarter * 3),
            ]))
            ->when($filters['dateFrom'] ?? null, fn ($q, $from) => $q->whereDate(DB::raw($date), '>=', $from))
            ->when($filters['dateTo'] ?? null, fn ($q, $to) => $q->whereDate(DB::raw($date), '<=', $to));

        if (isset($filters['animals'])) {
            $matching->whereExists($animals, not: $filters['animals'] === 'without');
        }

        $direction = $filters['direction'] ?? 'asc';
        $sort = $filters['sort'] ?? 'name';
        $sortFields = [
            'id' => 'farmer.id', 'sex' => 'farmer.sex', 'birthday' => 'farmer.birthday', 'age' => 'farmer.birthday',
            'civil_status' => 'farmer.civil_status', 'position' => 'farmer.position', 'barangay' => 'farmer.barangay',
            'municipality' => 'farmer.municipality', 'province' => 'farmer.province', 'district' => 'farmer.district',
            'region' => DB::raw($region), 'cooperative' => 'cooperative.cooperative_name', 'registration' => DB::raw($date),
        ];
        if (isset($sortFields[$sort])) {
            $matching->orderBy($sortFields[$sort], $sort === 'age' ? ($direction === 'asc' ? 'desc' : 'asc') : $direction);
        } else {
            $comma = $postgres ? "STRPOS(farmer.last_name, ',')" : "INSTR(farmer.last_name, ',')";
            $legacyName = "COALESCE(TRIM(farmer.first_name), '') = '' AND {$comma} > 0";
            $surname = "CASE WHEN {$legacyName} THEN SUBSTR(farmer.last_name, 1, {$comma} - 1) ELSE farmer.last_name END";
            $givenName = "CASE WHEN {$legacyName} THEN SUBSTR(farmer.last_name, {$comma} + 1) ELSE farmer.first_name END";
            foreach ([$surname, $givenName, 'farmer.middle_name'] as $namePart) {
                $matching->orderBy(DB::raw("LOWER(TRIM(COALESCE({$namePart}, '')))"), $direction);
            }
        }
        $matching->orderBy('farmer.id');
        $columns = ['farmer.*', 'cooperative.cooperative_name as cooperative',
            DB::raw("{$date} as directory_registration_date"), DB::raw("{$region} as directory_region")];

        if (isset($filters['export'])) {
            return response()->json(['farmers' => $matching->get($columns)]);
        }

        $perPage = (int) ($filters['per_page'] ?? TablePagination::DEFAULT_SIZE);
        $total = (clone $matching)->reorder()->count();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($pages, (int) ($filters['page'] ?? 1));
        $response = [
            'farmers' => $matching->forPage($page, $perPage)->get($columns),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'options' => $options,
        ];

        if (isset($filters['analytics'])) {
            $sex = DB::table('farmers')->selectRaw('LOWER(TRIM(sex)) as category, COUNT(*) as total')
                ->groupBy('category')->get()->pluck('total', 'category');
            $provinces = DB::table('farmers')->selectRaw("NULLIF(TRIM(province), '') as label, COUNT(*) as total")
                ->groupBy('label')->orderByDesc('total')->orderBy('label')->get();
            $response['analytics'] = [
                'total' => $sex->sum(),
                'male' => (int) ($sex['male'] ?? 0),
                'female' => (int) ($sex['female'] ?? 0),
                'registered' => (clone $query)->whereExists($animals)->count(),
                'cooperatives' => (clone $query)->selectRaw('cooperative.id, cooperative.cooperative_name as label, COUNT(*) as total')
                    ->groupBy('cooperative.id', 'cooperative.cooperative_name')->orderByDesc('total')->orderBy('label')->orderBy('cooperative.id')->get(),
                'provinces' => $provinces,
            ];
            $response['years'] = (clone $query)->whereNotNull(DB::raw($date))
                ->selectRaw("DISTINCT SUBSTR({$dateText}, 1, 4) as year")->orderByDesc('year')->pluck('year');
        }

        return response()->json($response);
    }
}
