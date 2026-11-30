<?php

use App\Exports\PayrollReportExport;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

uses(RefreshDatabase::class);

function makePayrollReportFixture(Client $client, User $user): Employee
{
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP001', 'sim_id' => 'SIM001', 'full_name' => 'Ananda Julian']);
    $shift = Shift::factory()->create(['client_id' => $client->getKey()]);
    $unit = Unit::factory()->create(['client_id' => $client->getKey()]);
    $productId = DB::table('products')->insertGetId([
        'client_id' => $client->getKey(), 'sku' => 'SKU1', 'name' => 'Produk 1', 'unit_id' => $unit->getKey(),
        'po_price' => 0, 'employee_rate' => 0, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $realizationId = DB::table('work_realizations')->insertGetId([
        'client_id' => $client->getKey(), 'work_date' => '2026-08-10', 'shift_id' => $shift->getKey(), 'product_id' => $productId,
        'sku_snapshot' => 'SKU1', 'product_name_snapshot' => 'Produk 1', 'unit_name_snapshot' => 'PCS', 'total_output' => 100,
        'start_time' => '08:00', 'end_time' => '16:00', 'created_by' => $user->getKey(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('realization_employees')->insert([
        'client_id' => $client->getKey(), 'work_realization_id' => $realizationId, 'employee_id' => $employee->getKey(),
        'rate_category_snapshot' => 'baru', 'rate_per_unit_snapshot' => 100, 'gross_amount' => 500000, 'created_at' => now(),
    ]);

    return $employee;
}

it('renders the payroll report page with a default current-month period', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('reports.payroll'));

    $response->assertOk();
    $response->assertViewHas('period', now()->format('Y-m'));
    $response->assertSee('data-payroll-period');
    $response->assertDontSee('data-payroll-date-from');
    $response->assertDontSee('data-payroll-date-to');
    $response->assertSee('data-payroll-export-excel');
    $response->assertSee('data-payroll-export-pdf');
    $response->assertSee('<th>ID Karyawan</th>', false);
    $response->assertSee('<th>SIM ID</th>', false);
    $response->assertSee('<th>Gaji bersih</th>', false);
    $response->assertSee('<th>Gaji kotor</th>', false);
    $response->assertSee('<th>BPJS Kesehatan</th>', false);
    $response->assertSee('<th>BPJS Ketenagakerjaan</th>', false);
    $response->assertSee('<th>Seragam (Kaos/Celana)</th>', false);
    $response->assertDontSee('<th>Aksi</th>', false);
    $response->assertDontSee('Slip gaji');
});

it('limits leader payroll to the linked employee record', function () {
    $leader = User::factory()->create();
    $client = Client::factory()->create();
    $role = Role::query()->where('code', 'leader')->firstOrFail();
    $leader->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $employee = makePayrollReportFixture($client, $leader);
    $employee->update(['user_id' => $leader->getKey()]);
    Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP002', 'full_name' => 'Bukan Leader']);

    $response = $this->actingAs($leader)
        ->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('reports.payroll').'?draw=1&start=0&length=10&period=2026-08');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.sim_id', 'SIM001')
        ->assertJsonPath('data.0.full_name', 'Ananda Julian');
});

it('hides payroll export controls from own payroll users', function () {
    $user = User::factory()->create();
    $client = Client::factory()->create();
    $role = Role::query()->where('code', 'leader')->firstOrFail();
    $user->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('reports.payroll'));

    $response->assertOk()
        ->assertDontSee('Export mengikuti periode aktif')
        ->assertDontSee('data-payroll-export-excel', false)
        ->assertDontSee('data-payroll-export-pdf', false)
        ->assertDontSee('Unduh laporan');
});

it('uses the requirement order for payroll export columns', function () {
    $export = new PayrollReportExport(1, '2026-09-01', '2026-09-30');

    expect($export->headings())->toBe([
        'No',
        'ID Karyawan',
        'SIM ID',
        'Nama Lengkap',
        'Jenis Kelamin',
        'Total Hari Masuk',
        'Gaji Bersih',
        'Gaji Kotor',
        'BPJS Kesehatan',
        'BPJS Ketenagakerjaan',
        'Seragam (Kaos/Celana)',
        'Perlengkapan Kerja',
        'Uang Makan',
        'DP Gaji',
        'Koreksi Pengurangan',
        'Koreksi Penambahan',
    ]);
});

it('subtracts the health BPJS amount and employment BPJS percentage from gross salary', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = makePayrollReportFixture($client, $user);
    $period = DB::table('deduction_periods')->insertGetId([
        'client_id' => $client->getKey(), 'month' => '2026-08-01', 'status' => 'locked',
        'created_by' => $user->getKey(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('employee_deductions')->insert([
        'client_id' => $client->getKey(), 'deduction_period_id' => $period, 'employee_id' => $employee->getKey(),
        'bpjs_health_amount' => 30000, 'bpjs_employment_percent' => 2,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('reports.payroll').'?draw=1&start=0&length=10&period=2026-08');

    $response->assertOk();
    $response->assertJsonPath('data.0.bpjs_health', 30000);
    $response->assertJsonPath('data.0.bpjs_employment', 10000);
    $response->assertJsonPath('data.0.net_salary', 460000);
});

it('searches the payroll report by employee name', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    makePayrollReportFixture($client, $user);
    $columns = array_map(
        fn (string $column): array => ['data' => $column, 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
        ['employee_no', 'sim_id', 'full_name', 'gender', 'attendance_days', 'net_salary', 'gross_salary', 'bpjs_health', 'bpjs_employment', 'uniform_amount', 'equipment_amount', 'meal_amount', 'salary_advance_value', 'correction_minus', 'correction_plus'],
    );
    $columns[5]['searchable'] = 'false';
    $columns[5]['orderable'] = 'false';
    $columns[7]['searchable'] = 'false';
    $columns[7]['orderable'] = 'false';
    $columns[8]['searchable'] = 'false';
    $columns[8]['orderable'] = 'false';

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('reports.payroll').'?'.http_build_query([
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'period' => '2026-08',
            'search' => ['value' => 'ananda', 'regex' => 'false'],
            'columns' => $columns,
            'order' => [['column' => 1, 'dir' => 'asc']],
        ]));

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.full_name', 'Ananda Julian');
});

it('downloads the payroll report as an Excel file for the selected period', function () {
    Excel::fake();
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('reports.payroll.export.excel', ['period' => '2026-08']))
        ->assertOk();

    Excel::assertDownloaded('laporan-payroll-2026-08.xlsx', function (PayrollReportExport $export): bool {
        return true;
    });
});

it('downloads the payroll report as a PDF file for the selected period', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('reports.payroll.export.pdf', ['period' => '2026-08']));

    $response->assertOk();
    expect($response->getContent())->toStartWith('%PDF');
});

