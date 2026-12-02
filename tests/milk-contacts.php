<?php

// Run with: php tests/milk-contacts.php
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
    '2026_12_01_000001_create_agricultural_contacts_table',
    '2026_12_01_000002_add_private_farmer_fields_to_agricultural_contacts',
] as $migration) {
    (require dirname(__DIR__)."/database/migrations/{$migration}.php")->up();
}

for ($number = 1; $number <= 11; $number++) {
    DB::table('agricultural_contacts')->insert([
        'name' => sprintf('West Collector %02d', $number), 'role' => 'milk-collectors',
        'municipality' => 'West Town', 'province' => 'West', 'phone' => sprintf('0917-%04d', $number),
    ]);
}
DB::table('agricultural_contacts')->insert([
    ['name' => 'North Producer', 'role' => 'milk-producers', 'province' => 'North'],
    ['name' => 'Unrelated Farmer', 'role' => 'private-farmers', 'province' => 'West'],
]);

$check = function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};
$controller = app(AgriculturalContactController::class);
$directory = fn (array $query = []) => $controller->index(Request::create('/milk-contacts', 'GET', $query), 'milk-contacts')->getData();
$check($directory()['contacts']->total() === 12, 'The milk directory must include both milk roles and exclude private farmers.');
$filters = ['contact_role' => 'milk-collectors', 'province' => 'West', 'municipality' => 'West Town'];
$match = $directory($filters + ['q' => '0917-0011']);
$check($match['contacts']->total() === 1 && $match['contacts']->first()->name === 'West Collector 11', 'Phone search must combine with role and location filters.');
$check($match['filterOptions']['province']->contains('North'), 'Location options must remain available when changing roles.');

$kernel = $app->make(HttpKernel::class);
Auth::setUser(new User(['role' => User::ADMIN, 'name' => 'Local verification']));
$params = $filters + ['sort' => 'name', 'direction' => 'desc', 'per_page' => '10'];
$page = $kernel->handle(Request::create('/milk-contacts?'.http_build_query($params + ['page' => 2])));
$html = $page->getContent();
$check($page->getStatusCode() === 200 && str_contains($html, 'aria-sort="descending"'), 'The sorted directory must render.');
$check(str_contains($html, 'West Collector 01') && ! str_contains($html, 'West Collector 11'), 'Page two must respect the filters and selected order.');
$check(str_contains($html, 'tel:09170001') && str_contains($html, 'Clear Filters'), 'Telephone and clear-filter controls must render.');
$check(str_contains($html, 'Add Milk Contact') && str_contains($html, 'Save Contact'), 'The existing admin form must remain available.');
$empty = $kernel->handle(Request::create('/milk-contacts?q=missing'));
$check(str_contains($empty->getContent(), 'No milk contacts match your search and filters.'), 'Filtered empty state must render.');

$response = $controller->store(Request::create('/milk-contacts', 'POST', [
    'name' => 'New Producer', 'contact_role' => 'milk-producers',
]), 'milk-contacts');
$check($response->isRedirect() && $directory(['contact_role' => 'milk-producers'])['contacts']->total() === 2, 'The existing add route must save the selected role.');

echo "Milk contacts checks passed.\n";
