<?php

// Run only against migrated CBED fixture databases. See docs/SUPABASE_MIGRATION.md.
require dirname(__DIR__).'/vendor/autoload.php';

use App\Models\User;
use App\Support\AthenaData;
use App\Support\TransactionActivity;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

$app = require dirname(__DIR__).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->instance('request', Request::create('/'));
$app->instance('env', 'testing');
set_exception_handler(function (Throwable $error): void {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
});
config([
    'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
    'cache.default' => 'array',
    'session.driver' => 'array',
    'session.domain' => null,
    'session.secure' => false,
]);

$db = DB::connection();
$postgres = $db->getDriverName() === 'pgsql';
$name = $postgres ? $db->scalar('SELECT current_schema()') : $db->getDatabaseName();
if (! preg_match('/\Acbed_(?:compat_)?fixture(?:_[a-z0-9_]+)?\z/', $name)) {
    fwrite(STDERR, "A dedicated CBED fixture database or schema is required.\n");
    exit(1);
}

$check = function (bool $ok, string $label): void {
    if (! $ok) {
        throw new RuntimeException($label);
    }
};

if (in_array('--seed', $argv, true)) {
    $check(! $postgres, 'Seed the MySQL fixture and use the transfer to populate PostgreSQL.');
    $db->transaction(function () use ($db) {
        $db->table('users')->insert([
            'id' => 501, 'name' => 'Fixture Admin', 'email' => 'admin@example.test',
            'password' => Hash::make('CBED-Fixture-Only-2030!'), 'role' => 'admin', 'is_active' => true,
        ]);
        $db->table('cooperatives')->insert(['id' => 101, 'cooperative_code' => 'FIXTURE', 'cooperative_name' => 'Fixture Cooperative']);
        $db->table('farmers')->insert(['id' => 201, 'cooperative_id' => 101, 'first_name' => 'Fixture', 'last_name' => 'Farmer']);
        $db->table('carabaos')->insert([
            ['id' => 302, 'animal_id' => 'FIXTURE-302', 'farmer_id' => 201, 'cooperative_id' => 101, 'dam_id' => null, 'sex' => 'Female'],
            ['id' => 301, 'animal_id' => 'FIXTURE-301', 'farmer_id' => 201, 'cooperative_id' => 101, 'dam_id' => 302, 'sex' => 'Female'],
        ]);
        $db->table('milk_records')->insert([
            'id' => 401, 'carabao_id' => 301, 'cooperative_id' => 101, 'record_date' => '2025-02-12',
            'morning_liters' => '5.25', 'afternoon_liters' => '2.50', 'total_liters' => '7.75',
            'source_data' => '{"milk_source":"cooperative"}',
        ]);
        $db->table('semen_bulls')->insert(['id' => 601, 'bull_id' => 'FIXTURE-BULL', 'bull_name' => 'Fixture Bull']);
        $db->table('mating_records')->insert([
            'id' => 701, 'carabao_id' => 302, 'mating_type' => 'AI', 'mating_date' => '2025-02-01',
            'pregnancy_result' => 'Positive', 'semen_bull_id' => 601,
        ]);
        $db->table('calves')->insert(['id' => 801, 'dam_id' => 302, 'calf_animal_id' => 'FIXTURE-CALF', 'birth_date' => '2025-12-08']);
        $db->table('nature_of_exits')->insert(['id' => 901, 'carabao_id' => 301, 'exit_date' => '2025-12-31', 'nature_of_exit' => 'Transfer']);
    });
    echo "Synthetic MySQL rows seeded.\n";
    exit(0);
}

