<?php

// Run with php tests/mating-after-calving.php. Reuse the authenticated in-memory
// application and its two dams with reported births.
use Illuminate\Support\Facades\DB;

require __DIR__.'/account-access.php';

$check = function (bool $ok, string $message) {
    if (!$ok) throw new RuntimeException($message);
};
$check(DB::connection()->getDatabaseName() === ':memory:', 'Expected an isolated test database.');
$records = fn () => DB::table('mating_records');
$oldService = function ($dam, $code) use ($records, $cooperative) {
    $id = $records()->insertGetId([
        'carabao_id' => $dam, 'cooperative_id' => $cooperative, 'registry_number' => $code,
        'mating_date' => '2026-01-10', 'mating_type' => 'AI', 'bull_id' => 'FIRST',
        'pregnancy_check_date' => '2026-04-01', 'pregnancy_result' => 'Positive',
        'remarks' => 'Historical mating', 'source_data' => '{"original":true}',
    ]);
    return $records()->find($id);
};
$old = $oldService($secondAnimal, 'TEST-02');
$report = fn ($date, $id) => [
    'cooperative_id' => $cooperative, 'monitoring_date' => $date,
    'rows' => [['carabao_id' => $secondAnimal, 'availability_status' => 'available',
        'monitoring_services' => ['breeding' => json_encode([
            'mating_form' => true, 'existing_mating_id' => $id, 'method' => 'NM',
            'breeding_date' => $date, 'bull_id' => 'SECOND',
        ])],
    ]],
];
$count = $records()->count();
visit('POST', '/monitoring/reports', 302, $report('2026-12-01', $old->id));
$new = $records()->where('carabao_id', $secondAnimal)->orderByDesc('id')->first();
$check($records()->count() === $count + 1 && $new->id !== $old->id && $new->pregnancy_result === 'Pending',
    'A stale monitoring reference must create a new pending service.');
$check($records()->find($old->id) == $old, 'Monitoring changed the previous mating.');
$detail = DB::table('monitoring_report_details')->orderByDesc('id')->first();
$check((int) $detail->destination_record_id === $new->id, 'Monitoring did not link to the new service.');
$reportCount = DB::table('monitoring_reports')->count();
visit('POST', '/monitoring/reports', 422, $report('2026-12-01', null));
visit('POST', '/monitoring/reports', 422, $report('2026-12-01', $old->id));
$check(DB::table('monitoring_reports')->count() === $reportCount, 'Duplicate monitoring report was not rolled back.');
visit('POST', '/monitoring/reports', 302, $report('2026-12-01', $new->id));
$check($records()->count() === $count + 1, 'Updating the open service created a duplicate.');
$history = collect(visit('GET', "$rosterUrl/$secondAnimal/mating-records", 200)->getData(true));
$check($history->firstWhere('id', $old->id)['calf_drop_reported'] && !$history->firstWhere('id', $new->id)['calf_drop_reported'],
    'History must retain the reported mating alongside the new open service.');

$api = '/admin/breeding-api/records';
$payload = ['cooperative_id' => $cooperative, 'farmer_id' => $farmer, 'carabao_id' => $secondAnimal,
    'breeding_date' => '2026-12-01', 'mating_type' => 'Natural Mating', 'bull_id' => 'second'];
visit('POST', $api, 422, $payload);
$first = $oldService($animal, 'TEST-01');
$payload['carabao_id'] = $animal;
$payload['breeding_date'] = '2026-12-02';
$count = $records()->count();
$response = visit('PUT', "$api/$first->id", 201, $payload + [
    'pd_result' => 'Positive', 'pd_date' => '2026-04-01', 'pregnancy_months' => 3,
])->getData(true);
$saved = $records()->find($response['id']);
$check($saved->id !== $first->id && $saved->pregnancy_result === 'Pending' && !$saved->pregnancy_check_date,
    'Mating retained the old ID or pregnancy data.');
visit('PUT', "$api/$first->id", 422, $payload);
visit('PUT', "$api/$saved->id", 200, $payload + ['remarks' => 'Edited new service']);
$check($records()->count() === $count + 1 && $records()->find($first->id) == $first, 'Historical mating changed or duplicated.');
$check($records()->find($saved->id)->remarks === 'Edited new service', 'Open mating edit failed.');

$batch = ['cooperative_id' => $cooperative, 'records' => [$payload, $payload]];
$batch['records'][0]['breeding_date'] = $batch['records'][1]['breeding_date'] = '2026-12-04';
visit('POST', '/admin/breeding-api/bulk-store', 422, $batch);
$check($records()->count() === $count + 1, 'A failed batch left a partial insert.');

// A completed pregnancy ends the old pending-PD cycle, but a pending service
// after that birth must still block another bulk add.
$batchDam = DB::table('carabaos')->insertGetId([
    'animal_id' => 'TEST-BATCH', 'farmer_id' => $farmer, 'sex' => 'Female',
]);
DB::table('carabaos')->insert([
    'animal_id' => 'BATCH-CALF', 'dam_id' => 'TEST-BATCH', 'birth_date' => '2026-11-25', 'sex' => 'Male',
]);
$closed = $oldService($batchDam, 'TEST-BATCH');
$records()->insert(['carabao_id' => $batchDam, 'cooperative_id' => $cooperative,
    'mating_date' => '2025-12-01', 'mating_type' => 'NM', 'pregnancy_result' => 'Pending']);
$count = $records()->count();
$batch['records'] = [$batch['records'][0]];
$batch['records'][0]['carabao_id'] = $batchDam;
$batch['check_pending_pd'] = true;
$batchResponse = visit('POST', '/admin/breeding-api/bulk-store', 201, $batch)->getData(true);
$batchId = $batchResponse['ids'][0];
$check($batchId !== $closed->id && $records()->find($closed->id) == $closed, 'Bulk add reused the reported service.');
$batch['records'][0]['breeding_date'] = '2026-12-05';
visit('POST', '/admin/breeding-api/bulk-store', 422, $batch);
$check($records()->count() === $count + 1, 'Bulk add ignored the current pending service.');

// Offline submissions can include the calf and the following mating in either order.
$dam = DB::table('carabaos')->insertGetId([
    'animal_id' => 'TEST-BOTH', 'registry_number' => 'TEST-BOTH', 'farmer_id' => $farmer,
    'cooperative_id' => $cooperative, 'sex' => 'Female', 'status' => 'Live', 'birth_date' => '2020-01-01',
]);
$before = $oldService($dam, 'TEST-BOTH');
$both = $report('2026-12-05', $before->id);
$both['rows'][0]['carabao_id'] = $dam;
$both['rows'][0]['monitoring_services']['calf_monitoring'] = json_encode([
    'date_of_birth' => '2026-11-28', 'birth_outcome' => 'Live Birth', 'sex' => 'Female', 'calf_id' => 'BOTH-CALF',
]);
visit('POST', '/monitoring/reports', 302, $both);
$check($records()->where('carabao_id', $dam)->count() === 2 && $records()->find($before->id) == $before,
    'Saving calf and breeding together must preserve the earlier service.');
echo "Post-calving mating and monitoring checks passed.\n";
