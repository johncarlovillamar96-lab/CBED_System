<?php

// Run with: php tests/farmer-directory.php
require dirname(__DIR__).'/vendor/autoload.php';

use App\Http\Controllers\FarmerDirectoryController;
use App\Http\Controllers\FarmerRecordController;
use App\Http\Controllers\FarmerSpreadsheetController;
use App\Models\Farmer;
use App\Models\User;
use App\Support\FarmerDuplicateReview;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config([
    'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
    'database.default' => 'sqlite',
    'database.connections.sqlite.database' => ':memory:',
    'session.driver' => 'array',
]);

foreach ([
    '2026_10_30_000001_create_cbed_tables',
    '2026_11_03_000002_extend_cbed_tracking',
    '2026_11_03_000003_add_parent_ids_to_carabaos',
    '2026_11_03_000003_create_mtd_records_table',
    '2026_11_04_000002_scope_archive_records_to_cooperative',
    '2026_11_19_000001_add_inventory_disposal_details',
    '2026_11_19_000002_add_address_to_farmers',
    '2026_11_19_000008_add_acquisition_to_farmers',
] as $migration) {
    (require dirname(__DIR__)."/database/migrations/{$migration}.php")->up();
}

$cooperative = DB::table('cooperatives')->insertGetId([
    'cooperative_code' => 'N', 'cooperative_name' => 'North Cooperative',
]);
$ids = [];
for ($number = 1; $number <= 30; $number++) {
    $north = $number <= 24;
    $ids[$number] = DB::table('farmers')->insertGetId([
        'first_name' => 'Farmer',
        'last_name' => sprintf('%02d', $number),
        'sex' => $number % 2 ? 'Female' : 'Male',
        'cooperative_id' => $cooperative,
        'region' => $north ? 'I' : 'II',
        'province' => $north ? 'North' : 'South',
        'municipality' => $north ? 'Common' : 'South Town',
        'barangay' => $north ? 'East' : 'West',
        'cell_number' => '0917-555-'.sprintf('%04d', $number),
        'created_at' => '2025-03-15 08:00:00',
    ]);
}
DB::table('carabaos')->insert([
    ['farmer_id' => $ids[2], 'animal_id' => 'A1', 'registry_number' => 'R1'],
    ['farmer_id' => $ids[2], 'animal_id' => 'A2', 'registry_number' => 'R2'],
    ['farmer_id' => $ids[4], 'animal_id' => 'A3', 'registry_number' => null],
]);

$controller = app(FarmerDirectoryController::class);
$fetch = fn (array $filters = []) => $controller
    ->data(Request::create('/admin/farmers/data', 'GET', ['directory' => '1', ...$filters]))
    ->getData(true);
$check = function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};

$all = $fetch(['analytics' => '1', 'per_page' => '25']);
$check(count($all['farmers']) === 25 && $all['total'] === 30, 'Expected a 25-record first page.');
$analytics = $all['analytics'];
$check($analytics['total'] === 30 && $analytics['male'] === 15 && $analytics['female'] === 15, 'Incorrect sex counts.');
$check($analytics['registered'] === 1, 'Expected one distinct farmer with a registry number.');
$check($analytics['provinces'][0]['total'] === 24 && $analytics['cooperatives'][0]['total'] === 30, 'Incorrect grouped counts.');
$check($all['years'] === ['2025'], 'Expected the year from the stored timestamp.');

$combined = [
    'search' => 'North 0917',
    'region' => 'I', 'province' => 'North', 'municipality' => 'Common', 'barangay' => 'East',
    'sex' => 'Male', 'cooperative' => (string) $cooperative,
    'year' => '2025', 'quarter' => '1', 'month' => '3', 'dateFrom' => '2025-03-15', 'dateTo' => '2025-03-15',
    'animals' => 'without',
];
$page = $fetch([...$combined, 'per_page' => '10', 'page' => '2', 'sort' => 'id', 'direction' => 'desc']);
$check($page['total'] === 11 && $page['page'] === 2 && $page['farmers'][0]['id'] === $ids[4], 'Combined filters must hold on the sorted second page.');
$check($page['options']['province'] === ['North'] && $page['options']['barangay'] === ['East'], 'Location options must respect parent selections.');
$export = $fetch([...$combined, 'animals' => 'with', 'export' => '1']);
$check(count($export['farmers']) === 1 && $export['farmers'][0]['id'] === $ids[2], 'Export must use the active filters.');
$check(count($fetch(['export' => '1'])['farmers']) === 30, 'Export must include matches beyond the first page.');
$check($fetch(['search' => '%'])['total'] === 0, 'Search must treat percent as a literal character.');