$user = User::findOrFail(501);
$login = Request::create('/login', 'POST', ['email' => 'ADMIN@example.test', 'password' => 'CBED-Fixture-Only-2030!']);
$loginResponse = $kernel->handle($login);
$kernel->terminate($login, $loginResponse);
$check($loginResponse->isRedirect(route('dashboard.page')) && Auth::id() === $user->id, 'Fixture login failed.');
$duplicateSignup = Request::create('/signup', 'POST', [
    'first_name' => 'Duplicate', 'last_name' => 'Fixture', 'email' => 'ADMIN@example.test',
    'password' => 'CBED-Fixture-Only-2030!', 'password_confirmation' => 'CBED-Fixture-Only-2030!', 'role' => 'admin',
], server: ['HTTP_ACCEPT' => 'application/json']);
$duplicateResponse = $kernel->handle($duplicateSignup);
$kernel->terminate($duplicateSignup, $duplicateResponse);
$check($duplicateResponse->getStatusCode() === 422, 'Mixed-case duplicate email was not rejected.');
$check((int) $db->table('farmers')->where('id', 201)->value('cooperative_id') === 101, 'Farmer relationship was lost.');
$check((int) $db->table('carabaos')->where('id', 301)->value('dam_id') === 302, 'Animal parent relationship was lost.');

$athena = app(AthenaData::class);
$milk = $athena->run($user, ['module' => 'milk', 'filters' => ['metric' => 'total', 'group_by' => 'month']]);
$check(str_contains(json_encode($milk, JSON_THROW_ON_ERROR), '7.75'), 'Athena milk aggregate differs.');

$db->beginTransaction();
try {
    TransactionActivity::setCaptureKey($db, 'compat-fixture-activity');
    $id = $db->table('farmers')->insertGetId(['first_name' => 'Temporary', 'last_name' => 'Fixture', 'cooperative_id' => 101]);
    $check((int) $id > 201, 'Farmer sequence was not advanced.');
    $db->table('farmers')->where('id', $id)->update(['first_name' => 'Updated']);
    $check($db->table('farmers')->where('id', $id)->value('first_name') === 'Updated', 'Farmer update failed.');
    $db->table('farmers')->where('id', $id)->delete();
    $check($db->table('activity_row_changes')->where('operation_key', 'compat-fixture-activity')->count() === 3, 'Activity capture missed a write.');
} finally {
    $db->rollBack();
    TransactionActivity::setCaptureKey($db, null);
}

$paths = [
    '/dashboard?milk_year=2025', '/farmers', '/private-farmers?search=fixture', '/cooperatives',
    '/milk-contacts?search=fixture', '/carabaos', '/mating', '/calves', '/health?search=fixture',
    '/bcs?search=fixture', '/milk?year=2025&quarter=Q1&milk_source=cooperative', '/fhpr', '/mtd',
    '/exits?search=transfer&year=2025', '/admin/semen-bulls', '/admin/semen-bulls-api?analytics=1&year=2025',
    '/monitoring?report_specification=other', '/monitoring/cooperatives/101/animals', '/activity-logs?year=2025', '/signup',
    '/imports/cooperative-workbook', '/admin/cooperatives/export', '/admin/farmers/template',
];
$failures = [];
foreach ($paths as $path) {
    $request = Request::create($path);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    if ($response->getStatusCode() !== 200) {
        $failures[] = $path.' ('.$response->getStatusCode().')';
    } elseif ($response instanceof StreamedResponse) {
        ob_start();
        try {
            $response->sendContent();
            $check(str_starts_with((string) ob_get_contents(), "PK\x03\x04"), 'Excel export did not return an XLSX archive.');
        } finally {
            ob_end_clean();
        }
    }
}

