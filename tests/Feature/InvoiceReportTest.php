<?php

use App\Exports\InvoiceReportExport;
use App\Models\Client;
use App\Models\CostCenter;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkRealization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

function invoiceReportUser(Client $client, string $roleCode, bool $withMenu = true): User
{
    $role = Role::query()->firstOrCreate(['code' => $roleCode], ['name' => ucfirst($roleCode)]);

    if ($withMenu) {
        $role->permissions()->syncWithoutDetaching([Permission::query()->firstOrCreate(['code' => 'menu.invoice-report'], ['name' => 'Menu: Report Invoice'])->getKey()]);
    }

    $user = User::factory()->create();
    $user->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);

    return $user;
}

/**
 * Records output for a SKU priced at the master PO price.
 *
 * @param  array<int, Employee>  $employees
 */
function recordInvoiceOutput(Client $client, User $creator, string $sku, string $costCenterName, float $poPrice, string $workDate, float $output, string $shiftName = 'Shift 1', array $employees = []): void
{
    $unit = Unit::query()->withoutGlobalScopes()->firstOrCreate(['client_id' => $client->getKey(), 'code' => 'BOX'], ['name' => 'Box', 'status' => 'active']);
    $costCenter = CostCenter::query()->withoutGlobalScopes()->firstOrCreate(['client_id' => $client->getKey(), 'code' => strtoupper($costCenterName)], ['name' => $costCenterName, 'status' => 'active']);
    $product = Product::query()->withoutGlobalScopes()->firstOrCreate(
        ['client_id' => $client->getKey(), 'sku' => $sku],
        ['name' => 'Produk '.$sku, 'unit_id' => $unit->getKey(), 'cost_center_id' => $costCenter->getKey(), 'po_price' => $poPrice, 'employee_rate' => 0, 'status' => 'active'],
    );
    $shift = Shift::query()->withoutGlobalScopes()->firstOrCreate(['client_id' => $client->getKey(), 'code' => $shiftName], ['name' => $shiftName, 'start_time' => '08:00', 'end_time' => '16:00', 'status' => 'active']);

    $realization = WorkRealization::query()->withoutGlobalScopes()->create([
        'client_id' => $client->getKey(), 'work_date' => $workDate, 'shift_id' => $shift->getKey(), 'product_id' => $product->getKey(),
        'sku_snapshot' => $sku, 'product_name_snapshot' => $product->name, 'unit_name_snapshot' => 'Box', 'total_output' => $output, 'created_by' => $creator->getKey(),
    ]);

    foreach ($employees as $employee) {
        $realization->employeeAssignments()->create([
            'client_id' => $client->getKey(), 'employee_id' => $employee->getKey(), 'rate_category_snapshot' => $employee->rate_category,
            'rate_per_unit_snapshot' => 0, 'allocation_output' => null, 'gross_amount' => 0,
        ]);
    }
}

function invoiceReportRequest(User $user, Client $client, array $query = [])
{
    $columns = collect(['', 'work_date', 'sku', 'cost_center', 'shift', 'qty', 'unit', 'po_price', 'employee_count'])
        ->map(fn (string $name): array => ['data' => $name, 'searchable' => in_array($name, ['', 'qty', 'po_price', 'employee_count'], true) ? 'false' : 'true', 'orderable' => $name === '' ? 'false' : 'true', 'search' => ['value' => '', 'regex' => 'false']])
        ->all();

    return test()->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('reports.invoice').'?'.http_build_query($query + ['draw' => 1, 'start' => 0, 'length' => 10, 'order' => [['column' => 1, 'dir' => 'asc']], 'columns' => $columns]));
}

it('groups realizations by work date, SKU, cost center, and shift', function () {
    $client = Client::factory()->create();
    $creator = User::factory()->superAdmin()->create();
    $clientUser = invoiceReportUser($client, 'client');
    recordInvoiceOutput($client, $creator, 'SKU-A', 'Gudang', 1000, '2026-10-02', 10);
    recordInvoiceOutput($client, $creator, 'SKU-A', 'Gudang', 1000, '2026-10-02', 5.5);
    recordInvoiceOutput($client, $creator, 'SKU-A', 'Gudang', 1000, '2026-10-02', 7, 'Shift 2');
    recordInvoiceOutput($client, $creator, 'SKU-A', 'Gudang', 1000, '2026-10-20', 3);
    recordInvoiceOutput($client, $creator, 'SKU-B', 'Produksi', 2500, '2026-10-02', 4);

    $response = invoiceReportRequest($clientUser, $client)->assertOk();
    $rows = collect($response->json('data'));

    expect($response->json('recordsTotal'))->toBe(4)
        ->and($rows->map(fn (array $row): array => [$row['work_date'], $row['sku'], $row['cost_center'], $row['shift'], $row['qty'], $row['po_price']])->all())->toBe([
            ['02/10/2026', 'SKU-A', 'Gudang', 'Shift 1', '15,5', 'Rp 1.000'],
            ['02/10/2026', 'SKU-A', 'Gudang', 'Shift 2', '7', 'Rp 1.000'],
            ['02/10/2026', 'SKU-B', 'Produksi', 'Shift 1', '4', 'Rp 2.500'],
            ['20/10/2026', 'SKU-A', 'Gudang', 'Shift 1', '3', 'Rp 1.000'],
        ])
        ->and($rows[0])->not->toHaveKey('total_po')
        ->and($response->json())->not->toHaveKey('summary');
});