$legacy = $controller->data(Request::create('/admin/farmers/data'));
$check(count($legacy) === 30 && $legacy->first()->cooperative_record->id === $cooperative, 'Other modules must continue to receive the legacy list.');

Auth::setUser(new User(['name' => 'Directory Test', 'role' => User::ADMIN]));
$response = $app->make(HttpKernel::class)->handle(Request::create('/farmers'));
$check($response->getStatusCode() === 200, 'The Farmers page must render for an admin.');
foreach (['Farmer Management', 'Farmers per Cooperative', 'Clear All Filters', 'farmer-profile-title'] as $label) {
    $check(str_contains($response->getContent(), $label), "Missing Farmers page content: {$label}");
}

$records = app(FarmerRecordController::class);
$attributes = [
    'first_name' => 'Directory', 'last_name' => 'Test', 'sex' => 'Female',
    'cooperative_id' => $cooperative, 'registration_date' => '2024-06-12',
    'province' => 'North', 'municipality' => 'Common',
];
$created = $records->store(Request::create('/admin/farmers', 'POST', $attributes))->getData(true);
$farmer = Farmer::findOrFail($created['id']);
$check($farmer->farmer_code === "{$cooperative}-1" && $farmer->cooperative->id === $cooperative, 'Add must assign the existing cooperative and farmer code.');
$check($fetch(['search' => 'Directory Test', 'year' => '2024'])['total'] === 1, 'The created record must be visible to the directory.');
$bulk = $records->bulk(Request::create('/admin/farmers/bulk', 'POST', [
    'farmers' => [[...$attributes, 'last_name' => 'First'], [...$attributes, 'last_name' => 'Second']],
]))->getData(true);
$check($bulk['count'] === 2 && Farmer::where('farmer_code', "{$cooperative}-3")->exists(), 'Bulk add must allocate distinct sequences.');
$records->update(Request::create('/admin/farmers/'.$farmer->id, 'PUT', [
    ...$attributes, 'first_name' => null, 'last_name' => 'Updated', 'sex' => null, 'registration_date' => '2023-06-12',
    'district' => 'First District',
]), $farmer);
$updated = $farmer->fresh();
$check($updated->first_name === '' && $updated->last_name === 'Updated' && $updated->sex === null, 'Edits must support legacy names and unspecified sex.');
$check($updated->district === 'First District', 'Edits must preserve district details.');
$check($fetch(['year' => '2023'])['total'] === 1, 'Edits must appear in the registration-year filter.');
$records->destroy($farmer);
$check(Farmer::find($farmer->id) === null && $fetch(['year' => '2023'])['total'] === 0, 'Delete must remove the selected test record from the directory.');

foreach ([['', 'Abe, Arnold'], ['Aaron', 'Abe'], ['Abigail', 'Brown']] as [$first, $last]) {
    DB::table('farmers')->insert([
        'first_name' => $first, 'last_name' => $last, 'created_at' => '2022-05-01 00:00:00',
    ]);
}
$names = $fetch(['year' => '2022'])['farmers'];
$check(array_column($names, 'last_name') === ['Abe', 'Abe, Arnold', 'Brown'], 'Name sorting must use surname, then given name, in both name formats.');
$check(array_column($fetch(['year' => '2022', 'direction' => 'desc'])['farmers'], 'last_name') === ['Brown', 'Abe, Arnold', 'Abe'], 'Name sorting must support descending order.');

$reviewRequired = function (callable $save) use ($check): array {
    try {
        $save();
    } catch (HttpResponseException $error) {
        $check($error->getResponse()->getStatusCode() === 409, 'Expected a duplicate review response.');
        return $error->getResponse()->getData(true);
    }
    throw new RuntimeException('An unverified duplicate was saved.');
};
$otherCoop = DB::table('cooperatives')->insertGetId(['cooperative_code' => 'S', 'cooperative_name' => 'South Cooperative']);
$legacyId = DB::table('farmers')->insertGetId([
    'first_name' => '', 'last_name' => '  Santos  ,  Ana   Maria ', 'cooperative_id' => $cooperative,
    'province' => 'North', 'municipality' => 'Common', 'barangay' => 'East', 'birthday' => '1980-04-10',
]);
DB::table('carabaos')->insert([
    ['farmer_id' => $legacyId, 'animal_id' => 'A4', 'registry_number' => 'R4'],
    ['farmer_id' => $legacyId, 'animal_id' => 'A5', 'registry_number' => null],
]);
$incoming = [
    ...$attributes, 'first_name' => 'aNA   MARIA', 'last_name' => 'SANTOS', 'province' => ' north ',
    'barangay' => 'West', 'birthday' => '1983-05-10',
];
$store = fn (array $data) => $records->store(Request::create('/admin/farmers', 'POST', $data))->getData(true);
$edited = $records->update(Request::create('/admin/farmers/'.$legacyId, 'PUT', [
    ...$incoming, 'first_name' => null, 'last_name' => '  Santos  ,  Ana   Maria ',
    'birthday' => '1980-04-10', 'barangay' => 'East',
]), Farmer::findOrFail($legacyId))->getData(true);
$check($edited['duplicate_notices'] === [], 'Edits must exclude the edited farmer ID.');

