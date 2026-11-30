<?php

use App\Exports\WorkReportExport;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

uses(RefreshDatabase::class);

function makeAssignedRealization(Client $client, User $admin, Employee $employee): int
{
    $shift = Shift::factory()->create(['client_id' => $client->getKey()]);
    $unit = Unit::factory()->create(['client_id' => $client->getKey()]);
    $product = Product::query()->create([
        'client_id' => $client->getKey(), 'sku' => 'SKU-WR-'.uniqid(), 'name' => 'Produk', 'unit_id' => $unit->getKey(),
        'po_price' => 0, 'employee_rate' => 0, 'status' => 'active',
    ]);

    $realizationId = DB::table('work_realizations')->insertGetId([
        'client_id' => $client->getKey(), 'work_date' => now()->toDateString(), 'shift_id' => $shift->getKey(), 'product_id' => $product->getKey(),
        'sku_snapshot' => $product->sku, 'product_name_snapshot' => $product->name, 'unit_name_snapshot' => 'PCS',
        'total_output' => 100, 'start_time' => '08:00', 'end_time' => '16:00', 'created_by' => $admin->getKey(),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    DB::table('realization_employees')->insert([
        'client_id' => $client->getKey(), 'work_realization_id' => $realizationId, 'employee_id' => $employee->getKey(),
        'rate_category_snapshot' => $employee->rate_category, 'rate_per_unit_snapshot' => 0, 'allocation_output' => null,
        'gross_amount' => 0, 'created_at' => now(),
    ]);

    return $realizationId;
}

it('lists every assigned realization', function () {
    $admin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey()]);
    makeAssignedRealization($client, $admin, $employee);
    makeAssignedRealization($client, $admin, $employee);

    $response = $this->actingAs($admin)->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('reports.work').'?draw=1&start=0&length=10');

    $response->assertOk();
    $response->assertJsonCount(2, 'data')->assertJsonMissingPath('data.0.status');
});

it('exports assigned realizations using the selected date range', function () {
    Excel::fake();
    $admin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey()]);
    $includedId = makeAssignedRealization($client, $admin, $employee);
    $excludedId = makeAssignedRealization($client, $admin, $employee);

    DB::table('work_realizations')->where('id', $includedId)->update(['work_date' => '2026-09-08']);
    DB::table('work_realizations')->where('id', $excludedId)->update(['work_date' => '2026-10-01']);

    $response = $this->actingAs($admin)->withSession(['current_client_id' => $client->getKey()])
        ->get(route('reports.work.export.excel', ['date_from' => '2026-09-01', 'date_to' => '2026-09-30']));

    $response->assertOk();
    Excel::assertDownloaded('hasil-pekerjaan-2026-09-01-2026-09-30.xlsx', function (WorkReportExport $export) use ($includedId, $excludedId): bool {
        $realizationIds = $export->query()->pluck('realization_id')->all();

        return $export->headings()[2] === 'ID Karyawan'
            && array_slice($export->headings(), 8) === ['Durasi kerja (menit)', 'Qty total', 'Qty', 'Harga PO', 'Harga borongan', 'Deskripsi']
            && in_array($includedId, $realizationIds, true)
            && ! in_array($excludedId, $realizationIds, true);
    });
});

