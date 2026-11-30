<?php

use App\Models\Batch;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Group;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkRealization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function realizationEmployeeRole(): Role
{
    $role = Role::query()->firstOrCreate(['code' => 'employee'], ['name' => 'Karyawan']);
    $permission = Permission::query()->firstOrCreate(['code' => 'menu.realizations'], ['name' => 'Menu: Realisasi']);
    $role->permissions()->syncWithoutDetaching([$permission->getKey()]);

    return $role;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function realizationRequiredPayloadForClient(Client $client, array $overrides = []): array
{
    $payload = [
        'work_date' => '2026-09-09',
        'batch_no' => 'B-20260909-0001',
        'total_output' => 10,
        'start_time' => '08:00',
        'end_time' => '16:00',
        'report' => 'Hasil pekerjaan sesuai rencana.',
    ];

    if (! array_key_exists('shift_id', $overrides)) {
        $payload['shift_id'] = Shift::factory()->create(['client_id' => $client->getKey()])->getKey();
    }

    if (! array_key_exists('product_id', $overrides)) {
        $unit = Unit::factory()->create(['client_id' => $client->getKey()]);
        $payload['product_id'] = Product::factory()->create([
            'client_id' => $client->getKey(),
            'unit_id' => $unit->getKey(),
        ])->getKey();
    }

    if (! array_key_exists('employee_ids', $overrides)) {
        $employee = Employee::factory()->create([
            'client_id' => $client->getKey(),
            'user_id' => User::factory()->create()->getKey(),
        ]);
        $payload['employee_ids'] = [$employee->getKey()];
    }

    return array_replace($payload, $overrides);
}

it('shows the realization create page instead of a modal', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('realizations.create'));

    $response->assertOk();
    $response->assertViewIs('realizations.create');
    $response->assertViewHas('employees');
    $response->assertSee('Tambah Realisasi');
    $response->assertSee('data-realization-wizard', false);
    $response->assertSee('data-wizard-step="1"', false);
    $response->assertSee('data-wizard-step="2"', false);
    $response->assertSee('data-wizard-step="3"', false);
    $response->assertSee('role="tablist"', false);
    $response->assertSee('role="tab"', false);
    $response->assertSee('Produk</button>', false);
    $response->assertSee('Foto</button>', false);
    $response->assertSee('Assign</button>', false);
    $response->assertSee('Lengkapi semua data pada tab Produk dan Assign. Cost center dan foto bersifat opsional.');
    $response->assertSee('Tanggal borongan <span class="text-rose-600" aria-hidden="true">*</span>', false);
    $response->assertSee('Assign karyawan <span class="text-rose-600" aria-hidden="true">*</span>', false);
    $response->assertSee('Upload foto (opsional)');
    $response->assertSee('data-wizard-next', false);
    $response->assertSee('data-wizard-submit', false);
    $response->assertSee('data-tom-select-placeholder="Cari group..."', false);
    $response->assertSee('w-80 max-w-full', false);
    $response->assertSee('name="total_output"', false);
    $response->assertSee('data-total-price-preview', false);
    $response->assertSee('data-total-price-preview readonly', false);
    $response->assertDontSee('data-current-rate-category', false);
    $response->assertDontSee('data-employee-rate-category', false);
    $response->assertSee('name="start_time"', false);
    $response->assertSee('name="end_time"', false);
    $response->assertSee('name="report"', false);
    $response->assertSee('name="result_image"', false);
    $response->assertSee('Maksimal 3 MB', false);
    $response->assertSee('data-file-max-size="3145728"', false);
    $response->assertSee('data-file-compress="true"', false);
    $response->assertSee('data-file-preview class="hidden size-16 rounded-lg border border-line bg-slate-800 object-contain p-1"', false);
    $response->assertSee('name="batch_no"', false);
    $response->assertSee('data-batch-number', false);
    $response->assertSee('Format otomatis dan increment: B-yyyymmdd-0001', false);
});

