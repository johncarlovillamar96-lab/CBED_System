<?php

// Run: php tests/athena.php (fixtures), --live (read-only DB comparison), --groq-model (metadata only),
// --groq (Free Plan smoke test), --groq-language-core or --groq-language-followup (Free Plan language tests).
require dirname(__DIR__).'/vendor/autoload.php';

use App\Http\Controllers\AthenaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ModuleController;
use App\Models\User;
use App\Support\AthenaData;
use App\Support\AthenaGroq;
use App\Support\AthenaPrompt;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

$app = require dirname(__DIR__).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->instance('request', Request::create('/'));
set_exception_handler(function (Throwable $error): void {
    fwrite(STDERR, $error->getMessage().PHP_EOL.$error->getTraceAsString().PHP_EOL);
    exit(1);
});

function same($expected, $actual, string $description): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($description.' expected '.json_encode($expected).', got '.json_encode($actual));
    }
}

function chatRequest(string $question = 'How many lactating and pregnant carabaos?'): Request
{
    return Request::create('/athena/chat', 'POST', ['messages' => [['role' => 'user', 'content' => $question]]], [], [], ['HTTP_ACCEPT' => 'application/json']);
}

function toolReply(array $queries, ?string $content = null, string $function = AthenaGroq::TOOL): array
{
    return ['choices' => [[
        'finish_reason' => 'tool_calls',
        'message' => ['content' => $content, 'tool_calls' => [[
            'id' => 'call_fixture', 'type' => 'function', 'function' => [
                'name' => $function,
                'arguments' => json_encode(['queries' => $queries], JSON_THROW_ON_ERROR),
            ],
        ]]],
    ]]];
}

$data = new AthenaData;
$admin = new User(['role' => 'admin']);
$admin->id = 101;
$run = fn ($module, $filters = [], $page = 1) => $data->run($admin, compact('module', 'filters'), $page);