it('splits one SKU into a row per realization cost center', function () {
    $client = Client::factory()->create();
    $creator = User::factory()->superAdmin()->create();
    $clientUser = invoiceReportUser($client, 'client');
    recordInvoiceOutput($client, $creator, 'SKU-A', 'Gudang', 1000, '2026-10-02', 1);
    recordInvoiceOutput($client, $creator, 'SKU-A', 'Gudang', 1000, '2026-10-02', 2);
    $other = CostCenter::factory()->create(['client_id' => $client->getKey(), 'name' => 'Produksi']);
    WorkRealization::query()->withoutGlobalScopes()->latest('id')->firstOrFail()->update(['cost_center_id' => $other->getKey()]);

    $rows = collect(invoiceReportRequest($clientUser, $client)->assertOk()->json('data'));

    expect($rows->pluck('qty', 'cost_center')->all())->toBe(['Gudang' => '1', 'Produksi' => '2']);
});

it('counts each employee once per row without multiplying the output', function () {
    $client = Client::factory()->create();
    $creator = User::factory()->superAdmin()->create();
    $clientUser = invoiceReportUser($client, 'client');
    [$first, $second, $third] = Employee::factory()->count(3)->create(['client_id' => $client->getKey()])->all();
    recordInvoiceOutput($client, $creator, 'SKU-A', 'Gudang', 1000, '2026-10-02', 10, employees: [$first, $second]);
    recordInvoiceOutput($client, $creator, 'SKU-A', 'Gudang', 1000, '2026-10-02', 5, employees: [$second, $third]);
    recordInvoiceOutput($client, $creator, 'SKU-A', 'Gudang', 1000, '2026-10-02', 8, 'Shift 2', [$first]);
    recordInvoiceOutput($client, $creator, 'SKU-B', 'Gudang', 1000, '2026-10-02', 2);

    $rows = collect(invoiceReportRequest($clientUser, $client)->assertOk()->json('data'));

    expect($rows->map(fn (array $row): array => [$row['sku'], $row['shift'], $row['qty'], $row['employee_count']])->all())->toBe([
        ['SKU-A', 'Shift 1', '15', 3],
        ['SKU-A', 'Shift 2', '8', 1],
        ['SKU-B', 'Shift 1', '2', 0],
    ]);
});

it('counts the employees of a row that has no cost center or shift', function () {
    $client = Client::factory()->create();
    $creator = User::factory()->superAdmin()->create();
    $clientUser = invoiceReportUser($client, 'client');
    recordInvoiceOutput($client, $creator, 'SKU-A', 'Gudang', 1000, '2026-10-02', 4, employees: [Employee::factory()->create(['client_id' => $client->getKey()])]);
    Product::query()->withoutGlobalScopes()->where('sku', 'SKU-A')->update(['cost_center_id' => null]);
    WorkRealization::query()->withoutGlobalScopes()->update(['shift_id' => null]);

    $row = invoiceReportRequest($clientUser, $client)->assertOk()->json('data.0');

    expect([$row['cost_center'], $row['shift'], $row['qty'], $row['employee_count']])->toBe(['—', '—', '4', 1]);
});