it('shows assignment groups from every client to a super admin', function () {
    $admin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $otherClient = Client::factory()->create();
    $clientGroup = Group::factory()->create(['client_id' => $client->getKey(), 'name' => 'Group Client Aktif']);
    $otherGroup = Group::factory()->create(['client_id' => $otherClient->getKey(), 'name' => 'Group Client Lain']);
    Employee::factory()->create([
        'client_id' => $client->getKey(),
        'user_id' => User::factory()->create()->getKey(),
        'group_id' => $clientGroup->getKey(),
    ]);
    Employee::factory()->create([
        'client_id' => $otherClient->getKey(),
        'user_id' => User::factory()->create()->getKey(),
        'group_id' => $otherGroup->getKey(),
    ]);

    $this->actingAs($admin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('realizations.create'))
        ->assertOk()
        ->assertSee('Group Client Aktif')
        ->assertSee('Group Client Lain');
});

it('shows only active-client assignment groups to a client admin', function () {
    $client = Client::factory()->create();
    $otherClient = Client::factory()->create();
    $admin = User::factory()->create();
    $role = Role::query()->firstOrCreate(['code' => 'admin'], ['name' => 'Admin']);
    $role->permissions()->syncWithoutDetaching([Permission::query()->firstOrCreate(['code' => 'menu.realizations'], ['name' => 'Menu: Realisasi'])->getKey()]);
    $admin->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $clientGroup = Group::factory()->create(['client_id' => $client->getKey(), 'name' => 'Group Client Aktif']);
    $otherGroup = Group::factory()->create(['client_id' => $otherClient->getKey(), 'name' => 'Group Client Lain']);
    Employee::factory()->create([
        'client_id' => $client->getKey(),
        'user_id' => User::factory()->create()->getKey(),
        'group_id' => $clientGroup->getKey(),
    ]);
    Employee::factory()->create([
        'client_id' => $otherClient->getKey(),
        'user_id' => User::factory()->create()->getKey(),
        'group_id' => $otherGroup->getKey(),
    ]);

    $this->actingAs($admin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('realizations.create'))
        ->assertOk()
        ->assertSee('Group Client Aktif')
        ->assertDontSee('Group Client Lain');
});

it('lets a super admin assign an employee from another client', function () {
    $admin = User::factory()->superAdmin()->create();
    $productClient = Client::factory()->create();
    $employeeClient = Client::factory()->create();
    $employee = Employee::factory()->create([
        'client_id' => $employeeClient->getKey(),
        'user_id' => User::factory()->create()->getKey(),
    ]);

    $this->actingAs($admin)
        ->withSession(['current_client_id' => $employeeClient->getKey()])
        ->postJson(route('realizations.store'), realizationRequiredPayloadForClient($productClient, [
            'client_id' => $productClient->getKey(),
            'employee_ids' => [$employee->getKey()],
        ]))
        ->assertCreated();

    $realization = WorkRealization::query()->sole();
    expect($realization->client_id)->toBe($productClient->getKey());
    $this->assertDatabaseHas('realization_employees', [
        'client_id' => $productClient->getKey(),
        'work_realization_id' => $realization->getKey(),
        'employee_id' => $employee->getKey(),
    ]);
});

it('stores a super admin realization under the product client even when the page client differs', function () {
    $admin = User::factory()->superAdmin()->create();
    $pageClient = Client::factory()->create();
    $productClient = Client::factory()->create();
    $shift = Shift::factory()->create(['client_id' => $pageClient->getKey()]);
    $employee = Employee::factory()->create([
        'client_id' => $pageClient->getKey(),
        'user_id' => User::factory()->create()->getKey(),
    ]);

    $this->actingAs($admin)
        ->withSession(['current_client_id' => $pageClient->getKey()])
        ->postJson(route('realizations.store'), realizationRequiredPayloadForClient($productClient, [
            'client_id' => $pageClient->getKey(),
            'shift_id' => $shift->getKey(),
            'employee_ids' => [$employee->getKey()],
        ]))
        ->assertCreated();

    $realization = WorkRealization::query()->sole();
    expect($realization->client_id)->toBe($productClient->getKey())
        ->and($realization->shift_id)->toBe($shift->getKey())
        ->and($realization->batch->client_id)->toBe($productClient->getKey());
});