$workbookPath = tempnam(sys_get_temp_dir(), 'cbed-fixture-');
$check($workbookPath !== false, 'Could not allocate a temporary workbook.');
$db->beginTransaction();
try {
    $book = new Spreadsheet();
    $book->getActiveSheet()->fromArray([
        ['No.', 'Cooperative Name', 'Province', 'Municipality', 'Barangay'],
        ['FIXTURE-XLSX', 'Workbook Fixture', 'Test Province', 'Test Municipality', 'Test Barangay'],
    ]);
    (new Xlsx($book))->save($workbookPath);
    $book->disconnectWorksheets();

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $request = Request::create('/admin/cooperatives/import', 'POST', files: [
            'file' => new UploadedFile($workbookPath, 'fixture.xlsx', test: true),
        ]);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        $check($response->isRedirection(), 'Cooperative spreadsheet import failed.');
    }
    $check($db->table('cooperatives')->where('cooperative_code', 'FIXTURE-XLSX')->count() === 1, 'Repeated workbook import produced duplicate rows.');

    $book = new Spreadsheet();
    $book->getActiveSheet()->setTitle('BCS')->fromArray([
        ['registry_number', 'record_date', 'body_condition_score'],
        ['FIXTURE-302', '2025-03-20', 3.5],
    ]);
    (new Xlsx($book))->save($workbookPath);
    $book->disconnectWorksheets();
    $request = Request::create('/imports/cooperative-workbook/101/bcs', 'POST', files: [
        'file' => new UploadedFile($workbookPath, 'fixture-bcs.xlsx', test: true),
    ]);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    $check($response->isRedirection() && $db->table('bcs_records')->where('registry_number', 'FIXTURE-302')->count() === 1,
        'Cooperative workbook did not import the BCS sheet.');

    $request = Request::create('/monitoring/reports', 'POST', [
        'cooperative_id' => 101, 'monitoring_date' => '2025-04-02',
        'rows' => [['carabao_id' => 302, 'availability_status' => 'available', 'body_condition_score' => 3.75]],
    ]);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    $check($response->isRedirection() && (float) $db->table('bcs_records')
        ->where('carabao_id', 302)->where('record_date', '2025-04-02')->value('body_condition_score') === 3.75,
        'Monitoring report did not populate the BCS module.');

    $nameId = $db->table('farmers')->insertGetId([
        'first_name' => 'Peña', 'last_name' => 'Zábala', 'cooperative_id' => 101,
        'created_at' => '2025-03-15 08:00:00',
    ]);
    $findName = function (string $search) use ($kernel) {
        $query = http_build_query([
            'directory' => 1, 'search' => $search, 'year' => 2025, 'quarter' => 1,
            'dateFrom' => '2025-03-15', 'dateTo' => '2025-03-15', 'analytics' => 1,
        ]);
        $request = Request::create('/admin/farmers/data?'.$query);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        return $response instanceof \Illuminate\Http\JsonResponse && $response->isSuccessful()
            ? $response->getData(true)
            : throw new RuntimeException('Filtered farmer directory request failed.');
    };
    $mixedCase = $findName('pEÑa');
    $check($mixedCase['total'] === 1 && (int) $mixedCase['farmers'][0]['id'] === (int) $nameId,
        'Mixed-case accented farmer search failed.');
    $check($findName('%')['total'] === 0, 'Farmer directory search treated a literal percent as a wildcard.');
    $accentless = $findName('pena')['total'];
    echo "Accentless search for an accented name returned $accentless match(es).\n";
} finally {
    $db->rollBack();
    unlink($workbookPath);
}

$other = DB::build($db->getConfig());
$db->beginTransaction();
$other->beginTransaction();
try {
    $db->table('farmers')->where('id', 201)->lockForUpdate()->first();
    $other->statement($postgres ? "SET LOCAL lock_timeout = '500ms'" : 'SET SESSION innodb_lock_wait_timeout = 1');
    $blocked = false;
    try {
        $other->table('farmers')->where('id', 201)->lockForUpdate()->first();
    } catch (QueryException $exception) {
        $blocked = $postgres ? $exception->getCode() === '55P03' : ($exception->errorInfo[1] ?? null) === 1205;
    }
    $check($blocked, 'A second connection bypassed the farmer row lock.');
} finally {
    $other->rollBack();
    $db->rollBack();
    $other->disconnect();
}

$logout = Request::create('/logout', 'POST');
$logoutResponse = $kernel->handle($logout);
$kernel->terminate($logout, $logoutResponse);
$check($logoutResponse->isRedirection() && ! Auth::check(), 'Fixture logout failed.');
foreach ($failures as $failure) {
    fwrite(STDERR, "Failed route $failure\n");
}
echo $db->getDriverName().': '.(count($paths) - count($failures)).'/'.count($paths)." routes passed.\n";
exit($failures === [] ? 0 : 1);
