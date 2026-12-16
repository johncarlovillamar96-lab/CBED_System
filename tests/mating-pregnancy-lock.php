<?php

use Illuminate\Support\Facades\DB;

require __DIR__.'/account-access.php';

function pregnancyCheck(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

pregnancyCheck(DB::connection()->getDatabaseName() === ':memory:', 'Expected isolated database.');
$records = fn () => DB::table('mating_records');
$base = ['carabao_id' => $secondAnimal, 'cooperative_id' => $cooperative, 'registry_number' => 'TEST-02',
    'mating_type' => 'AI', 'bull_id' => 'FIRST', 'remarks' => 'Original'];
$old = $records()->insertGetId($base + ['mating_date' => '2026-01-01', 'pregnancy_result' => 'Positive',
    'pregnancy_check_date' => '2026-04-01']);
$latest = $records()->insertGetId($base + ['mating_date' => null, 'pregnancy_result' => 'Positive',
    'pregnancy_check_date' => '2026-11-29', 'source_data' => '{"mating_api_fields":{"pregnancy_months":2,"straws_used":3},"keep":true}']);
$history = collect(visit('GET', "$rosterUrl/$secondAnimal/mating-records", 200)->getData(true));
pregnancyCheck($history->firstWhere('id', $old)['calf_drop_reported'] && !$history->firstWhere('id', $latest)['calf_drop_reported'], 'Wrong pregnancy matched to calf.');
$before = $records()->orderBy('id')->get();
$api = '/admin/breeding-api/records';
$ownership = ['farmer_id' => $farmer, 'carabao_id' => $secondAnimal];
$create = $ownership + ['cooperative_id' => $cooperative, 'breeding_date' => '2026-12-04', 'mating_type' => 'NM'];
$bulk = fn ($row, $status) => visit('POST', '/admin/breeding-api/bulk-store', $status,
    ['cooperative_id' => $cooperative, 'records' => [$row], 'check_pending_pd' => true]);
$monitor = fn ($data, $status) => visit('POST', '/monitoring/reports', $status, [
    'cooperative_id' => $cooperative, 'monitoring_date' => '2026-12-04',
    'rows' => [['carabao_id' => $secondAnimal, 'availability_status' => 'available',
        'monitoring_services' => ['breeding' => json_encode($data)]]],
]);
$months = ['months_record_id' => (string) $latest, 'pregnancy_months' => 4];
visit('POST', $api, 422, $create);
visit('PUT', "$api/$latest", 422, $create);
visit('DELETE', "$api/$latest", 422);
$bulk($create, 422);
$bulk($ownership + $months + ['bull_id' => 'OTHER'], 422);
$monitor(['method' => 'NM', 'breeding_date' => '2026-12-04', 'mating_form' => true], 422);
$monitor(['pd_only' => true, 'pd_date' => '2026-12-04', 'pregnancy_status' => 'Not Pregnant', 'pd_technician' => 'Test'], 422);
$monitor(['months_record_id' => (string) $old] + $months, 422);
$bulk($ownership + $months, 201);
pregnancyCheck(json_decode($records()->find($latest)->source_data)->mating_api_fields->pregnancy_months === 4, 'Mating months update failed.');
$monitor(['pregnancy_months' => 5] + $months, 302);
$before->firstWhere('id', $latest)->source_data = '{"mating_api_fields":{"pregnancy_months":5,"straws_used":3},"keep":true}';
pregnancyCheck($records()->orderBy('id')->get() == $before, 'Only the latest pregnancy months should change.');
$records()->insert($base + ['mating_date' => '2026-11-30', 'pregnancy_check_date' => '2026-12-01', 'pregnancy_result' => 'Negative']);
$bulk($ownership + $months, 422);
$bulk($create, 201);
$monitor(['pd_only' => true, 'pd_date' => '2026-12-05', 'pregnancy_status' => 'Pregnant',
    'pregnancy_months' => 1, 'pd_technician' => 'Test'], 302);
$detail = DB::table('monitoring_report_details')->orderByDesc('id')->first();
visit('POST', $api, 422, ['breeding_date' => '2026-12-06'] + $create);
$bulk($ownership + ['months_record_id' => 'pd-'.$detail->id, 'pregnancy_months' => 2], 201);
pregnancyCheck(json_decode(DB::table('monitoring_report_details')->find($detail->id)->monitoring_data)->pregnancy_months === 2, 'Standalone diagnosis update failed.');
visit('GET', '/mating', 200);
$monitor(['months_record_id' => 'pd-'.$detail->id, 'pregnancy_months' => 3], 302);
$history = collect(visit('GET', "$rosterUrl/$secondAnimal/mating-records", 200)->getData(true));
pregnancyCheck($history->firstWhere('id', 'pd-'.$detail->id)['pregnancy_months'] === 3, 'Monitoring did not update standalone PD.');
DB::table('carabaos')->insert(['animal_id' => 'REPORTED-NEW', 'dam_id' => 'TEST-02', 'birth_date' => '2026-12-08', 'sex' => 'Male']);
$history = collect(visit('GET', "$rosterUrl/$secondAnimal/mating-records", 200)->getData(true));
pregnancyCheck($history->firstWhere('id', 'pd-'.$detail->id)['calf_drop_reported'], 'New calf did not close standalone PD.');
visit('POST', $api, 201, ['breeding_date' => '2026-12-09'] + $create);
echo "Pregnancy lock and months-only updates passed.\n";
