<?php

// Run with: php tests/private-farmer-pages.php
require dirname(__DIR__).'/vendor/autoload.php';

use App\Http\Controllers\AgriculturalContactController;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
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
    '2026_12_01_000001_create_agricultural_contacts_table',
    '2026_12_01_000002_add_private_farmer_fields_to_agricultural_contacts',
    '2026_12_01_000003_create_private_farmer_workbooks',
] as $migration) {
    (require dirname(__DIR__)."/database/migrations/{$migration}.php")->up();
}

$workbookFarmer = DB::table('agricultural_contacts')->insertGetId([
    'role' => 'private-farmers', 'name' => 'Workbook Farmer', 'herd_code' => 'WB',
    'province' => 'North', 'phone' => '09175551420',
]);
$databaseFarmer = DB::table('agricultural_contacts')->insertGetId([
    'role' => 'private-farmers', 'name' => 'Database Farmer', 'herd_code' => 'DB',
    'province' => 'South',
]);
$cooperative = DB::table('cooperatives')->insertGetId(['cooperative_name' => 'Database Herd', 'cooperative_code' => 'DB']);
DB::table('carabaos')->insert([
    ['cooperative_id' => $cooperative, 'animal_id' => 'H1', 'registry_number' => 'R002', 'animal_name' => 'Zulu'],
    ['cooperative_id' => $cooperative, 'animal_id' => 'H2', 'registry_number' => 'R001', 'animal_name' => 'Alpha'],
]);
$snapshot = json_encode([[
    'title' => 'BD_ALL',
    'headers' => ['farmer/recipient', 'registry no.', 'Other note', 'Age (mo.)'],
    'rows' => [['Workbook Farmer', 'R010', 'Retained detail', 29.9], ['Workbook Farmer', 'R002', 'Second detail', 3]],
]], JSON_THROW_ON_ERROR);
DB::table('private_farmer_workbooks')->insert(['contact_id' => $workbookFarmer, 'tab' => 'inventory', 'sheets' => $snapshot]);

$check = function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};
$controller = app(AgriculturalContactController::class);
$directory = fn (array $query = []) => $controller->index(Request::create('/private-farmers', 'GET', $query), 'private-farmers')->getData();
$profile = fn (int $id, array $query = []) => $controller->privateFarmerProfile(Request::create("/private-farmers/{$id}", 'GET', $query), $id)->getData();

$listed = $directory(['sort' => 'province', 'direction' => 'desc'])['contacts'];
$check($listed->pluck('id')->all() === [$databaseFarmer, $workbookFarmer], 'Directory order must follow the selected column.');
$filtered = $directory(['q' => '5551420', 'province' => 'North'])['contacts'];
$check($filtered->total() === 1 && $filtered->first()->id === $workbookFarmer, 'Directory search must match phone and active filters together.');
$sheet = $profile($workbookFarmer, ['sort' => '1', 'direction' => 'asc'])['records'];
$check($sheet->getCollection()->keys()->all() === [1, 0], 'Worksheet sorting must preserve original record indexes.');
$record = $profile($workbookFarmer, ['mode' => 'view', 'record' => '0', 'revision' => hash('sha256', $snapshot), 'sort' => '1']);
$check($record['selectedRow'][2] === 'Retained detail', 'Record actions must select the original row after sorting.');
$filteredSheet = $profile($workbookFarmer, ['q' => 'R002', 'column' => '1', 'sort' => '1'])['records'];
$check($filteredSheet->total() === 1 && $filteredSheet->getCollection()->keys()->all() === [1], 'Worksheet search and sort must work together.');
$fallback = $profile($databaseFarmer, ['q' => 'alpha', 'column' => 'animal_name', 'sort' => 'registry_number'])['records'];
$check($fallback->total() === 1 && $fallback->first()->registry_number === 'R001', 'Profiles without workbooks must search database records.');

$kernel = $app->make(HttpKernel::class);
Auth::setUser(new User(['role' => User::ADMIN, 'name' => 'Local verification']));
$response = $kernel->handle(Request::create('/private-farmers?sort=name'));
$check($response->getStatusCode() === 200 && str_contains($response->getContent(), 'aria-sort="ascending"'), 'The sortable directory must render.');
$response = $kernel->handle(Request::create("/private-farmers/{$workbookFarmer}"));
$check($response->getStatusCode() === 200 && str_contains($response->getContent(), 'private-workbook-formats'), 'The profile and workbook import control must render.');
$check(str_contains($response->getContent(), '2 yrs 5 mo') && str_contains($response->getContent(), '3 mo'), 'Inventory ages must display completed years and months.');

echo "Private farmer page checks passed.\n";