it('reads the report row fields from the assigned realization', function () {
    $admin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create([
        'client_id' => $client->getKey(),
        'employee_no' => 'EMPRPT001',
        'sim_id' => 'SIM-REAL-001',
        'full_name' => 'Karyawan Realisasi',
    ]);
    $realizationId = makeAssignedRealization($client, $admin, $employee);

    DB::table('work_realizations')->where('id', $realizationId)->update([
        'work_date' => '2026-09-08',
        'product_name_snapshot' => 'Produk dari Realisasi',
        'total_output' => 380,
        'report' => 'Catatan dari realisasi',
    ]);
    DB::table('realization_employees')->where('work_realization_id', $realizationId)->update(['rate_per_unit_snapshot' => 500]);
    DB::table('products')->where('id', DB::table('work_realizations')->where('id', $realizationId)->value('product_id'))->update([
        'po_price' => 4000,
        'employee_rate' => 999,
    ]);

    $response = $this->actingAs($admin)->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('reports.work').'?draw=1&start=0&length=10');

    $response->assertOk()
        ->assertJsonPath('data.0.work_date', '08/09/2026')
        ->assertJsonPath('data.0.employee_no', 'EMPRPT001')
        ->assertJsonPath('data.0.sim_id', 'SIM-REAL-001')
        ->assertJsonPath('data.0.full_name', 'Karyawan Realisasi')
        ->assertJsonPath('data.0.product_name', 'Produk dari Realisasi')
        ->assertJsonPath('data.0.duration_minutes', '480')
        ->assertJsonPath('data.0.qty_total', '380')
        ->assertJsonPath('data.0.qty', '380')
        ->assertJsonPath('data.0.po_amount', 'Rp 1.520.000')
        ->assertJsonPath('data.0.employee_amount', 'Rp 190.000')
        ->assertJsonPath('data.0.description', 'Catatan dari realisasi');
});

it('splits quantity and prices equally among every assigned employee', function () {
    $admin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employees = Employee::factory()->count(3)->create(['client_id' => $client->getKey()]);
    $realizationId = makeAssignedRealization($client, $admin, $employees[0]);
    foreach ([$employees[1], $employees[2]] as $employee) {
        DB::table('realization_employees')->insert([
            'client_id' => $client->getKey(), 'work_realization_id' => $realizationId, 'employee_id' => $employee->getKey(),
            'rate_category_snapshot' => $employee->rate_category, 'rate_per_unit_snapshot' => 0, 'allocation_output' => null,
            'gross_amount' => 0, 'created_at' => now(),
        ]);
    }
    DB::table('realization_employees')->where('work_realization_id', $realizationId)->update(['rate_per_unit_snapshot' => 300]);
    DB::table('products')->where('id', DB::table('work_realizations')->where('id', $realizationId)->value('product_id'))->update(['po_price' => 1200]);

    $rows = $this->actingAs($admin)->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('reports.work').'?draw=1&start=0&length=10')
        ->assertOk()
        ->json('data');

    expect($rows)->toHaveCount(3);
    foreach ($rows as $row) {
        expect($row)->toMatchArray(['qty_total' => '100', 'qty' => '33,333', 'po_amount' => 'Rp 40.000', 'employee_amount' => 'Rp 10.000']);
    }

    $export = new WorkReportExport($client->getKey());
    expect(array_slice($export->map($export->query()->first()), 8, 5))->toBe([480, 100.0, 33.333, 40000.0, 10000.0]);
});

it('still divides by every assigned employee when an employee only sees their own row', function () {
    $admin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $role = Role::query()->firstOrCreate(['code' => 'employee'], ['name' => 'Karyawan']);
    $role->permissions()->syncWithoutDetaching([Permission::query()->firstOrCreate(['code' => 'menu.work-reports'], ['name' => 'Menu: Hasil Pekerjaan'])->getKey()]);
    $user = User::factory()->create();
    $user->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $own = Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => $user->getKey()]);
    $colleague = Employee::factory()->create(['client_id' => $client->getKey()]);
    $realizationId = makeAssignedRealization($client, $admin, $own);
    DB::table('realization_employees')->insert([
        'client_id' => $client->getKey(), 'work_realization_id' => $realizationId, 'employee_id' => $colleague->getKey(),
        'rate_category_snapshot' => $colleague->rate_category, 'rate_per_unit_snapshot' => 0, 'allocation_output' => null,
        'gross_amount' => 0, 'created_at' => now(),
    ]);

    $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('reports.work').'?draw=1&start=0&length=10')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.employee_no', $own->employee_no)
        ->assertJsonPath('data.0.qty', '50');
});