if (in_array('--groq-language-core', $argv, true) || in_array('--groq-language-followup', $argv, true)) {
    $groq = new AthenaGroq;
    if (($error = $groq->inferenceConfigurationError()) !== null) {
        fwrite(STDERR, $error.PHP_EOL);
        exit(1);
    }
    same('cbed_online', DB::connection()->getDatabaseName(), 'Expected database for live language tests');
    $ask = function (array $questions, ?string $context = null) use ($app, $data, $admin): array {
        $messages = array_map(fn ($content) => ['role' => 'user', 'content' => $content], $questions);
        $request = Request::create('/athena/chat', 'POST', compact('messages', 'context'), [], [], ['HTTP_ACCEPT' => 'application/json']);
        $request->setUserResolver(fn () => $admin);
        $response = $app->make(AthenaController::class)->chat($request, $data);
        same(200, $response->getStatusCode(), 'Athena chat status');

        return $response->getData(true);
    };
    $assertReports = function (array $reply, array $metrics, ?int $year = null): void {
        $reports = array_column($reply['data'] ?? [], null, 'source');
        same(count($metrics), count($reports), 'Expected number of report sources');
        foreach ($metrics as $source => [$key, $expected]) {
            same(true, isset($reports[$source]), 'Selected '.$source);
            $report = $reports[$source];
            same(true, isset($report['totals'][$key]), 'Selected '.$key.' statistic');
            same((float) $expected, (float) $report['totals'][$key], 'Statistic matches independent SQL');
            same($year ? "$year-01-01" : null, $report['filters']['date_from'] ?? null, 'Expected start date');
            same($year ? "$year-12-31" : null, $report['filters']['date_to'] ?? null, 'Expected end date');
        }
    };
    $cases = [];
    if (in_array('--groq-language-core', $argv, true)) {
        $cases['English shorthand and all-date milk coverage'] = function () use ($ask, $assertReports) {
            $reply = $ask(['How much milk?']);
            $assertReports($reply, ['Milk Production' => ['liters', DB::table('milk_records')->sum('total_liters')]]);
            same(true, str_contains($reply['message'], 'All matching records'), 'All records coverage shown in chat');
            same(DB::table('milk_records')->min('record_date'), $reply['data'][0]['record_dates']['earliest'], 'Recorded start date');
            same(DB::table('milk_records')->max('record_date'), $reply['data'][0]['record_dates']['latest'], 'Recorded end date');
        };
        $cases['Filipino farmer count'] = function () use ($ask, $assertReports) {
            $reply = $ask(['Ilan ang mga magsasaka?']);
            $assertReports($reply, ['Farmers' => ['records', DB::table('farmers')->count()]]);
            same(true, str_contains($reply['message'], 'Bilang ng mga tala'), 'Filipino count label shown');
        };
        $cases['BCS abbreviation and average'] = function () use ($ask, $assertReports) {
            $reply = $ask(['Average BCS?']);
            $assertReports($reply, ['Body Condition Score' => ['average_score', round((float) DB::table('bcs_records')->avg('body_condition_score'), 2)]]);
            same('average', $reply['data'][0]['filters']['metric'] ?? null, 'Requested average measure');
        };
    } else {
        $first = 'Ilang litro ng gatas at ilang guya noong 2025?';
        $metrics = function (int $year): array {
            $milk = DB::table('milk_records')->whereBetween('record_date', ["$year-01-01", "$year-12-31"])->sum('total_liters');
            $calves = DB::table('calves')->whereBetween('birth_date', ["$year-01-01", "$year-12-31"])
                ->where(fn ($query) => $query->whereNull('birth_outcome')->orWhere('birth_outcome', '<>', 'Abortion'))->count();

            return ['Milk Production' => ['liters', $milk], 'Calf Drop' => ['calf_births', $calves]];
        };
        $prior = null;
        $cases['Taglish follow-up set-up, two modules'] = function () use ($ask, $assertReports, $metrics, $first, &$prior) {
            $prior = $ask([$first]);
            $assertReports($prior, $metrics(2025), 2025);
        };
        $cases['Date-only follow-up preserves both modules'] = function () use ($ask, $assertReports, $metrics, $first, &$prior) {
            same(true, isset($prior['context']), 'Signed follow-up context');
            $assertReports($ask([$first, 'Paano naman noong 2024?'], $prior['context']), $metrics(2024), 2024);
        };
        $cases['Filipino request for record rows'] = function () use ($ask, $assertReports) {
            $reply = $ask(['Ilista ang mga kooperatiba.']);
            $count = DB::table('cooperatives')->count();
            $assertReports($reply, ['Cooperatives' => ['records', $count]]);
            $rows = $reply['data'][0]['page']['rows'] ?? [];
            same(min(AthenaData::PAGE_SIZE, $count), count($rows), 'Page includes real rows');
            same(count($rows), DB::table('cooperatives')->whereIn('id', array_column($rows, 'record_id'))->count(), 'Returned records exist in SQL');
        };
    }
    $failed = 0;
    foreach ($cases as $name => $case) {
        try {
            $case();
            echo "PASS $name.\n";
        } catch (Throwable $error) {
            $failed++;
            $details = $error::class === RuntimeException::class ? explode(' expected ', $error->getMessage(), 2) : [];
            fwrite(STDERR, "FAIL $name".(count($details) === 2 ? ' — '.$details[0] : ' ('.$error::class.')').".\n");
        }
    }
    exit($failed ? 1 : 0);
}

$metadataOnly = in_array('--groq-model', $argv, true);
if ($metadataOnly || in_array('--groq', $argv, true)) {
    $groq = new AthenaGroq;
    try {
        same(true, $groq->modelAvailable(), 'Groq model is available to this key');
        echo "PASS authenticated Groq connectivity and model availability.\n";
        if ($metadataOnly) {
            exit;
        }
        if (($error = $groq->inferenceConfigurationError()) !== null) {
            fwrite(STDERR, 'BLOCKED live inference. '.$error.PHP_EOL);
            exit(1);
        }
        same('cbed_online', DB::connection()->getDatabaseName(), 'Expected database for the native tool smoke test');
        $request = chatRequest('How many Milk Production records are stored in CBED for 2025? Count the records, not the liters.');
        $request->setUserResolver(fn () => $admin);
        $response = $app->make(AthenaController::class)->chat($request, $data);
        if ($response->getStatusCode() !== 200) {
            fwrite(STDERR, 'FAIL Athena chat HTTP '.$response->getStatusCode().PHP_EOL);
            exit(1);
        }
        $reply = $response->getData(true);
        same(1, count($reply['data'] ?? []), 'Automatic function calling returns one CBED report');
        $result = $reply['data'][0];
        same('Milk Production', $result['source'], 'Groq chooses the expected module');
        same('2025-01-01', $result['filters']['date_from'] ?? null, 'Groq retains the requested start date');
        same('2025-12-31', $result['filters']['date_to'] ?? null, 'Groq retains the requested end date');
        $expected = DB::table('milk_records')->where('record_date', '>=', '2025-01-01')->where('record_date', '<', '2026-01-01')->count();
        same($expected, $result['totals']['records'], 'Native tool call retrieves the independently verified record count');
        same(true, str_contains($reply['message'], "Records · $expected"), 'Athena’s final answer agrees with independent SQL');
    } catch (Throwable $error) {
        $status = $error instanceof \Illuminate\Http\Client\RequestException ? ' HTTP '.$error->response->status() : '';
        $assertion = $error::class === RuntimeException::class ? explode(' expected ', $error->getMessage(), 2) : [];
        $details = count($assertion) === 2 ? ' '.$assertion[0].'.' : '';
        fwrite(STDERR, 'FAIL Groq model or completion check ('.$error::class.$status.').'.$details.PHP_EOL);
        exit(1);
    }
    echo "PASS authenticated Groq model lookup, native function call and live SQL comparison.\n";
    exit;
}