it('rejects a product from another client for a client admin', function () {
    $client = Client::factory()->create();
    $otherClient = Client::factory()->create();
    $admin = User::factory()->create();
    $role = Role::query()->firstOrCreate(['code' => 'admin'], ['name' => 'Admin']);
    $role->permissions()->syncWithoutDetaching([Permission::query()->firstOrCreate(['code' => 'menu.realizations'], ['name' => 'Menu: Realisasi'])->getKey()]);
    $admin->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $otherUnit = Unit::factory()->create(['client_id' => $otherClient->getKey()]);
    $otherProduct = Product::factory()->create(['client_id' => $otherClient->getKey(), 'unit_id' => $otherUnit->getKey()]);

    $this->actingAs($admin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), realizationRequiredPayloadForClient($client, [
            'product_id' => $otherProduct->getKey(),
        ]))
        ->assertJsonValidationErrors('product_id');

    $this->assertDatabaseEmpty('work_realizations');
});

it('rejects an employee from another client for a client admin', function () {
    $client = Client::factory()->create();
    $otherClient = Client::factory()->create();
    $admin = User::factory()->create();
    $role = Role::query()->firstOrCreate(['code' => 'admin'], ['name' => 'Admin']);
    $role->permissions()->syncWithoutDetaching([Permission::query()->firstOrCreate(['code' => 'menu.realizations'], ['name' => 'Menu: Realisasi'])->getKey()]);
    $admin->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $otherEmployee = Employee::factory()->create([
        'client_id' => $otherClient->getKey(),
        'user_id' => User::factory()->create()->getKey(),
    ]);

    $this->actingAs($admin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), realizationRequiredPayloadForClient($client, [
            'employee_ids' => [$otherEmployee->getKey()],
        ]))
        ->assertJsonValidationErrors('employee_ids.0');

    $this->assertDatabaseEmpty('work_realizations');
});

it('autofills and persists the realization batch number', function () {
    test()->travelTo('2026-09-29 08:00:00');
    $superAdmin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $page = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('realizations.create'));

    $page->assertSee('value="B-20260929-0001"', false);

    $response = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), realizationRequiredPayloadForClient($client, [
            'work_date' => '2026-09-29',
            'batch_no' => 'B-20260929-0001',
        ]));

    $response->assertCreated();
    $realization = WorkRealization::query()->where('client_id', $client->getKey())->firstOrFail();
    $batch = Batch::query()->where('client_id', $client->getKey())->where('batch_no', 'B-20260929-0001')->firstOrFail();

    expect($realization->batch_id)->toBe($batch->getKey());
    $this->assertDatabaseHas('batches', [
        'id' => $batch->getKey(),
        'client_id' => $client->getKey(),
        'batch_no' => 'B-20260929-0001',
    ]);

    $secondResponse = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), realizationRequiredPayloadForClient($client, [
            'work_date' => '2026-09-29',
            'batch_no' => 'B-20260929-0001',
        ]));

    $secondResponse->assertCreated();
    $secondBatch = Batch::query()->where('client_id', $client->getKey())->where('batch_no', 'B-20260929-0002')->firstOrFail();
    expect($secondBatch->getKey())->not->toBe($batch->getKey());
});

it('lets an employee open the realization form with required assignment controls', function () {
    $user = User::factory()->create();
    $client = Client::factory()->create();
    $role = realizationEmployeeRole();
    $user->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('realizations.create'));

    $response->assertOk()
        ->assertViewIs('realizations.create')
        ->assertSee('Assign karyawan')
        ->assertSee('data-assignment-section', false)
        ->assertSee('data-assignment-group', false)
        ->assertSee('data-assignment-employee', false);
});