it('reports the work duration in minutes', function (?string $start, ?string $end, string $expected) {
    $admin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $realizationId = makeAssignedRealization($client, $admin, Employee::factory()->create(['client_id' => $client->getKey()]));
    DB::table('work_realizations')->where('id', $realizationId)->update(['start_time' => $start, 'end_time' => $end]);

    $this->actingAs($admin)->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('reports.work').'?draw=1&start=0&length=10')
        ->assertOk()
        ->assertJsonPath('data.0.duration_minutes', $expected);
})->with([
    'same day' => ['08:00', '16:30', '510'],
    'past midnight' => ['22:30', '06:30', '480'],
    'missing end time' => ['08:00', null, '—'],
]);

it('leaves quantity and prices blank while the output is not recorded', function () {
    $admin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $realizationId = makeAssignedRealization($client, $admin, Employee::factory()->create(['client_id' => $client->getKey()]));
    DB::table('work_realizations')->where('id', $realizationId)->update(['total_output' => null]);

    $row = $this->actingAs($admin)->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('reports.work').'?draw=1&start=0&length=10')
        ->assertOk()
        ->json('data.0');

    expect($row)->toMatchArray(['qty_total' => '—', 'qty' => '—', 'po_amount' => '—', 'employee_amount' => '—']);
});

it('formats the price cells in the Excel export', function () {
    $export = new WorkReportExport(1);
    $sheet = (new Spreadsheet)->getActiveSheet();
    $sheet->setCellValue('L2', 40000);

    $export->styles($sheet);

    expect($sheet->getStyle('L2')->getNumberFormat()->getFormatCode())->toBe('[$Rp-421] #,##0;[Red]-[$Rp-421] #,##0')
        ->and($sheet->getStyle('M2')->getNumberFormat()->getFormatCode())->toBe('[$Rp-421] #,##0;[Red]-[$Rp-421] #,##0');
});

it('searches the work report by employee name', function () {
    $admin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create([
        'client_id' => $client->getKey(),
        'sim_id' => 'SIM-AGUS-001',
        'full_name' => 'Agus Search',
    ]);
    makeAssignedRealization($client, $admin, $employee);
    $columns = array_map(
        fn (string $column): array => ['data' => $column, 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
        ['work_date', 'employee_no', 'sim_id', 'full_name', 'shift_name', 'sku_snapshot', 'product_name', 'duration_minutes', 'qty_total', 'qty', 'po_amount', 'employee_amount', 'description'],
    );
    $columns[7]['searchable'] = 'false';
    $columns[9]['searchable'] = 'false';
    $columns[10]['searchable'] = 'false';
    $columns[11]['searchable'] = 'false';

    $response = $this->actingAs($admin)->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('reports.work').'?'.http_build_query([
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => 'agus', 'regex' => 'false'],
            'columns' => $columns,
            'order' => [['column' => 1, 'dir' => 'asc']],
        ]));

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.full_name', 'Agus Search');
});

it('renders the output columns without target, status, or a status filter', function () {
    $admin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $response = $this->actingAs($admin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('reports.work'));

    $response->assertOk()
        ->assertSeeInOrder(['<th>Durasi kerja (menit)</th>', '<th>Qty total</th>', '<th>Qty</th>', '<th>Harga PO</th>', '<th>Harga borongan</th>', '<th>Deskripsi</th>'], false)
        ->assertDontSee('Harga target')
        ->assertDontSee('Harga aktual')
        ->assertDontSee('Status tercapai')
        ->assertDontSee('data-work-status', false)
        ->assertDontSee('Semua status');
});