if (in_array('--live', $argv, true)) {
    same('mysql', DB::connection()->getDriverName(), 'Live connection uses the MySQL driver');
    same('cbed_online', DB::connection()->getDatabaseName(), 'Expected live database');
    DB::listen(function ($query) {
        if (! preg_match('/^\s*(?:select\b|set (?:session (?:max_execution_time|max_statement_time)|transaction read only)\b)/i', $query->sql)) {
            throw new RuntimeException('Unexpected SQL statement in live audit.');
        }
    });
    $dashboard = $app->make(DashboardController::class)->index(Request::create('/dashboard'))->getData();
    $totals = $run('animals')['totals'];
    same(DB::table('carabaos')->count(), $totals['matched_animals'], 'Inventory count matches stored animals');
    same(0, $run('animals', ['status' => 'Out'])['totals']['active'], 'Out contributes nothing to live inventory');
    $public = $data->publicDashboard();
    same($totals['dashboard_breedable'], $public['totals']['breedable'], 'Public breedable uses live inventory');
    same([], array_diff(array_keys($public['totals']), ['animals', 'live', 'dead', 'breedable', 'pregnant', 'lactating', 'dry']), 'Public data limits');
    $year = $dashboard['milkYear'];
    $dates = ['year' => $year];
    same((float) $dashboard['milkTotal'], $run('milk', $dates)['totals']['liters'], 'Milk matches production totals');
    $milkYear = DB::table('milk_records')->whereBetween('record_date', ["$year-01-01", "$year-12-31"]);
    same((float) (clone $milkYear)->sum('total_liters'), $run('milk', $dates)['totals']['liters'], 'Year filter matches independent SQL');
    $groups = $run('milk', $dates + ['group_by' => 'month', 'metric' => 'total'])['breakdown']['total_milk_liters_by_month'];
    foreach ($groups as $month => $liters) {
        same((float) (clone $milkYear)->where('record_date', 'like', $month.'%')->sum('total_liters'), (float) $liters, 'Monthly milk totals match SQL');
    }
    $matchedMilk = DB::table('milk_records as milk')
        ->join('carabaos as animal', 'animal.id', '=', 'milk.carabao_id')
        ->join('farmers as farmer', 'farmer.id', '=', DB::raw('COALESCE(milk.farmer_id, animal.farmer_id)'))
        ->join('cooperatives as coop', 'coop.id', '=', DB::raw('COALESCE(milk.cooperative_id, farmer.cooperative_id, animal.cooperative_id)'));
    $sample = (clone $matchedMilk)->whereNotNull('milk.record_date')->whereNotNull('animal.breed')
        ->whereNotNull('animal.classification')->where('animal.animal_id', '<>', '')
        ->first(['animal.animal_id', 'animal.breed', 'animal.classification', 'milk.record_date',
            'farmer.id as farmer_id', 'coop.id as cooperative_id']);
    same(true, $sample !== null, 'Live data contains a milk record linked to an animal, farmer and cooperative');
    $sampleYear = (int) substr($sample->record_date, 0, 4);
    $filteredMilk = $matchedMilk->where('animal.animal_id', $sample->animal_id)->where('animal.breed', $sample->breed)
        ->where('animal.classification', $sample->classification)->where('farmer.id', $sample->farmer_id)
        ->where('coop.id', $sample->cooperative_id)->whereBetween('milk.record_date', ["$sampleYear-01-01", "$sampleYear-12-31"]);
    $sampleFilters = ['year' => $sampleYear, 'cooperative' => (string) $sample->cooperative_id, 'farmer' => (string) $sample->farmer_id,
        'animal_id' => $sample->animal_id, 'breed' => $sample->breed, 'classification' => $sample->classification];
    same((float) $filteredMilk->sum('milk.total_liters'), $run('milk', $sampleFilters)['totals']['liters'], 'All six filters match live SQL');
    $monitoring = $app->make(ModuleController::class)->monitoring(Request::create('/monitoring', 'GET', ['year' => $year]))->getData();
    same($monitoring['consolidatedRows']->where('availability', '!=', 'Out')->count(),
        $run('monitoring_population', ['year' => $year])['totals']['live_animals'], 'Live monitoring counts exclude Out');

    $sources = [
        'breeding' => ['mating_records'], 'calves' => ['calves'], 'health' => ['health_records'],
        'milk' => ['milk_records'], 'mtd' => ['mtd_records'], 'monitoring' => ['monitoring_reports'],
        'bcs' => ['bcs_records'], 'exits' => ['nature_of_exits'], 'semen_bulls' => ['semen_bulls'],
        'semen_used' => ['semen_usage'], 'fhpr' => ['fhpr_records'], 'products' => ['cooperative_product_records'],
        'meat' => ['cooperative_product_records', ['product_type' => 'meat']],
        'manure' => ['cooperative_product_records', ['product_type' => 'manure']],
        'farmers' => ['farmers'], 'cooperatives' => ['cooperatives'], 'workbook_imports' => ['cooperative_workbook_imports'],
        'private_farmers' => ['agricultural_contacts', ['role' => 'private-farmers']],
        'milk_contacts' => ['agricultural_contacts', ['role' => ['milk-collectors', 'milk-producers']]],
    ];
    config([
        'services.athena.api_key' => 'gsk_fixture', 'services.athena.free_plan_confirmed' => true,
        'services.athena.base_url' => 'https://api.groq.com/openai/v1', 'services.athena.model' => AthenaGroq::MODEL,
        'cache.stores.file' => ['driver' => 'array'],
    ]);
    $plans = Http::sequence();
    foreach (array_keys($sources) as $name) {
        $module = in_array($name, ['meat', 'manure'], true) ? 'products' : $name;
        $filters = ['list' => true] + ($module === $name ? [] : ['product_type' => $name]);
        $plans->push(toolReply([compact('module', 'filters')]));
    }
    Http::preventStrayRequests();
    Http::fake(['https://api.groq.com/openai/v1/chat/completions' => $plans]);
    $preset = chatRequest('Summarize the current CBED data.');
    $preset->setUserResolver(fn () => $admin);
    $presetResult = $app->make(AthenaController::class)->chat($preset, $data)->getData(true);
    same($totals['active'], $presetResult['data'][0]['totals']['live'], 'Preset report uses live database totals');
    same(0, Http::recorded()->count(), 'Preset report uses no Groq requests');
    foreach ($sources as $name => $source) {
        [$table] = $source;
        $reference = DB::table($table);
        foreach ($source[1] ?? [] as $column => $value) {
            is_array($value) ? $reference->whereIn($column, $value) : $reference->where($column, $value);
        }
        $count = $reference->count();
        $request = chatRequest("Show $name records.");
        $request->setUserResolver(fn () => $admin);
        $response = $app->make(AthenaController::class)->chat($request, $data);
        same(200, $response->getStatusCode(), "$name chat response status");
        $reply = $response->getData(true);
        $result = $reply['data'][0];
        same($count, $result['totals']['records'], "$name count matches independent SQL");
        same($count, $result['page']['total'], "$name pagination total");
        same(min(AthenaData::PAGE_SIZE, $count), count($result['page']['rows']), "$name page size");
        $ids = array_column($result['page']['rows'], 'record_id');
        same(count($ids), (clone $reference)->whereIn('id', $ids)->count(), "$name returned record IDs exist within scope");
        same(true, str_contains($reply['message'], "Records · $count"), "$name chat text matches SQL count");
        echo "PASS $name live SQL, chat and record comparison.\n";
    }
    same(count($sources), Http::recorded()->count(), 'One Groq request per report');
    $activity = DB::table('activity_logs')->whereNotNull('description')->whereBetween('status', [200, 399])->count();
    same($activity, $run('activity', ['list' => true])['page']['total'], 'Successful activity total matches stored records');
    echo "PASS inventory, dashboard, monitoring population, activity and year/grouping on cbed_online.\n";
    exit;
}