it('filters payroll attendance and gross salary by the selected period', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP001', 'full_name' => 'Ananda Julian']);
    $shift = Shift::factory()->create(['client_id' => $client->getKey()]);
    $unit = Unit::factory()->create(['client_id' => $client->getKey()]);

    $productId = DB::table('products')->insertGetId([
        'client_id' => $client->getKey(), 'sku' => 'SKU1', 'name' => 'Produk 1', 'unit_id' => $unit->getKey(),
        'po_price' => 0, 'employee_rate' => 0, 'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $insideRealizationId = DB::table('work_realizations')->insertGetId([
        'client_id' => $client->getKey(), 'work_date' => '2026-08-10', 'shift_id' => $shift->getKey(), 'product_id' => $productId,
        'sku_snapshot' => 'SKU1', 'product_name_snapshot' => 'Produk 1', 'unit_name_snapshot' => 'PCS', 'total_output' => 100,
        'start_time' => '08:00', 'end_time' => '16:00', 'created_by' => $user->getKey(),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $outsideRealizationId = DB::table('work_realizations')->insertGetId([
        'client_id' => $client->getKey(), 'work_date' => '2026-09-10', 'shift_id' => $shift->getKey(), 'product_id' => $productId,
        'sku_snapshot' => 'SKU1', 'product_name_snapshot' => 'Produk 1', 'unit_name_snapshot' => 'PCS', 'total_output' => 100,
        'start_time' => '08:00', 'end_time' => '16:00', 'created_by' => $user->getKey(),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    DB::table('realization_employees')->insert([
        ['client_id' => $client->getKey(), 'work_realization_id' => $insideRealizationId, 'employee_id' => $employee->getKey(), 'rate_category_snapshot' => 'baru', 'rate_per_unit_snapshot' => 100, 'gross_amount' => 50000, 'created_at' => now()],
        ['client_id' => $client->getKey(), 'work_realization_id' => $outsideRealizationId, 'employee_id' => $employee->getKey(), 'rate_category_snapshot' => 'baru', 'rate_per_unit_snapshot' => 100, 'gross_amount' => 70000, 'created_at' => now()],
    ]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('reports.payroll').'?draw=1&start=0&length=10&period=2026-08');

    $response->assertOk();
    $response->assertJsonPath('data.0.employee_no', 'EMP001');
    $response->assertJsonPath('data.0.attendance_days', 1);
    // MySQL returns SUM() over a BIGINT column as a decimal string, so compare the amount
    // numerically: the contract is that only the in-range 50000 row counts, not its PHP type.
    expect((int) $response->json('data.0.gross_salary'))->toBe(50000);
});

it('counts realizations from another client in the employee payroll', function () {
    $user = User::factory()->superAdmin()->create();
    $employeeClient = Client::factory()->create();
    $realizationClient = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $employeeClient->getKey(), 'employee_no' => 'EMP001', 'full_name' => 'Ananda Julian']);
    $shift = Shift::factory()->create(['client_id' => $realizationClient->getKey()]);
    $unit = Unit::factory()->create(['client_id' => $realizationClient->getKey()]);
    $productId = DB::table('products')->insertGetId([
        'client_id' => $realizationClient->getKey(), 'sku' => 'SKU1', 'name' => 'Produk 1', 'unit_id' => $unit->getKey(),
        'po_price' => 0, 'employee_rate' => 0, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $realizationId = DB::table('work_realizations')->insertGetId([
        'client_id' => $realizationClient->getKey(), 'work_date' => '2026-08-10', 'shift_id' => $shift->getKey(), 'product_id' => $productId,
        'sku_snapshot' => 'SKU1', 'product_name_snapshot' => 'Produk 1', 'unit_name_snapshot' => 'PCS', 'total_output' => 100,
        'start_time' => '08:00', 'end_time' => '16:00', 'created_by' => $user->getKey(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('realization_employees')->insert([
        'client_id' => $realizationClient->getKey(), 'work_realization_id' => $realizationId, 'employee_id' => $employee->getKey(),
        'rate_category_snapshot' => 'baru', 'rate_per_unit_snapshot' => 100, 'gross_amount' => 50000, 'created_at' => now(),
    ]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $employeeClient->getKey()])
        ->getJson(route('reports.payroll').'?draw=1&start=0&length=10&period=2026-08');

    $response->assertOk();
    $response->assertJsonPath('data.0.attendance_days', 1);
    expect((int) $response->json('data.0.gross_salary'))->toBe(50000);
});

it('adds up the health BPJS amount of every week in the period', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = makePayrollReportFixture($client, $user);
    foreach ([1 => 10000, 2 => 15000] as $week => $amount) {
        $period = DB::table('deduction_periods')->insertGetId([
            'client_id' => $client->getKey(), 'month' => '2026-08-01', 'week_no' => $week, 'status' => 'draft',
            'created_by' => $user->getKey(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('employee_deductions')->insert([
            'client_id' => $client->getKey(), 'deduction_period_id' => $period, 'employee_id' => $employee->getKey(),
            'bpjs_health_amount' => $amount, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('reports.payroll').'?draw=1&start=0&length=10&period=2026-08')
        ->assertOk()
        ->assertJsonPath('data.0.bpjs_health', 25000)
        ->assertJsonPath('data.0.net_salary', 475000);
});