it('requires an employee assignment when an employee creates a realization', function () {
    $user = User::factory()->create();
    $client = Client::factory()->create();
    $role = realizationEmployeeRole();
    $user->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), realizationRequiredPayloadForClient($client, ['employee_ids' => []]));

    $response->assertJsonValidationErrors('employee_ids');
    expect(WorkRealization::query()->where('created_by', $user->getKey())->exists())->toBeFalse();
});

it('lets an employee assign a realization to selected employees', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $client = Client::factory()->create();
    $role = realizationEmployeeRole();
    $user->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $otherUser->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => $user->getKey()]);
    $otherEmployee = Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => $otherUser->getKey()]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), realizationRequiredPayloadForClient($client, ['employee_ids' => [$employee->getKey(), $otherEmployee->getKey()]]));

    $response->assertCreated();
    $realization = WorkRealization::query()->where('created_by', $user->getKey())->firstOrFail();
    $this->assertDatabaseHas('realization_employees', ['work_realization_id' => $realization->getKey(), 'employee_id' => $employee->getKey()]);
    $this->assertDatabaseHas('realization_employees', ['work_realization_id' => $realization->getKey(), 'employee_id' => $otherEmployee->getKey()]);
});

it('does not let the leader or employee who created a realization assign another employee later', function (string $roleCode) {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $client = Client::factory()->create();
    $role = Role::query()->firstOrCreate(['code' => $roleCode], ['name' => ucfirst($roleCode)]);
    $role->permissions()->syncWithoutDetaching([Permission::query()->firstOrCreate(['code' => 'menu.realizations'], ['name' => 'Menu: Realisasi'])->getKey()]);
    $user->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $otherUser->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => $user->getKey()]);
    $otherEmployee = Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => $otherUser->getKey()]);

    $createResponse = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), realizationRequiredPayloadForClient($client, ['employee_ids' => [$employee->getKey()]]));
    $realization = WorkRealization::query()->where('created_by', $user->getKey())->firstOrFail();

    $assignResponse = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.assign', $realization), ['employee_ids' => [$otherEmployee->getKey()]]);

    $createResponse->assertCreated();
    $assignResponse->assertForbidden();
    $this->assertDatabaseMissing('realization_employees', ['work_realization_id' => $realization->getKey(), 'employee_id' => $otherEmployee->getKey()]);
    $this->get(route('realizations.index'))->assertOk()->assertDontSee('data-realization-assign-modal', false);
})->with(['leader', 'employee']);

it('lets a client admin assign another employee to a saved realization', function () {
    $client = Client::factory()->create();
    $admin = User::factory()->create();
    $role = Role::query()->firstOrCreate(['code' => 'admin'], ['name' => 'Admin']);
    $role->permissions()->syncWithoutDetaching([Permission::query()->firstOrCreate(['code' => 'menu.realizations'], ['name' => 'Menu: Realisasi'])->getKey()]);
    $admin->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => User::factory()->create()->getKey()]);
    $realization = WorkRealization::query()->create(['client_id' => $client->getKey(), 'created_by' => $admin->getKey()]);

    $this->actingAs($admin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.assign', $realization), ['employee_ids' => [$employee->getKey()]])
        ->assertOk();

    $this->assertDatabaseHas('realization_employees', ['work_realization_id' => $realization->getKey(), 'employee_id' => $employee->getKey()]);
});

it('forbids an employee from assigning another employee\'s realization', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $client = Client::factory()->create();
    $role = realizationEmployeeRole();
    $user->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $otherUser->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => $user->getKey()]);
    $otherEmployee = Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => $otherUser->getKey()]);

    $realization = WorkRealization::query()->create([
        'client_id' => $client->getKey(),
        'created_by' => $otherUser->getKey(),
    ]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.assign', $realization), ['employee_ids' => [$otherEmployee->getKey()]]);

    $response->assertForbidden();
});

