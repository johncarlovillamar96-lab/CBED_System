<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        'farmers' => ['first_name', 'middle_name', 'last_name', 'farmer_code', 'cell_number', 'sex', 'civil_status', 'position', 'occupation', 'spouse_name', 'spouse_occupation', 'district', 'region', 'province', 'municipality', 'barangay'],
        'cooperatives' => ['cooperative_name', 'cooperative_code'],
        'carabaos' => ['animal_id', 'animal_name', 'registry_number', 'tag_number', 'bolus_id'],
        'nature_of_exits' => ['registry_number', 'farmer_name', 'nature_of_exit', 'reason_of_exit', 'entrustment', 'ownership_status', 'disposed_to', 'disposal_province', 'disposal_municipality', 'disposal_barangay', 'remarks'],
        'health_records' => ['remarks'],
        'mtd_records' => ['remarks'],
        'activity_logs' => ['actor_name', 'description'],
        'users' => ['name'],
        'agricultural_contacts' => ['name', 'municipality', 'province', 'phone', 'herd_code', 'barangay'],
        'monitoring_reports' => ['cooperative_name'],
    ];

    private const PAGE_INDEXES = [
        'mtd_records' => 'test_date',
        'bcs_records' => 'record_date',
        'milk_records' => 'record_date',
        'nature_of_exits' => 'exit_date',
        'monitoring_reports' => 'report_date',
        'activity_logs' => 'occurred_at',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        foreach (self::INDEXES as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $expressions = [];
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    $quoted = '"'.$column.'"';
                    $expressions[] = $table === 'farmers'
                        ? 'LOWER('.$quoted.') gin_trgm_ops'
                        : $quoted.' gin_trgm_ops';
                }
            }

            if ($table === 'health_records') {
                if (Schema::hasColumn($table, 'monitoring_date')) {
                    $expressions[] = 'CAST("monitoring_date" AS TEXT) gin_trgm_ops';
                }
                if (Schema::hasColumn($table, 'source_data')) {
                    $expressions[] = 'CAST("source_data" AS TEXT) gin_trgm_ops';
                }
            }

            if ($expressions !== []) {
                DB::statement('CREATE INDEX IF NOT EXISTS "'.$table.'_search_trgm_idx" ON "'.$table.'" USING GIN ('.implode(', ', $expressions).')');
            }
        }

        foreach (self::PAGE_INDEXES as $table => $dateColumn) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $dateColumn) && Schema::hasColumn($table, 'id')) {
                DB::statement('CREATE INDEX IF NOT EXISTS "'.$table.'_page_date_idx" ON "'.$table.'" ("'.$dateColumn.'" DESC, "id" DESC)');
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (array_unique([...array_keys(self::INDEXES), ...array_keys(self::PAGE_INDEXES)]) as $table) {
            DB::statement('DROP INDEX IF EXISTS "'.$table.'_search_trgm_idx"');
            DB::statement('DROP INDEX IF EXISTS "'.$table.'_page_date_idx"');
        }
    }
};
