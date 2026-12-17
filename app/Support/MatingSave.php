<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class MatingSave
{
    // An older form may still post the previous pregnancy when a calf was
    // reported after the form opened. Never carry those values to a new service.
    public static function resetDiagnosis(array &$data): void
    {
        foreach (['existing_mating_id', 'pd_date', 'pd_result', 'pregnancy_status', 'pregnancy_months',
            'pd_technician', 'expected_calving', 'expected_calving_date', 'actual_calving', 'actual_calving_date'] as $key) {
            unset($data[$key]);
        }
    }

    // Both writers hold the dam lock through the insert/update. A second request
    // must see the first service before deciding whether it can insert another.
    public static function target(object $animal, int $cooperative, ?int $id, string $date,
        string $method, ?string $bull, ?int $bullId, bool $checkPending = false): ?object
    {
        $date = Carbon::parse($date)->toDateString();
        [$history, $latest] = self::history($animal, $cooperative);
        abort_if(self::locked($latest), 422, self::MESSAGE);
        $target = $id ? $history->firstWhere('id', $id) : null;
        abort_if($id && !$target, 422, 'The selected mating record no longer belongs to this animal.');

        $lastCalving = $history->pluck('calf_drop_report_date')->filter()->max();
        if ($lastCalving && $date >= $lastCalving && Carbon::parse($date)->lt(Carbon::parse($lastCalving)->addDays(45))) {
            abort(422, 'A new AI can be recorded starting 45 days after the reported birth.');
        }

        $resolved = ($latest->calf_drop_reported ?? false) || in_array(self::code($latest->pregnancy_result ?? null),
            ['-', 'N', 'NEGATIVE', 'NOT PREGNANT', 'NON-PREGNANT', 'NO'], true);
        $pending = $checkPending && !$resolved ? $history->filter(fn ($r) => in_array(self::code($r->pregnancy_result),
            ['', 'PENDING', 'NULL', 'N/A', 'NA', '?'], true)) : collect();
        if ($target || $pending->isNotEmpty()) {
            $birth = $history->max('calf_drop_report_date');
            if ($target && (($target->calf_drop_reported ?? false) ||
                ($birth && $target->mating_date && $target->mating_date < $birth && $date > $birth))) {
                abort_if($date <= $birth, 422,
                    'This mating already has a reported calf. Enter a new mating date after calving.');
                $target = null;
            }
            abort_if($pending->contains(fn ($r) => !$birth || !$r->mating_date || $r->mating_date >= $birth),
                422, 'Update the pending PD result for the selected animal before saving.');
        }

        $duplicate = $history->contains(fn ($r) => $r !== $target && $r->mating_date === $date
            && self::method($r->mating_type) === self::method($method)
            && (($bullId && (int) $r->semen_bull_id === $bullId) || self::code($r->bull_id) === self::code($bull)));
        abort_if($duplicate, 422, 'This animal already has a mating with the same date, method and bull.');

        return $target ? DB::table('mating_records')->find($target->id) : null;
    }

    public const MESSAGE = 'Animal is currently pregnant. Report the calf before entering a new mating; wait at least 45 days after calving.';

    private static function history(object $animal, int $cooperative): array
    {
        $dam = DB::table('carabaos')->where('id', $animal->id)->lockForUpdate()
            ->first(['id', 'animal_id', 'registry_number']);
        abort_unless($dam, 422, 'The selected animal is no longer available.');
        $codes = collect([$dam->animal_id, $dam->registry_number])->map(self::code(...))->filter()->unique();
        $history = DB::table('mating_records')
            ->where(fn ($q) => $q->where('carabao_id', $dam->id)
                ->orWhere(fn ($legacy) => $legacy->whereNull('carabao_id')->where('cooperative_id', $cooperative)
                    ->whereIn(DB::raw('UPPER(TRIM(registry_number))'), $codes)))
            ->orderBy('id')->lockForUpdate()
            ->get(['id', 'carabao_id', 'registry_number', 'mating_date', 'mating_type', 'bull_id', 'semen_bull_id',
                'pregnancy_result', 'pregnancy_check_date']);
        $diagnoses = DB::table('monitoring_report_details')
            ->where('carabao_id', $dam->id)
            ->whereIn('monitoring_report_id', DB::table('monitoring_reports')->select('id')->where('cooperative_id', $cooperative))
            ->whereLike('monitoring_data', '%"pd_only"%')
            ->get(['id', 'monitoring_specification', 'monitoring_data'])
            ->map(function ($detail) use ($dam) {
                $data = json_decode($detail->monitoring_data, true);
                $pd = $detail->monitoring_specification === 'breeding' ? $data : ($data['_additional_services']['breeding']['data'] ?? []);
                if (empty($pd['pd_only']) || empty($pd['pd_date'])) return null;
                return (object) ['id' => 'pd-'.$detail->id, 'carabao_id' => $dam->id, 'mating_date' => null,
                    'pregnancy_check_date' => $pd['pd_date'], 'pregnancy_result' => $pd['pregnancy_status'] ?? null];
            })->filter();
        $all = $history->concat($diagnoses);
        $all->each(function ($record) use ($dam) {
            $record->carabao_id ??= $dam->id;
            $record->animal_registry_id = $dam->animal_id;
            $record->registry_number ??= $dam->registry_number;
        });
        if ($all->contains(MatingCalfReports::positive(...))) {
            $mothers = $codes->merge($all->pluck('registry_number')->map(self::code(...)))->filter()->unique();
            MatingCalfReports::annotate($all,
                DB::table('calves')->where('dam_id', $dam->id)->get(['dam_id', 'birth_date']),
                DB::table('carabaos')->whereIn(DB::raw('UPPER(TRIM(dam_id))'), $mothers)
                    ->get(['dam_id as mother_id', 'birth_date']));
        }
        $latest = $all->sortByDesc(fn ($r) => [max($r->mating_date, $r->pregnancy_check_date),
            $r->pregnancy_check_date, str_starts_with((string) $r->id, 'pd-'), (int) str_replace('pd-', '', $r->id)])->first();
        return [$history, $latest];
    }

    private static function locked(?object $latest): bool
    {
        return $latest && MatingCalfReports::positive($latest) && ! $latest->calf_drop_reported;
    }

    public static function assertOpen(object $animal, int $cooperative): void
    {
        [, $latest] = self::history($animal, $cooperative);
        abort_if(self::locked($latest), 422, self::MESSAGE);
    }

    public static function updateMonths(object $animal, int $cooperative, array $data): string
    {
        [, $latest] = self::history($animal, $cooperative);
        $id = (string) $data['months_record_id'];
        abort_unless(self::locked($latest) && (string) $latest->id === $id, 422,
            'The pregnancy record has changed. Refresh the breeding history.');
        $months = (int) $data['pregnancy_months'];
        abort_unless($months >= 1 && $months <= 11, 422, 'Enter 1 to 11 months of pregnancy.');
        if (str_starts_with($id, 'pd-')) {
            $query = DB::table('monitoring_report_details')->where('id', substr($id, 3))->where('carabao_id', $animal->id);
            $detail = $query->lockForUpdate()->first();
            $source = json_decode($detail->monitoring_data, false, 512, JSON_THROW_ON_ERROR);
            $pd = $detail->monitoring_specification === 'breeding' ? $source : $source->_additional_services->breeding->data;
            $pd->pregnancy_months = $months;
            $query->update(['monitoring_data' => json_encode($source, JSON_THROW_ON_ERROR)]);
        } else {
            $query = DB::table('mating_records')->where('id', $id);
            $source = json_decode($query->value('source_data') ?? '{}', false, 512, JSON_THROW_ON_ERROR) ?? new \stdClass;
            if ($source === []) $source = new \stdClass;
            $key = isset($source->mating_api_fields) ? 'mating_api_fields' : 'monitoring_fields';
            if (($source->$key ?? null) === []) $source->$key = new \stdClass;
            $fields = $source->$key ?? $source;
            $fields->pregnancy_months = $months;
            if (isset($source->pregnancy_months)) $source->pregnancy_months = $months;
            $query->update(['source_data' => json_encode($source, JSON_THROW_ON_ERROR)]);
        }
        return $id;
    }

    private static function code(?string $value): string
    {
        return mb_strtoupper(trim((string) $value));
    }

    private static function method(?string $method): string
    {
        return in_array(self::code($method), ['N', 'NM', 'NATURAL', 'NATURAL MATING', 'NATURAL SERVICE', 'NS'], true) ? 'NM' : 'AI';
    }
}