it('lets a superadmin create an assignment for a linked employee', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $employeeUser = User::factory()->create();
    $client = Client::factory()->create();
    $role = realizationEmployeeRole();
    $employeeUser->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => $employeeUser->getKey()]);
    $shift = Shift::factory()->create(['client_id' => $client->getKey()]);
    $unit = Unit::factory()->create(['client_id' => $client->getKey()]);
    $productId = DB::table('products')->insertGetId([
        'client_id' => $client->getKey(), 'sku' => 'SKU-ASSIGN-001', 'name' => 'Produk Assignment', 'unit_id' => $unit->getKey(),
        'po_price' => 0, 'employee_rate' => 12, 'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $batchId = DB::table('batches')->insertGetId([
        'client_id' => $client->getKey(), 'batch_no' => 'BATCH-ASSIGN-001', 'product_id' => $productId, 'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $response = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), realizationRequiredPayloadForClient($client, [
            'work_date' => '2026-09-09',
            'shift_id' => $shift->getKey(),
            'batch_id' => $batchId,
            'product_id' => $productId,
            'total_output' => 10,
            'employee_ids' => [$employee->getKey()],
        ]));

    $response->assertCreated();
    $realizationId = DB::table('work_realizations')->where('created_by', $superAdmin->getKey())->value('id');
    expect($realizationId)->not->toBeNull();
    $this->assertDatabaseHas('work_realizations', ['id' => $realizationId]);
    $this->assertDatabaseHas('realization_employees', ['work_realization_id' => $realizationId, 'employee_id' => $employee->getKey()]);

    $tableResponse = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('realizations.index', ['draw' => 1, 'start' => 0, 'length' => 10]));

    $tableResponse->assertOk()
        ->assertJsonPath('data.0.sku_snapshot', 'SKU-ASSIGN-001')
        ->assertJsonPath('data.0.total_output', '10')
        ->assertJsonPath('data.0.total_price', 'Rp 120');
});

it('uses one product rate for employees from every rate category', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $newEmployeeUser = User::factory()->create();
    $oldEmployeeUser = User::factory()->create();
    $client = Client::factory()->create();
    $role = realizationEmployeeRole();
    $newEmployeeUser->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $oldEmployeeUser->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $newEmployee = Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => $newEmployeeUser->getKey(), 'rate_category' => 'baru']);
    $oldEmployee = Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => $oldEmployeeUser->getKey(), 'rate_category' => 'lama']);
    $shift = Shift::factory()->create(['client_id' => $client->getKey()]);
    $unit = Unit::factory()->create(['client_id' => $client->getKey()]);
    $product = Product::factory()->create(['client_id' => $client->getKey(), 'unit_id' => $unit->getKey(), 'employee_rate' => 12]);
    $batch = Batch::query()->create(['client_id' => $client->getKey(), 'batch_no' => 'BATCH-UNIFIED-RATE', 'product_id' => $product->getKey(), 'status' => 'active']);

    $response = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), realizationRequiredPayloadForClient($client, [
            'work_date' => '2026-09-09',
            'shift_id' => $shift->getKey(),
            'batch_id' => $batch->getKey(),
            'product_id' => $product->getKey(),
            'total_output' => 10,
            'employee_ids' => [$newEmployee->getKey(), $oldEmployee->getKey()],
        ]));

    $response->assertCreated();
    $realizationId = WorkRealization::query()->where('created_by', $superAdmin->getKey())->value('id');

    $this->assertDatabaseHas('realization_employees', [
        'work_realization_id' => $realizationId,
        'employee_id' => $newEmployee->getKey(),
        'rate_category_snapshot' => 'baru',
        'rate_per_unit_snapshot' => 12,
        'gross_amount' => 60,
    ]);
    $this->assertDatabaseHas('realization_employees', [
        'work_realization_id' => $realizationId,
        'employee_id' => $oldEmployee->getKey(),
        'rate_category_snapshot' => 'lama',
        'rate_per_unit_snapshot' => 12,
        'gross_amount' => 60,
    ]);

    $tableResponse = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('realizations.index', ['draw' => 1, 'start' => 0, 'length' => 10]));

    $tableResponse->assertOk()->assertJsonPath('data.0.total_price', 'Rp 120');
});