$app->instance('env', 'testing');
config([
    'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
    'session.driver' => 'array', 'cache.default' => 'array',
    'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
    'cache.stores.file' => ['driver' => 'array'], 'services.athena.api_key' => 'gsk_test', 'services.athena.free_plan_confirmed' => true,
    'services.athena.base_url' => 'https://api.groq.com/openai/v1', 'services.athena.model' => AthenaGroq::MODEL,
]);

foreach ([
    'CREATE TABLE carabaos (id INTEGER PRIMARY KEY, animal_id TEXT, cooperative_id INTEGER, farmer_id INTEGER, registry_number TEXT, classification TEXT, status TEXT, sex TEXT, breed TEXT, birth_date TEXT, death_date TEXT, lactation_status TEXT, nature_of_exit TEXT, exit_reason TEXT)',
    'CREATE TABLE farmers (id INTEGER PRIMARY KEY, cooperative_id INTEGER, farmer_code TEXT, first_name TEXT, last_name TEXT)',
    'CREATE TABLE cooperatives (id INTEGER PRIMARY KEY, cooperative_name TEXT, cooperative_code TEXT)',
    'CREATE TABLE mating_records (id INTEGER PRIMARY KEY, carabao_id INTEGER, cooperative_id INTEGER, mating_date TEXT, mating_type TEXT, pregnancy_check_date TEXT, pregnancy_result TEXT, expected_calving_date TEXT, actual_calving_date TEXT)',
    'CREATE TABLE calves (id INTEGER PRIMARY KEY, calf_animal_id TEXT, dam_id INTEGER, birth_date TEXT, birth_outcome TEXT)',
    'CREATE TABLE health_records (id INTEGER PRIMARY KEY, carabao_id INTEGER, cooperative_id INTEGER, monitoring_date TEXT, source_data TEXT, record_category TEXT)',
    'CREATE TABLE milk_records (id INTEGER PRIMARY KEY, carabao_id INTEGER, farmer_id INTEGER, cooperative_id INTEGER, record_date TEXT, total_liters DECIMAL)',
    'CREATE TABLE monitoring_reports (id INTEGER PRIMARY KEY, cooperative_id INTEGER, report_date TEXT)',
    'CREATE TABLE monitoring_report_details (id INTEGER PRIMARY KEY, monitoring_report_id INTEGER, carabao_id INTEGER)',
    "INSERT INTO cooperatives VALUES (1, 'Bataan Farmers', 'BTF'), (2, 'Another Cooperative', 'AC')",
    "INSERT INTO farmers VALUES (1, 1, 'F1', 'Example', 'Farmer')",
    "INSERT INTO carabaos VALUES
        (1, 'TEST-1', 1, 1, 'REG1', 'CowLactating', 'Live', 'Female', 'Murrah', '2021-01-01', NULL, NULL, NULL, NULL),
        (2, 'TEST-2', 1, 1, 'REG2', 'HeiferPregnant', 'Live', 'F', 'Murrah', '2022-01-01', NULL, NULL, NULL, NULL),
        (3, 'TEST-3', 2, NULL, 'REG3', 'CowDry', 'Live', 'F', 'Murrah', '2022-01-01', NULL, NULL, NULL, NULL),
        (4, 'TEST-4', 1, 1, 'REG4', 'CowLactatingPregnant', 'Dead', 'F', 'Murrah', '2021-01-01', '2026-05-01', NULL, NULL, NULL),
        (5, 'TEST-5', 1, 1, 'REG5', 'CowDryPregnant', 'Live', 'F', 'Murrah', '2022-01-01', NULL, NULL, NULL, NULL),
        (6, 'TEST-6', 1, 1, 'REG6', 'CowLactatingPregnant', 'Out', 'F', 'Murrah', '2021-01-01', NULL, NULL, 'Transferred', NULL)",
    "INSERT INTO mating_records VALUES
        (1, 1, 1, '2025-11-01', 'AI', '2026-01-02', 'Positive', '2026-07-01', NULL),
        (2, 1, 1, '2025-11-01', 'AI', '2026-01-08', '+', '2026-07-01', NULL),
        (3, 2, 1, '2026-01-02', 'AI', NULL, 'Pending', NULL, NULL),
        (4, 3, 2, '2025-11-02', 'N', '2026-01-10', 'Positive', NULL, NULL),
        (5, 4, 1, '2026-01-02', 'AI', '2026-03-02', 'Positive', NULL, NULL),
        (6, 5, 1, '2025-11-01', 'AI', '2026-01-10', 'Positive', NULL, NULL),
        (7, 6, 1, '2025-11-01', 'AI', '2026-01-10', 'Positive', NULL, NULL)",
    "INSERT INTO calves VALUES (1, 'CALF-1', 5, '2026-03-02', 'Live')",
    "INSERT INTO health_records VALUES (1, 1, 1, '2026-04-01', '".json_encode([
        'services' => [['type' => 'Deworming'], ['type' => 'De-worming'], ['type' => 'Vaccination', 'selected' => 'false']],
    ])."', 'health_nutrition')",
    "INSERT INTO milk_records VALUES (1, 1, 1, 1, '2026-01-01', 10.5), (2, 3, NULL, 2, '2025-12-31', 20)",
    "INSERT INTO monitoring_reports VALUES (1, 1, '2026-01-01')",
    "INSERT INTO monitoring_report_details VALUES (1, 1, 1), (2, 1, 1)",
] as $statement) {
    DB::statement($statement);
}