it('only lists realizations assigned to an employee, not unassigned ones', function () {
    $admin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey()]);
    makeAssignedRealization($client, $admin, $employee);

    // An unassigned realization (no row in realization_employees) must not appear.
    DB::table('work_realizations')->insert([
        'client_id' => $client->getKey(), 'work_date' => now()->toDateString(), 'created_by' => $admin->getKey(),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $response = $this->actingAs($admin)->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('reports.work').'?draw=1&start=0&length=10');

    $response->assertOk()->assertJsonCount(1, 'data');
});

it('ignores a legacy status filter parameter', function () {
    $admin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey()]);
    makeAssignedRealization($client, $admin, $employee);
    makeAssignedRealization($client, $admin, $employee);

    $response = $this->actingAs($admin)->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('reports.work').'?draw=1&start=0&length=10&status=assigned');

    $response->assertOk()->assertJsonCount(2, 'data');
});

it('ignores an undefined legacy status filter parameter', function () {
    $admin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey()]);
    makeAssignedRealization($client, $admin, $employee);

    $response = $this->actingAs($admin)->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('reports.work').'?draw=1&start=0&length=10&status=undefined');

    $response->assertOk()->assertJsonCount(1, 'data');
});

it('only reports products and work results from the active client', function () {
    $admin = User::factory()->superAdmin()->create();
    $activeClient = Client::factory()->create(['name' => 'PT Client Aktif']);
    $otherClient = Client::factory()->create(['name' => 'PT Client Lain']);
    $activeEmployee = Employee::factory()->create(['client_id' => $activeClient->getKey()]);
    $otherEmployee = Employee::factory()->create(['client_id' => $otherClient->getKey()]);

    makeAssignedRealization($activeClient, $admin, $activeEmployee);
    makeAssignedRealization($otherClient, $admin, $otherEmployee);

    $response = $this->actingAs($admin)
        ->withSession(['current_client_id' => $activeClient->getKey()])
        ->getJson(route('reports.work').'?draw=1&start=0&length=10');

    $response->assertOk()->assertJsonCount(1, 'data');
    expect(html_entity_decode($response->json('data.0.full_name')))->toBe($activeEmployee->full_name);
});

it('sorts the work report by the column the user clicked', function (string $column) {
    $admin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    foreach ([['A', 10, '08:00', '09:00', '2026-09-02'], ['B', 20, '08:00', '10:00', '2026-09-03']] as [$name, $output, $start, $end, $date]) {
        $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP-'.$name, 'sim_id' => 'SIM-'.$name, 'full_name' => 'Karyawan '.$name]);
        $id = makeAssignedRealization($client, $admin, $employee);
        $realization = DB::table('work_realizations')->where('id', $id);
        $realization->update(['work_date' => $date, 'total_output' => $output, 'start_time' => $start, 'end_time' => $end, 'sku_snapshot' => 'SKU-'.$name, 'product_name_snapshot' => 'Produk '.$name, 'report' => 'Catatan '.$name]);
        DB::table('products')->where('id', $realization->value('product_id'))->update(['po_price' => 100]);
        DB::table('shifts')->where('id', $realization->value('shift_id'))->update(['name' => 'Shift '.$name]);
        DB::table('realization_employees')->where('work_realization_id', $id)->update(['rate_per_unit_snapshot' => 10]);
    }
    $names = fn (string $direction): array => collect($this->actingAs($admin)->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('reports.work').'?'.http_build_query([
            'draw' => 1, 'start' => 0, 'length' => 10,
            'columns' => [['data' => $column, 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']]],
            'order' => [['column' => 0, 'dir' => $direction]],
        ]))->assertOk()->json('data'))->pluck('full_name')->all();

    expect($names('asc'))->toBe(['Karyawan A', 'Karyawan B'])
        ->and($names('desc'))->toBe(['Karyawan B', 'Karyawan A']);
})->with(['work_date', 'employee_no', 'sim_id', 'full_name', 'shift_name', 'sku_snapshot', 'product_name', 'duration_minutes', 'qty_total', 'qty', 'po_amount', 'employee_amount', 'description']);