it('splits a realization total among three assigned employees', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employees = collect(range(1, 3))->map(fn (): Employee => Employee::factory()->create([
        'client_id' => $client->getKey(),
        'user_id' => User::factory()->create()->getKey(),
    ]));
    $shift = Shift::factory()->create(['client_id' => $client->getKey()]);
    $unit = Unit::factory()->create(['client_id' => $client->getKey()]);
    $product = Product::factory()->create(['client_id' => $client->getKey(), 'unit_id' => $unit->getKey(), 'employee_rate' => 850]);

    $response = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), realizationRequiredPayloadForClient($client, [
            'work_date' => '2026-09-09',
            'shift_id' => $shift->getKey(),
            'product_id' => $product->getKey(),
            'total_output' => 1000,
            'employee_ids' => $employees->pluck('id')->all(),
        ]));

    $response->assertCreated();
    $amounts = DB::table('realization_employees')
        ->whereIn('employee_id', $employees->pluck('id'))
        ->orderBy('id')
        ->pluck('gross_amount')
        ->map(fn (mixed $amount): int => (int) $amount)
        ->all();

    expect($amounts)->toBe([283333, 283333, 283334]);
});

it('splits realization gross amount when employees are assigned later', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => User::factory()->create()->getKey()]);
    $secondEmployee = Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => User::factory()->create()->getKey()]);
    $shift = Shift::factory()->create(['client_id' => $client->getKey()]);
    $unit = Unit::factory()->create(['client_id' => $client->getKey()]);
    $product = Product::factory()->create(['client_id' => $client->getKey(), 'unit_id' => $unit->getKey(), 'employee_rate' => 1]);
    $realization = WorkRealization::query()->create([
        'client_id' => $client->getKey(),
        'work_date' => '2026-09-09',
        'shift_id' => $shift->getKey(),
        'product_id' => $product->getKey(),
        'sku_snapshot' => $product->sku,
        'product_name_snapshot' => $product->name,
        'unit_name_snapshot' => $unit->name,
        'total_output' => 1000000,
        'start_time' => '08:00',
        'end_time' => '16:00',
        'created_by' => $superAdmin->getKey(),
    ]);

    $response = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.assign', $realization), ['employee_ids' => [$employee->getKey(), $secondEmployee->getKey()]]);

    $response->assertOk();
    $this->assertDatabaseHas('realization_employees', ['work_realization_id' => $realization->getKey(), 'employee_id' => $employee->getKey(), 'gross_amount' => 500000]);
    $this->assertDatabaseHas('realization_employees', ['work_realization_id' => $realization->getKey(), 'employee_id' => $secondEmployee->getKey(), 'gross_amount' => 500000]);
    expect((int) DB::table('realization_employees')->where('work_realization_id', $realization->getKey())->sum('gross_amount'))->toBe(1000000);
});

it('stores result fields entered on the realization form', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $response = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), realizationRequiredPayloadForClient($client, [
            'total_output' => 42,
            'start_time' => '08:00',
            'end_time' => '16:30',
            'report' => 'Hasil pekerjaan tercatat dari form realisasi.',
        ]));

    $response->assertCreated();
    $realization = WorkRealization::query()->where('client_id', $client->getKey())->firstOrFail();
    expect((float) $realization->total_output)->toBe(42.0)
        ->and($realization->start_time)->toStartWith('08:00')
        ->and($realization->end_time)->toStartWith('16:30')
        ->and($realization->report)->toBe('Hasil pekerjaan tercatat dari form realisasi.');
});

it('stores a result image uploaded while creating a realization', function () {
    Storage::fake('public');
    $superAdmin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $response = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('realizations.store'), realizationRequiredPayloadForClient($client, [
            'result_image' => UploadedFile::fake()->image('hasil.jpg')->size(1024),
        ]));

    $response->assertCreated();
    $realization = WorkRealization::query()->where('client_id', $client->getKey())->firstOrFail();
    expect($realization->result_image_path)->not->toBeNull();
    Storage::disk('public')->assertExists($realization->result_image_path);
});