\Illuminate\Support\Carbon::setTestNow('2026-11-21 12:00:00');
$totals = $run('animals')['totals'];
same(4, $totals['active'], 'Exclude dead and exited animals');
same(1, $run('animals', ['status' => 'Transferred'])['totals']['matched_animals'], 'Distinguish transferred animals from generic exits');
same(2, $totals['lactating'], 'Lactation uses current classification and subsequent calving');
same(2, $totals['confirmed_pregnant'], 'Use distinct current positive diagnoses only');
same(1, $totals['lactating_and_confirmed_pregnant'], 'Count lactation and pregnancy independently');
same(2, $totals['pregnancy_unknown'], 'Pending and completed pregnancies are unknown');
same(1, $run('animals', ['cooperative' => 'bTf'])['totals']['confirmed_pregnant'], 'Cooperative code filter');
same(1, $run('animals', ['farmer' => 'Example Farmer'])['totals']['confirmed_pregnant'], 'Farmer identity filter');
same('TEST-1', $run('animals', ['reproductive_status' => 'both', 'list' => true])['page']['rows'][0]['Animal ID'], 'Authorized matched animal list');
same(10.5, $run('milk', ['date_from' => '2026-01-01', 'date_to' => '2026-12-31'])['totals']['liters'], 'Milk date filter');
same('TEST-3', $run('milk', ['date_to' => '2025-12-31', 'list' => true])['page']['rows'][0]['animal_id'], 'Dated event record list');
same(1, $run('calves', ['date_from' => '2026-01-01'])['totals']['calf_births'], 'Calf births');
same(1, $run('calves', ['animal_id' => 'calf-1'])['totals']['calf_births'], 'Exact calf identity');
same(10.5, $run('milk', ['year' => 2026, 'cooperative' => 'btf', 'farmer' => 'F1',
    'animal_id' => 'test-1', 'breed' => 'murrah', 'classification' => 'Cow Lactating'])['totals']['liters'], 'All six event filters combine');