it('filters the report by period range and search', function () {
    $client = Client::factory()->create();
    $creator = User::factory()->superAdmin()->create();
    $clientUser = invoiceReportUser($client, 'client');
    recordInvoiceOutput($client, $creator, 'SKU-A', 'Gudang', 1000, '2026-09-10', 1);
    recordInvoiceOutput($client, $creator, 'SKU-A', 'Gudang', 1000, '2026-10-10', 2);
    recordInvoiceOutput($client, $creator, 'SKU-B', 'Produksi', 500, '2026-11-10', 4, 'Shift Malam');

    invoiceReportRequest($clientUser, $client, ['period_from' => '2026-10', 'period_to' => '2026-10'])
        ->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.qty', '2');
    invoiceReportRequest($clientUser, $client, ['period_from' => '2026-10'])->assertJsonPath('recordsTotal', 2);
    invoiceReportRequest($clientUser, $client, ['search' => ['value' => 'Produksi']])->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.sku', 'SKU-B');
    invoiceReportRequest($clientUser, $client, ['search' => ['value' => 'Malam']])->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.shift', 'Shift Malam');
    invoiceReportRequest($clientUser, $client, ['search' => ['value' => '10/09/2026']])->assertJsonPath('recordsFiltered', 1);
    invoiceReportRequest($clientUser, $client, ['period_from' => '2026-11', 'period_to' => '2026-10'])->assertUnprocessable();
});

it('sorts by every sortable column', function (int $column) {
    $client = Client::factory()->create();
    $creator = User::factory()->superAdmin()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey()]);
    recordInvoiceOutput($client, $creator, 'SKU-A', 'Gudang', 1000, '2026-10-01', 1, 'Shift 1');
    recordInvoiceOutput($client, $creator, 'SKU-B', 'Produksi', 2000, '2026-10-02', 2, 'Shift 2', [$employee]);

    $skus = fn (string $direction): array => collect(invoiceReportRequest(invoiceReportUser($client, 'client'), $client, ['order' => [['column' => $column, 'dir' => $direction]]])->assertOk()->json('data'))->pluck('sku')->all();

    expect($skus('asc'))->toBe(['SKU-A', 'SKU-B'])
        ->and($skus('desc'))->toBe(['SKU-B', 'SKU-A']);
})->with(['date' => 1, 'sku' => 2, 'cost center' => 3, 'shift' => 4, 'qty' => 5, 'po price' => 7, 'employee count' => 8]);

it('only reports the active client\'s own realizations', function () {
    $client = Client::factory()->create();
    $otherClient = Client::factory()->create();
    $creator = User::factory()->superAdmin()->create();
    $clientUser = invoiceReportUser($client, 'client');
    recordInvoiceOutput($client, $creator, 'SKU-OWN', 'Gudang', 1000, '2026-10-10', 1);
    recordInvoiceOutput($otherClient, $creator, 'SKU-FOREIGN', 'Gudang', 1000, '2026-10-10', 9);

    $response = invoiceReportRequest($clientUser, $client)->assertOk();

    expect(collect($response->json('data'))->pluck('sku')->all())->toBe(['SKU-OWN']);
});

it('reports every reachable client to a super admin and narrows on the client filter', function () {
    $client = Client::factory()->create();
    $otherClient = Client::factory()->create();
    $creator = User::factory()->superAdmin()->create();
    recordInvoiceOutput($client, $creator, 'SKU-OWN', 'Gudang', 1000, '2026-10-10', 1);
    recordInvoiceOutput($otherClient, $creator, 'SKU-FOREIGN', 'Gudang', 1000, '2026-10-10', 9);

    $combined = invoiceReportRequest($creator, $client)->assertOk();
    expect(collect($combined->json('data'))->pluck('sku')->sort()->values()->all())->toBe(['SKU-FOREIGN', 'SKU-OWN']);

    $filtered = invoiceReportRequest($creator, $client, ['client_id' => $otherClient->getKey()])->assertOk();
    expect(collect($filtered->json('data'))->pluck('sku')->all())->toBe(['SKU-FOREIGN']);
});

it('keeps two clients\' rows apart even when every grouped column matches', function () {
    $client = Client::factory()->create();
    $otherClient = Client::factory()->create();
    $creator = User::factory()->superAdmin()->create();
    recordInvoiceOutput($client, $creator, 'SKU-SAME', 'Gudang', 1000, '2026-10-10', 1);
    recordInvoiceOutput($otherClient, $creator, 'SKU-SAME', 'Gudang', 1000, '2026-10-10', 9);

    $response = invoiceReportRequest($creator, $client)->assertOk();

    expect($response->json('recordsTotal'))->toBe(2)
        ->and(collect($response->json('data'))->pluck('qty')->sort()->values()->all())->toBe(['1', '9']);
});

