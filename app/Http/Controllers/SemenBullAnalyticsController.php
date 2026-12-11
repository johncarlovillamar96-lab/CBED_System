<?php

namespace App\Http\Controllers;

use App\Support\ModuleAnalytics;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SemenBullAnalyticsController extends Controller
{
    public function show()
    {
        $cooperatives = DB::table('cooperatives')->orderBy('cooperative_name')->get(['id', 'cooperative_name']);
        $initialBulls = null;
        try {
            $initialBulls = $this->registry();
        } catch (QueryException $error) {
            report($error);
        }

        return view('semen-bull', compact('cooperatives', 'initialBulls'));
    }

    public function index(Request $request)
    {
        if (! $request->boolean('analytics')) {
            return $this->registry();
        }

        $filters = $request->validate(['cooperative_id' => ['nullable', 'integer', 'min:1']]);
        $positive = "LOWER(TRIM(record.pregnancy_result)) = 'positive'";
        $mating = DB::table('mating_records as record')->whereNotNull('record.semen_bull_id')
            ->whereRaw("LOWER(TRIM(record.mating_type)) IN ('ai', 'artificial insemination')");
        $usage = DB::table('semen_usage as usage')
            ->leftJoin('carabaos as animal', 'animal.id', '=', 'usage.carabao_id')
            ->leftJoin('farmers as farmer', 'farmer.id', '=', 'animal.farmer_id');
        if (isset($filters['cooperative_id'])) {
            $mating->where('record.cooperative_id', $filters['cooperative_id']);
            $usage->whereRaw('COALESCE(animal.cooperative_id, farmer.cooperative_id) = ?', [$filters['cooperative_id']]);
        }
        ModuleAnalytics::period($mating, $request, 'record.mating_date');
        ModuleAnalytics::period($usage, $request, 'usage.used_date');

        return [
            'outcomes' => $mating->selectRaw("record.semen_bull_id, COUNT(*) as attempts,
                SUM(CASE WHEN $positive THEN 1 WHEN record.pregnancy_result IS NOT NULL THEN 0 END) as positive,
                SUM(CASE WHEN LOWER(TRIM(record.pregnancy_result)) = 'negative' THEN 1 WHEN record.pregnancy_result IS NOT NULL THEN 0 END) as negative")
                ->groupBy('record.semen_bull_id')->get()->keyBy('semen_bull_id'),
            'usage' => $usage->selectRaw('usage.semen_bull_id, SUM(usage.quantity_used) as quantity')
                ->groupBy('usage.semen_bull_id')->pluck('quantity', 'usage.semen_bull_id'),
        ];
    }

    private function registry(): \Illuminate\Support\Collection
    {
        return DB::table('semen_bulls')->orderBy('bull_name')->orderBy('id')->get();
    }
}