it('rejects a result image larger than 3 MB while creating a realization', function () {
    Storage::fake('public');
    $superAdmin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $response = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('realizations.store'), realizationRequiredPayloadForClient($client, [
            'result_image' => UploadedFile::fake()->image('hasil.jpg')->size(3073),
        ]));

    $response->assertSessionHasErrors('result_image');
    expect(WorkRealization::query()->where('client_id', $client->getKey())->count())->toBe(0);
});

it('rejects a non-image result file while creating a realization', function () {
    Storage::fake('public');
    $superAdmin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $response = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('realizations.store'), realizationRequiredPayloadForClient($client, [
            'result_image' => UploadedFile::fake()->create('hasil.pdf', 100, 'application/pdf'),
        ]));

    $response->assertSessionHasErrors('result_image');
    expect(WorkRealization::query()->where('client_id', $client->getKey())->count())->toBe(0);
});

it('rejects an empty realization when required product and assignment data is missing', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $response = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), []);

    $response->assertJsonValidationErrors([
        'work_date',
        'shift_id',
        'batch_no',
        'product_id',
        'total_output',
        'start_time',
        'end_time',
        'report',
        'employee_ids',
    ]);
    $response->assertJsonPath('errors.work_date.0', 'Tanggal borongan wajib diisi.');
    $response->assertJsonPath('errors.employee_ids.0', 'Pilih minimal satu karyawan pada tab Assign.');
    expect(WorkRealization::query()->where('client_id', $client->getKey())->exists())->toBeFalse();
});

it('lets a superadmin assign an employee after saving a realization', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $employeeUser = User::factory()->create();
    $client = Client::factory()->create();
    $role = realizationEmployeeRole();
    $employeeUser->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => $employeeUser->getKey()]);
    $initialEmployee = Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => User::factory()->create()->getKey()]);

    $realizationResponse = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), realizationRequiredPayloadForClient($client, ['employee_ids' => [$initialEmployee->getKey()]]));
    $realizationId = WorkRealization::query()->where('client_id', $client->getKey())->value('id');

    $response = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.assign', $realizationId), ['employee_ids' => [$employee->getKey()]]);

    $realizationResponse->assertCreated();
    $response->assertOk();
    $this->assertDatabaseHas('realization_employees', ['work_realization_id' => $realizationId, 'employee_id' => $employee->getKey()]);
    $this->assertDatabaseHas('work_realizations', ['id' => $realizationId]);
});

it('renders the realization assignment modal on the index page', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('realizations.index'));

    $response->assertOk();
    $response->assertSee('data-realization-assign-modal', false);
    $response->assertSee('data-realization-assign-employee', false);
    $response->assertSee('max-w-6xl', false);
    $response->assertSee('min-h-[60vh]', false);
    $response->assertDontSee('<th>Assign</th>', false);
    $response->assertDontSee('<th>Status</th>', false);
    $response->assertSee('<th>Total harga</th>', false);
    $response->assertSee(route('realizations.create'), false);
});

it('hides the realization assignment button from the action column', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $storeResponse = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), realizationRequiredPayloadForClient($client));
    $storeResponse->assertCreated();

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('realizations.index', ['draw' => 1, 'start' => 0, 'length' => 10]));

    $response->assertOk();
    $action = $response->json('data.0.action');
    expect($action)->not->toContain('data-realization-assign-open')->not->toContain('Assign')->toContain('Detail')->toContain('Edit');
    expect($response->json('data.0.assignment_action'))->toBeNull();
});