it('shows a realization created through the store endpoint in the invoice report', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $shift = Shift::factory()->create(['client_id' => $client->getKey()]);
    $unit = Unit::factory()->create(['client_id' => $client->getKey()]);
    $product = Product::factory()->create(['client_id' => $client->getKey(), 'unit_id' => $unit->getKey()]);
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => User::factory()->create()->getKey()]);

    $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('realizations.store'), [
            'work_date' => '2026-12-08',
            'batch_no' => 'B-20261208-0001',
            'total_output' => 10,
            'start_time' => '08:00',
            'end_time' => '16:00',
            'report' => 'Hasil pekerjaan sesuai rencana.',
            'shift_id' => $shift->getKey(),
            'product_id' => $product->getKey(),
            'employee_ids' => [$employee->getKey()],
        ])->assertCreated();

    $response = invoiceReportRequest($superAdmin, $client)->assertOk();

    expect($response->json('recordsTotal'))->toBe(1)
        ->and($response->json('data.0.work_date'))->toBe('08/12/2026')
        ->and($response->json('data.0.employee_count'))->toBe(1);
});

it('lets a client account open the report page and the nav shows it', function () {
    $client = Client::factory()->create();
    $clientUser = invoiceReportUser($client, 'client');

    $this->actingAs($clientUser)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('reports.invoice'))
        ->assertOk()
        ->assertSee('Report Invoice')
        ->assertSee('data-invoice-report-table', false)
        ->assertSeeInOrder(['>Tanggal</th>', '>SKU</th>', '>Cost Center</th>', '>Shift</th>', '>Qty</th>', '>Satuan</th>', '>Harga PO</th>', '>Jumlah karyawan</th>'], false)
        ->assertDontSee('Total PO')
        ->assertSee('href="'.route('reports.invoice').'"', false);
});

it('forbids the report and its export without the invoice report menu', function () {
    $client = Client::factory()->create();
    $user = invoiceReportUser($client, 'bare-invoice-report', withMenu: false);

    foreach (['reports.invoice', 'reports.invoice.export.excel'] as $route) {
        $this->actingAs($user)
            ->withSession(['current_client_id' => $client->getKey()])
            ->get(route($route))
            ->assertForbidden();
    }
});

it('exports the grouped report as an Excel file', function () {
    Excel::fake();
    $client = Client::factory()->create();
    $creator = User::factory()->superAdmin()->create();
    $clientUser = invoiceReportUser($client, 'client');
    recordInvoiceOutput($client, $creator, 'SKU-A', 'Gudang', 1000, '2026-10-10', 2, employees: [Employee::factory()->create(['client_id' => $client->getKey()])]);

    $this->actingAs($clientUser)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('reports.invoice.export.excel', ['period_from' => '2026-10', 'period_to' => '2026-10']))
        ->assertOk();

    Excel::assertDownloaded('report-invoice-2026-10-sd-2026-10.xlsx', function (InvoiceReportExport $export): bool {
        $rows = $export->query()->get()->map(fn (object $row): array => $export->map($row));

        return $export->headings() === ['No', 'Tanggal', 'SKU', 'Cost Center', 'Shift', 'Qty', 'Satuan', 'Harga PO', 'Jumlah Karyawan']
            && $rows->all() === [[1, '10/10/2026', 'SKU-A', 'Gudang', 'Shift 1', 2.0, 'Box', 1000, 1]];
    });
});

it('filters the chosen month even on a day that month does not have', function () {
    $this->travelTo('2026-10-31 10:00:00');
    $client = Client::factory()->create();
    $creator = User::factory()->superAdmin()->create();
    recordInvoiceOutput($client, $creator, 'SKU-SEP', 'Gudang', 1000, '2026-09-10', 1);
    recordInvoiceOutput($client, $creator, 'SKU-OKT', 'Gudang', 1000, '2026-10-10', 1);

    invoiceReportRequest(invoiceReportUser($client, 'client'), $client, ['period_from' => '2026-09', 'period_to' => '2026-09'])
        ->assertJsonPath('recordsTotal', 1)
        ->assertJsonPath('data.0.sku', 'SKU-SEP');
    $this->actingAs($creator)->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('invoices.index', ['draw' => 1, 'start' => 0, 'length' => 10, 'period' => '2026-09']))
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.sku', 'SKU-SEP');
});

it('writes a zero headcount to the Excel file instead of a blank cell', function () {
    $client = Client::factory()->create();
    recordInvoiceOutput($client, User::factory()->superAdmin()->create(), 'SKU-A', 'Gudang', 1000, '2026-10-10', 2);
    $path = tempnam(sys_get_temp_dir(), 'invoice-report').'.xlsx';
    file_put_contents($path, Excel::raw(new InvoiceReportExport([$client->getKey()]), Maatwebsite\Excel\Excel::XLSX));

    expect(IOFactory::load($path)->getActiveSheet()->getCell('I2')->getValue())->toBe(0);
});
