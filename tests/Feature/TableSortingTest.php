<?php

use App\Models\Batch;
use App\Models\Client;
use App\Models\CostCenter;
use App\Models\DeductionPeriod;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkRealization;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create();
    $this->client = Client::factory()->create(['code' => 'CL-A']);
});

/**
 * Rows of a table sorted by one column, as the browser asks for them. Null leaves the order out.
 *
 * @return array<int, array<string, mixed>>
 */
function sortedRows(string $route, ?string $column = null, string $direction = 'asc'): array
{
    $query = ['draw' => 1, 'start' => 0, 'length' => 50];
    if ($column !== null) {
        $query += [
            'columns' => [['data' => $column, 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']]],
            'order' => [['column' => 0, 'dir' => $direction]],
        ];
    }

    return test()->actingAs(test()->admin)
        ->withSession(['current_client_id' => test()->client->getKey()])
        ->getJson(route($route).'?'.http_build_query($query))
        ->assertOk()
        ->json('data');
}

/** Two realizations whose every column puts A before B. */
function sortableRealizations(Client $client, User $admin): void
{
    foreach (['A' => 1, 'B' => 2] as $name => $rank) {
        $costCenter = CostCenter::factory()->create(['client_id' => $client->getKey(), 'name' => 'CC '.$name]);
        $product = Product::factory()->create(['client_id' => $client->getKey(), 'sku' => 'SKU-'.$name, 'name' => 'Produk-'.$name, 'po_price' => $rank * 100, 'employee_rate' => 5]);
        $realization = WorkRealization::query()->create([
            'client_id' => $client->getKey(), 'work_date' => '2026-09-0'.$rank,
            'shift_id' => Shift::factory()->create(['client_id' => $client->getKey(), 'name' => 'Shift-'.$name])->getKey(),
            'batch_id' => Batch::query()->create(['client_id' => $client->getKey(), 'batch_no' => 'BATCH-'.$name, 'product_id' => $product->getKey(), 'status' => 'active'])->getKey(),
            'product_id' => $product->getKey(), 'cost_center_id' => $costCenter->getKey(), 'sku_snapshot' => 'SKU-'.$name, 'product_name_snapshot' => 'Produk-'.$name,
            'unit_name_snapshot' => 'Unit '.$name, 'total_output' => $rank * 10, 'created_by' => $admin->getKey(),
        ]);
        foreach (range(1, $rank) as $ignored) {
            $employee = Employee::factory()->create(['client_id' => $client->getKey()]);
            $realization->employeeAssignments()->create(['client_id' => $client->getKey(), 'employee_id' => $employee->getKey(), 'rate_category_snapshot' => 'baru', 'rate_per_unit_snapshot' => 5, 'gross_amount' => 0]);
        }
    }
}

it('sorts the realization list by every column', function (string $column) {
    sortableRealizations($this->client, $this->admin);

    expect(array_column(sortedRows('realizations.index', $column), 'sku_snapshot'))->toBe(['SKU-A', 'SKU-B'])
        ->and(array_column(sortedRows('realizations.index', $column, 'desc'), 'sku_snapshot'))->toBe(['SKU-B', 'SKU-A']);
})->with(['work_date', 'shift_name', 'batch_label', 'sku_snapshot', 'product_label', 'total_output', 'total_price', 'assignment_count']);

it('lists the newest realization first when no column is sorted', function () {
    sortableRealizations($this->client, $this->admin);

    expect(array_column(sortedRows('realizations.index'), 'sku_snapshot'))->toBe(['SKU-B', 'SKU-A']);
});

it('sorts invoice borongan by every column', function (string $column) {
    sortableRealizations($this->client, $this->admin);
    if ($column === 'period') {
        WorkRealization::query()->where('sku_snapshot', 'SKU-A')->update(['work_date' => '2026-08-01']);
    }

    expect(array_column(sortedRows('invoices.index', $column), 'sku'))->toBe(['SKU-A', 'SKU-B'])
        ->and(array_column(sortedRows('invoices.index', $column, 'desc'), 'sku'))->toBe(['SKU-B', 'SKU-A']);
})->with(['period', 'shift', 'sku', 'cost_center', 'batch', 'qty', 'unit', 'manpower', 'po_price', 'amount_po']);

it('lists the newest invoice period first when no column is sorted', function () {
    sortableRealizations($this->client, $this->admin);
    WorkRealization::query()->where('sku_snapshot', 'SKU-A')->update(['work_date' => '2026-08-01']);

    expect(array_column(sortedRows('invoices.index'), 'sku'))->toBe(['SKU-B', 'SKU-A']);
});

it('sorts the deduction list by every column', function (string $column) {
    foreach (['A' => 1, 'B' => 2] as $name => $rank) {
        $client = $rank === 1 ? $this->client : Client::factory()->create(['code' => 'CL-B']);
        $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP-'.$name, 'full_name' => 'Karyawan '.$name]);
        $period = DeductionPeriod::withoutEvents(fn () => DeductionPeriod::query()->create(['client_id' => $client->getKey(), 'month' => "2026-0{$rank}-01", 'week_no' => $rank, 'status' => 'draft', 'created_by' => $this->admin->getKey()]));
        $period->deductions()->create([
            'client_id' => $client->getKey(), 'employee_id' => $employee->getKey(), 'uniform_amount' => $rank, 'equipment_amount' => $rank, 'meal_amount' => $rank,
            'bpjs_health_amount' => $rank, 'bpjs_employment_percent' => $rank, 'salary_advance_type' => $rank === 1 ? 'fixed' : 'percentage', 'salary_advance_value' => $rank,
            'correction_minus' => $rank, 'correction_plus' => $rank, 'notes' => 'Catatan '.$name,
        ]);
    }

    expect(array_column(sortedRows('deductions.index', $column), 'full_name'))->toBe(['Karyawan A', 'Karyawan B'])
        ->and(array_column(sortedRows('deductions.index', $column, 'desc'), 'full_name'))->toBe(['Karyawan B', 'Karyawan A'])
        ->and(array_column(sortedRows('deductions.index'), 'full_name'))->toBe(['Karyawan B', 'Karyawan A']);
})->with(['client_code', 'bulan', 'minggu', 'no_karyawan', 'full_name', 'uniform_amount', 'equipment_amount', 'meal_amount', 'bpjs_health', 'bpjs_employment', 'salary_advance_type', 'salary_advance_value', 'correction_minus', 'correction_plus', 'notes']);

/**
 * @param  array<int, string>  $columns
 * @return array<int, array<string, mixed>>
 */
function searchedRows(string $route, array $columns, string $keyword, User $user): array
{
    return test()->actingAs($user)
        ->withSession(['current_client_id' => test()->client->getKey()])
        ->getJson(route($route).'?'.http_build_query([
            'draw' => 1, 'start' => 0, 'length' => 50, 'search' => ['value' => $keyword, 'regex' => 'false'],
            'columns' => array_map(fn (string $column): array => ['data' => $column, 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']], $columns),
        ]))
        ->assertOk()
        ->json('data');
}

it('searches the realization list by what its columns show', function (string $keyword) {
    sortableRealizations($this->client, $this->admin);
    $columns = ['work_date', 'shift_name', 'batch_label', 'sku_snapshot', 'product_label', 'total_output', 'total_price', 'assignment_count'];

    expect(array_column(searchedRows('realizations.index', $columns, $keyword, $this->admin), 'sku_snapshot'))->toBe(['SKU-A']);
})->with(['date' => '01/09/2026', 'shift' => 'shift-a', 'batch' => 'BATCH-A', 'sku' => 'SKU-A', 'product' => 'produk-a']);

it('never finds another client\'s realization for a client admin', function () {
    $role = Role::query()->firstOrCreate(['code' => 'admin'], ['name' => 'Admin']);
    foreach (['realizations', 'deductions'] as $menu) {
        $role->permissions()->syncWithoutDetaching([Permission::query()->firstOrCreate(['code' => 'menu.'.$menu], ['name' => $menu])->getKey()]);
    }
    $admin = User::factory()->create();
    $admin->clients()->attach($this->client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    sortableRealizations(Client::factory()->create(), $this->admin);

    expect(searchedRows('realizations.index', ['shift_name', 'batch_label', 'product_label'], 'A', $admin))->toBe([]);
});

it('searches the deduction list by what its columns show', function (string $keyword) {
    foreach (['A' => 1, 'B' => 2] as $name => $rank) {
        $client = $rank === 1 ? $this->client : Client::factory()->create(['code' => 'CL-B']);
        $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP-'.$name, 'sim_id' => 'SIM-'.$name, 'full_name' => 'Karyawan-'.$name]);
        $period = DeductionPeriod::withoutEvents(fn () => DeductionPeriod::query()->create(['client_id' => $client->getKey(), 'month' => "2026-0{$rank}-01", 'week_no' => 1, 'status' => 'draft', 'created_by' => $this->admin->getKey()]));
        $period->deductions()->create(['client_id' => $client->getKey(), 'employee_id' => $employee->getKey(), 'notes' => 'Catatan-'.$name]);
    }
    $columns = ['client_code', 'bulan', 'minggu', 'no_karyawan', 'full_name', 'uniform_amount', 'equipment_amount', 'meal_amount', 'bpjs_health', 'bpjs_employment', 'salary_advance_type', 'salary_advance_value', 'correction_minus', 'correction_plus', 'notes'];

    expect(array_column(searchedRows('deductions.index', $columns, $keyword, $this->admin), 'full_name'))->toBe(['Karyawan-A']);
})->with(['client code' => 'CL-A', 'month' => '2026-01', 'employee no' => 'EMP-A', 'sim id' => 'sim-a', 'name' => 'karyawan-a', 'notes' => 'catatan-a']);