same(0.0, $run('milk', ['year' => 2025, 'animal_id' => 'test-1'])['totals']['liters'], 'Year and animal filters exclude other records');
same(0.0, $run('milk', ['breed' => 'Swamp'])['totals']['liters'], 'Breed filter excludes nonmatches');
same(0.0, $run('milk', ['classification' => 'Senior Bull'])['totals']['liters'], 'Classification filter excludes nonmatches');
same(3, $run('animals', ['birth_year' => 2021])['totals']['matched_animals'], 'Inventory year filter uses birth year');
same(['Deworming' => 1], $run('health')['breakdown']['services'], 'Count each selected health service once per record');
same(1, $run('health', ['service' => 'deworming'])['totals']['records'], 'Filter health service consistently');
same(['2025-Q4' => 20, '2026-Q1' => 10.5], $run('milk', ['group_by' => 'quarter', 'metric' => 'total'])['breakdown']['total_milk_liters_by_quarter'], 'Quarterly milk quantities');
same(1, $run('monitoring')['totals']['unique_linked_animals'], 'Unique monitored animals');
same(1, $run('monitoring', ['animal_id' => 'TEST-1', 'farmer' => 'F1', 'year' => 2026, 'breed' => 'Murrah'])['totals']['records'], 'Monitoring filters do not duplicate reports');
same(0, $run('monitoring', ['animal_id' => 'TEST-2'])['totals']['records'], 'Exclude monitoring reports without the animal');
same(0, $run('animals', ['cooperative' => 'No matching cooperative'])['totals']['matched_animals'], 'Empty scope');

