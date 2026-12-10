<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class MilkProductionRecords
{
    public const TOTAL_VALUE = 'COALESCE(SUM(record.total_liters) * AVG(CAST(record.price_per_kg AS DECIMAL(20, 8))), 0)';

    public static function query(): Builder
    {
        return DB::table('milk_records as record')
            ->leftJoin('carabaos as animal', 'animal.id', '=', 'record.carabao_id')
            ->leftJoin('farmers as farmer', 'farmer.id', '=', DB::raw('COALESCE(record.farmer_id, animal.farmer_id)'))
            ->leftJoin('cooperatives as cooperative', 'cooperative.id', '=', DB::raw('COALESCE(record.cooperative_id, farmer.cooperative_id, animal.cooperative_id)'));
    }

    public static function forPrivateFarmer(object $farmer): ?Builder
    {
        if (! Schema::hasColumns('milk_records', ['source_data', 'farmer_id', 'farmer_name', 'milk_traded', 'collection_period', 'number_of_cows', 'price_per_kg'])) {
            return null;
        }

        $records = DB::table('milk_records as record');
        $name = self::nameKey($farmer->name);
        $legacyIds = [];
        if (str_contains($name, ' ')) {
            $matchingContacts = DB::table('agricultural_contacts')->whereIn('role', ['private-farmers', 'milk-collectors', 'milk-producers'])
                ->pluck('name')->filter(fn ($contact) => self::nameKey($contact) === $name);
            if ($matchingContacts->count() === 1) {
                $herd = trim((string) $farmer->herd_code);
                $legacy = (clone $records)->whereNull('record.source_data->agricultural_contact_id')
                    ->whereNull('record.farmer_id')->whereNull('record.carabao_id')
                    ->where(function (Builder $query) use ($herd) {
                        $query->whereNull('record.cooperative_id');
                        if ($herd !== '') {
                            $query->orWhereIn('record.cooperative_id', DB::table('cooperatives')->where('cooperative_code', $herd)->select('id'));
                        }
                    });
                $legacyIds = $legacy->select('record.id', 'record.farmer_name')->cursor()
                    ->filter(fn ($record) => self::nameKey($record->farmer_name ?? '') === $name)->pluck('id')->all();
            }
        }

        return $records->where(function (Builder $query) use ($farmer, $legacyIds) {
            $query->where(fn (Builder $linked) => $linked->where('record.source_data->milk_source', 'private-farmers')
                ->where('record.source_data->agricultural_contact_id', (int) $farmer->id));
            if ($legacyIds !== []) {
                $query->orWhereIntegerInRaw('record.id', $legacyIds);
            }
        });
    }

    public static function nameKey(string $name): string
    {
        $words = explode(' ', trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($name)))));
        sort($words, SORT_STRING);

        return implode(' ', $words);
    }
}