$before = Farmer::count();
$review = $reviewRequired(fn () => $store($incoming));
$entry = $review['duplicate_review'][0];
$check(Farmer::count() === $before, 'Review must run before any save.');
$check($entry['match']['id'] === $legacyId && $entry['match']['registered_animals'] === 1, 'Review must include the saved farmer and registered-animal count.');
$check($entry['requires_confirmation'] && $entry['same_birthday'] === false && $entry['same_municipality'] && ! $entry['same_barangay'], 'Review must flag distinct birthday and location evidence.');
$reviewRequired(fn () => $store([...$incoming, 'duplicate_confirmation' => str_repeat('0', 64)]));
$saved = $store([...$incoming, 'duplicate_confirmation' => $review['duplicate_confirmation']]);
$check($saved['id'] !== $legacyId && DB::table('carabaos')->where('farmer_id', $legacyId)->count() === 2, 'Confirmed saves must create separate farmers without relinking animals.');
$otherProvince = $store([...$incoming, 'province' => 'South']);
$check(count($otherProvince['duplicate_notices']) > 0 && ! $otherProvince['duplicate_notices'][0]['requires_confirmation'], 'Different provinces must be allowed.');
$otherMembership = $store([...$incoming, 'cooperative_id' => $otherCoop]);
$check(count($otherMembership['duplicate_notices']) > 0 && ! $otherMembership['duplicate_notices'][0]['requires_confirmation'], 'Different cooperatives must be allowed with a notice.');
$reviewRequired(fn () => $records->update(Request::create('/admin/farmers/'.$otherProvince['id'], 'PUT', $incoming),
    Farmer::findOrFail($otherProvince['id'])));
$check(Farmer::findOrFail($otherProvince['id'])->province === 'South', 'A blocked edit must leave the original farmer unchanged.');

$batch = ['farmers' => [[...$attributes, 'last_name' => 'Batch'], [...$attributes, 'last_name' => 'bATCH']]];
$before = Farmer::count();
$review = $reviewRequired(fn () => $records->bulk(Request::create('/admin/farmers/bulk', 'POST', $batch)));
$check($review['duplicate_review'][0]['match']['row'] === 1 && Farmer::count() === $before, 'Duplicates within one bulk add must be reviewed before any row is saved.');

$path = tempnam(sys_get_temp_dir(), 'farmer-workbook-');
try {
    $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
    $book->getActiveSheet()->fromArray([
        ['Farmer Name', 'Province', 'Municipality', 'Barangay', 'Birthday'],
        ['Santos, Ana Maria', 'North', 'Common', 'East', '1990-06-05'],
        ['Santos, Ana Maria', 'East Province', 'East Town', 'West', '1991-06-05'],
    ]);
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
    $book->disconnectWorksheets();
    $importer = app(FarmerSpreadsheetController::class);
    $import = fn (array $data = []) => $importer->import(
        Request::create('/admin/farmers/import', 'POST', ['cooperative_id' => $cooperative, ...$data],
            files: ['file' => new UploadedFile($path, 'farmers.xlsx', null, null, true)]),
        app(FarmerDuplicateReview::class),
    )->getData(true);
    $before = Farmer::count();
    $review = $reviewRequired($import);
    $check(Farmer::count() === $before && in_array(2, array_column(array_column($review['duplicate_review'], 'incoming'), 'row'), true), 'Workbook review must report worksheet rows and save nothing before confirmation.');
    DB::beginTransaction();
    try {
        $skipped = $import(['duplicate_confirmation' => $review['duplicate_confirmation'], 'duplicate_action' => 'skip']);
        $check($skipped['count'] === 1 && $skipped['skipped'] === 1, 'Skipping flagged rows must still import the allowed workbook rows.');
    } finally {
        DB::rollBack();
    }
    $imported = $import(['duplicate_confirmation' => $review['duplicate_confirmation']]);
    $check($imported['count'] === 2 && Farmer::count() === $before + 2 && $imported['updated'] === 0, 'A verified workbook must create separate records and leave saved farmers alone.');
} finally {
    unlink($path);
}

echo "Farmer directory checks passed.\n";