same(401, $kernel->handle(Request::create('/athena/records', 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json']))->getStatusCode(), 'Guest record access denied');
same(401, $kernel->handle(chatRequest())->getStatusCode(), 'Guest chat access denied');
$controller = $app->make(AthenaController::class);

$request = chatRequest();
$request->setUserResolver(fn () => $admin);
$url = 'https://api.groq.com/openai/v1/chat/completions';
$reply = fn ($text) => ['choices' => [['finish_reason' => 'stop', 'message' => ['content' => $text]]]];
$queries = [['module' => 'animals', 'filters' => ['reproductive_status' => 'both', 'list' => true]]];
Http::preventStrayRequests();
Http::fake([$url => Http::sequence()
    ->push($reply('A carabao is a water buffalo.'))
    ->push($reply('CBED has 999 cows.'))
    ->push(toolReply($queries, 'Fabricated: 999 animals.'))
    ->push(toolReply([['module' => 'animals', 'filters' => ['sql' => 'SELECT * FROM users']]]))
    ->push(toolReply($queries, function: 'unknown_tool'))
    ->pushStatus(503)
    ->push([], 429, ['Retry-After' => '90'])]);
config(['services.athena.free_plan_confirmed' => false]);
$unconfirmed = $controller->chat($request, $data);
same(503, $unconfirmed->getStatusCode(), 'Unconfirmed Free Plan is fail-closed');
same(true, str_contains($unconfirmed->getData(true)['message'], 'GROQ_FREE_PLAN_CONFIRMED=true'), 'Unconfirmed Free Plan has a specific diagnostic');
same(0, Http::recorded()->count(), 'No request before the Free Plan confirmation');
config(['services.athena.free_plan_confirmed' => true]);
config(['services.athena.base_url' => 'https://provider.example/v1']);
same(503, $controller->chat($request, $data)->getStatusCode(), 'Non-Groq endpoint is blocked');
config(['services.athena.base_url' => 'https://api.groq.com/openai/v1', 'services.athena.model' => 'other-model']);
same(503, $controller->chat($request, $data)->getStatusCode(), 'Unapproved model is blocked');
config(['services.athena.model' => AthenaGroq::MODEL]);
same(0, Http::recorded()->count(), 'Invalid provider settings never send an HTTP request');
$general = $controller->chat(chatRequest('What is a carabao?'), $data);
same(200, $general->getStatusCode(), 'General chat succeeds');
same(true, str_contains($general->getData(true)['message'], 'A carabao is a water buffalo.'), 'General guidance is retained');
$fabricated = $controller->chat($request, $data)->getData(true);
same(false, str_contains($fabricated['message'], '999'), 'A data question without a query cannot return a model-provided count');
$result = $controller->chat($request, $data);
same(200, $result->getStatusCode(), 'Successful report');
$body = $result->getData(true);
same(false, str_contains($body['message'], '999'), 'Model-written claims are ignored for real CBED reports');
same(true, str_contains($body['message'], 'Lactating And Confirmed Pregnant · 1'), 'Chat text comes from Laravel results');
$page = $body['data'][0]['page'];
same(1, $page['total'], 'Report includes matching records');
$recordRequest = Request::create('/athena/records', 'POST', ['token' => $page['token'], 'page' => 2]);
$recordRequest->setUserResolver(fn () => $admin);
same([], $controller->records($recordRequest, $data)->getData(true)['page']['rows'], 'Page bounds');
$otherAdmin = clone $admin;
$otherAdmin->id = 102;
$recordRequest->setUserResolver(fn () => $otherAdmin);
try {
    $controller->records($recordRequest, $data);
    throw new RuntimeException('Missing pagination ownership check');
} catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
    same(403, $error->getStatusCode(), 'Pagination is bound to the original user');
}
same(422, $controller->chat($request, $data)->getStatusCode(), 'Model cannot submit arbitrary filters or SQL');
same(422, $controller->chat($request, $data)->getStatusCode(), 'Unknown tool is rejected');
same(502, $controller->chat($request, $data)->getStatusCode(), 'Provider HTTP failure is handled');
$limited = $controller->chat($request, $data);
same(429, $limited->getStatusCode(), 'Groq 429 is preserved');
same('90', $limited->headers->get('Retry-After'), 'Groq Retry-After is respected');
same(429, $controller->chat($request, $data)->getStatusCode(), 'Cooldown returns without another API request');
same(7, Http::recorded()->count(), 'One request per turn and no cooldown retry');
foreach (Http::recorded() as [$sent]) {
    same($url, $sent->url(), 'Only the Groq endpoint is used');
    same(AthenaGroq::MODEL, $sent->data()['model'], 'Only the selected Free Plan model is requested');
    same('on_demand', $sent->data()['service_tier'], 'Normal Free Plan service tier');
    same(AthenaGroq::TOOL, $sent->data()['tools'][0]['function']['name'], 'Groq receives the named native tool');
    same(false, str_contains(json_encode($sent->data()), 'TEST-1'), 'Animal-level rows stay out of the provider request');
}
\Illuminate\Support\Facades\Cache::store('file')->forget('athena:groq-cooldown');
Http::swap(new \Illuminate\Http\Client\Factory);
Http::preventStrayRequests();
Http::fake([$url => Http::response(toolReply([['module' => 'animals', 'filters' => ['farmer' => 'VALUE1']]]))]);
$privateInput = chatRequest('How many animals for farmer "Example Farmer"?');
$privateInput->setUserResolver(fn () => $admin);
$privateResult = $controller->chat($privateInput, $data);
same(200, $privateResult->getStatusCode(), 'An opaque farmer name still resolves locally');
same('Example Farmer', $privateResult->getData(true)['data'][0]['filters']['farmer'], 'Authorized farmer filter is restored locally');
same(false, str_contains(json_encode(Http::recorded()->first()[0]->data()), 'Example Farmer'), 'Typed farmer name never reaches Groq');
$credential = chatRequest('DB_PASSWORD=synthetic-only');
$credential->setUserResolver(fn () => $admin);
same(422, $controller->chat($credential, $data)->getStatusCode(), 'Credential-shaped input is rejected');
same(1, Http::recorded()->count(), 'Credential-shaped input does not cause an outbound call');

$namePrompt = new AthenaPrompt;
$nameMessages = $namePrompt->messages([['role' => 'user', 'content' => 'How many animals for farmer Milk Farmer?']], []);
same('how many animals for farmer VALUE1', $nameMessages[1]['content'], 'Scoped names made of reporting words still stay local');

$prompt = new AthenaPrompt;
$messages = $prompt->messages(
    [['role' => 'user', 'content' => 'Paano naman noong 2025?']],
    [['module' => 'animals', 'filters' => ['farmer' => 'Example Farmer', 'technician' => 'Test Person']]]
);
same(false, str_contains(json_encode($messages), 'Test Person'), 'Prior technician filters stay local');
same(false, str_contains(json_encode($messages), 'Example Farmer'), 'Prior farmer filters stay local');
same([['module' => 'animals', 'filters' => ['farmer' => 'Example Farmer', 'date_from' => '2025-02-01']]],
    $prompt->restore([['module' => 'animals', 'filters' => ['farmer' => 'VALUE2', 'date_from' => 'YEAR1-02-01']]]),
    'Follow-up filters and year-based date bounds are restored locally');
Http::fake(['https://api.groq.com/openai/v1/models' => Http::response(['data' => [
    ['id' => AthenaGroq::MODEL, 'active' => true],
]])]);
config(['services.athena.free_plan_confirmed' => false]);
same(true, (new AthenaGroq)->modelAvailable(), 'Model metadata lookup works without enabling inference');
echo "PASS isolated Athena query, permissions, grounding and Groq client tests.\n";