it('hides existing employee assignment controls from the action column', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $employeeUser = User::factory()->create();
    $client = Client::factory()->create();
    $role = Role::query()->firstOrCreate(['code' => 'employee'], ['name' => 'Karyawan']);
    $employeeUser->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => $employeeUser->getKey()]);

    $storeResponse = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), realizationRequiredPayloadForClient($client, ['employee_ids' => [$employee->getKey()]]));
    $storeResponse->assertCreated();

    $response = $this->actingAs($superAdmin)
        ->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('realizations.index', ['draw' => 1, 'start' => 0, 'length' => 10]));

    $response->assertOk();
    expect($response->json('data.0.action'))
        ->not->toContain('data-realization-assign-open')
        ->not->toContain('data-assigned-employee-ids')
        ->toContain('Detail');
});

it('filters batch options to only those belonging to the selected product', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $unit = Unit::factory()->create(['client_id' => $client->getKey()]);
    $productA = Product::query()->create(['client_id' => $client->getKey(), 'sku' => 'SKU-A', 'name' => 'Produk A', 'unit_id' => $unit->getKey(), 'po_price' => 0, 'employee_rate' => 0, 'status' => 'active']);
    $productB = Product::query()->create(['client_id' => $client->getKey(), 'sku' => 'SKU-B', 'name' => 'Produk B', 'unit_id' => $unit->getKey(), 'po_price' => 0, 'employee_rate' => 0, 'status' => 'active']);
    $batchA = Batch::query()->create(['client_id' => $client->getKey(), 'batch_no' => 'BATCH-A', 'product_id' => $productA->getKey(), 'status' => 'active']);
    Batch::query()->create(['client_id' => $client->getKey(), 'batch_no' => 'BATCH-B', 'product_id' => $productB->getKey(), 'status' => 'active']);

    $response = $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('batches.options', ['product_id' => $productA->getKey()]));

    $response->assertOk()->assertExactJson(['results' => [[
        'id' => $batchA->getKey(),
        'text' => 'BATCH-A',
        'product_id' => $productA->getKey(),
        'product' => [
            'id' => $productA->getKey(),
            'text' => 'SKU-A — Produk A',
            'name' => 'Produk A',
            'unit_name' => $unit->name,
            'employee_rate' => '0.000',
            'estimated_output_per_hour' => null,
        ],
    ]]]);
});

it('returns every active batch when no product is selected', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $unit = Unit::factory()->create(['client_id' => $client->getKey()]);
    $product = Product::query()->create(['client_id' => $client->getKey(), 'sku' => 'SKU-A', 'name' => 'Produk A', 'unit_id' => $unit->getKey(), 'po_price' => 0, 'employee_rate' => 0, 'status' => 'active']);
    Batch::query()->create(['client_id' => $client->getKey(), 'batch_no' => 'BATCH-A', 'product_id' => $product->getKey(), 'status' => 'active']);
    Batch::query()->create(['client_id' => $client->getKey(), 'batch_no' => 'BATCH-NONE', 'product_id' => null, 'status' => 'active']);

    $response = $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('batches.options'));

    $response->assertOk()->assertJsonCount(2, 'results');
});

it('lets a leader save a realization with several employees and a photo', function () {
    Storage::fake('public');
    $client = Client::factory()->create();
    $leader = User::factory()->create();
    $role = Role::query()->firstOrCreate(['code' => 'leader'], ['name' => 'Leader']);
    $role->permissions()->syncWithoutDetaching([Permission::query()->firstOrCreate(['code' => 'menu.realizations'], ['name' => 'Menu: Realisasi'])->getKey()]);
    $leader->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);
    $employees = Employee::factory()->count(4)->create(['client_id' => $client->getKey()])
        ->each(fn (Employee $employee) => $employee->update(['user_id' => User::factory()->create()->getKey()]));

    $this->actingAs($leader)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('realizations.store'), realizationRequiredPayloadForClient($client, [
            'client_id' => $client->getKey(),
            'employee_ids' => $employees->pluck('id')->all(),
            'result_image' => UploadedFile::fake()->image('hasil.jpg')->size(2500),
        ]), ['Accept' => 'application/json'])
        ->assertCreated();

    expect(WorkRealization::query()->sole()->employeeAssignments()->count())->toBe(4);
});
