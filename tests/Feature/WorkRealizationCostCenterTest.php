<?php

use App\Models\Client;
use App\Models\CostCenter;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkRealization;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** @param array<int, string> $menus */
function costCenterUser(Client $client, string $roleCode, array $menus = ['realizations']): User
{
    $role = Role::query()->firstOrCreate(['code' => $roleCode], ['name' => ucfirst($roleCode)]);
    foreach ($menus as $menu) {
        $role->permissions()->syncWithoutDetaching([Permission::query()->firstOrCreate(['code' => 'menu.'.$menu], ['name' => 'Menu: '.$menu])->getKey()]);
    }

    $user = User::factory()->create();
    $user->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);

    return $user;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function costCenterPayload(Client $client, array $overrides = []): array
{
    return $overrides + [
        'work_date' => '2026-09-09',
        'shift_id' => Shift::factory()->create(['client_id' => $client->getKey()])->getKey(),
        'batch_no' => 'B-20260909-0001',
        'product_id' => Product::factory()->create(['client_id' => $client->getKey()])->getKey(),
        'total_output' => 10,
        'start_time' => '08:00',
        'end_time' => '16:00',
        'report' => 'Sesuai rencana.',
        'employee_ids' => [Employee::factory()->create(['client_id' => $client->getKey(), 'user_id' => User::factory()->create()->getKey()])->getKey()],
    ];
}

/** @param array<string, mixed> $attributes */
function costCenterRealization(Client $client, User $creator, array $attributes = []): WorkRealization
{
    $product = Product::factory()->create(['client_id' => $client->getKey(), ...($attributes['product'] ?? [])]);
    unset($attributes['product']);

    return WorkRealization::query()->withoutGlobalScopes()->create($attributes + [
        'client_id' => $client->getKey(),
        'work_date' => '2026-09-09',
        'shift_id' => Shift::factory()->create(['client_id' => $client->getKey()])->getKey(),
        'product_id' => $product->getKey(),
        'sku_snapshot' => $product->sku,
        'product_name_snapshot' => $product->name,
        'unit_name_snapshot' => 'Box',
        'total_output' => 10,
        'created_by' => $creator->getKey(),
    ]);
}

it('stores the chosen cost center for a role without the products menu', function () {
    $client = Client::factory()->create();
    $leader = costCenterUser($client, 'leader');
    $costCenter = CostCenter::factory()->create(['client_id' => $client->getKey()]);

    $this->actingAs($leader)->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), costCenterPayload($client, ['cost_center_id' => $costCenter->getKey()]))
        ->assertCreated();

    $this->assertDatabaseHas('work_realizations', ['client_id' => $client->getKey(), 'cost_center_id' => $costCenter->getKey()]);
});

it('saves a realization without a cost center', function () {
    $client = Client::factory()->create();

    $this->actingAs(costCenterUser($client, 'admin'))->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), costCenterPayload($client, ['cost_center_id' => '']))
        ->assertCreated();

    $this->assertDatabaseHas('work_realizations', ['client_id' => $client->getKey(), 'cost_center_id' => null]);
});

it('rejects an inactive or foreign cost center', function (bool $foreign) {
    $client = Client::factory()->create();
    $costCenter = CostCenter::factory()->create([
        'client_id' => $foreign ? Client::factory()->create()->getKey() : $client->getKey(),
        'status' => $foreign ? 'active' : 'inactive',
    ]);

    $this->actingAs(costCenterUser($client, 'admin'))->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('realizations.store'), costCenterPayload($client, ['cost_center_id' => $costCenter->getKey()]))
        ->assertInvalid(['cost_center_id']);

    $this->assertDatabaseCount('work_realizations', 0);
})->with(['another client' => true, 'inactive' => false]);

it('checks a super admin cost center against the client that owns the SKU', function () {
    $admin = User::factory()->superAdmin()->create();
    $pageClient = Client::factory()->create();
    $productClient = Client::factory()->create();
    $pageCostCenter = CostCenter::factory()->create(['client_id' => $pageClient->getKey()]);
    $productCostCenter = CostCenter::factory()->create(['client_id' => $productClient->getKey()]);
    $payload = costCenterPayload($productClient);
    $this->actingAs($admin)->withSession(['current_client_id' => $pageClient->getKey()]);

    $this->postJson(route('realizations.store'), ['cost_center_id' => $pageCostCenter->getKey()] + $payload)
        ->assertInvalid(['cost_center_id']);
    $this->postJson(route('realizations.store'), ['cost_center_id' => $productCostCenter->getKey()] + $payload)
        ->assertCreated();

    $this->assertDatabaseHas('work_realizations', ['client_id' => $productClient->getKey(), 'cost_center_id' => $productCostCenter->getKey()]);
});

it('lists only active cost centers of the active client that match the search', function () {
    $client = Client::factory()->create();
    $match = CostCenter::factory()->create(['client_id' => $client->getKey(), 'name' => 'Packing A']);
    CostCenter::factory()->create(['client_id' => $client->getKey(), 'name' => 'Gudang']);
    CostCenter::factory()->create(['client_id' => $client->getKey(), 'name' => 'Packing Lama', 'status' => 'inactive']);
    CostCenter::factory()->create(['client_id' => Client::factory()->create()->getKey(), 'name' => 'Packing Lain']);

    $this->actingAs(costCenterUser($client, 'leader'))->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('realizations.cost-centers.options', ['q' => 'Packing']))
        ->assertOk()
        ->assertExactJson(['results' => [['id' => $match->getKey(), 'text' => 'Packing A']]]);
});

it('forbids the cost center options without the realizations menu', function () {
    $client = Client::factory()->create();

    $this->actingAs(costCenterUser($client, 'client', ['products']))->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('realizations.cost-centers.options'))
        ->assertForbidden();
});

it('shows an optional cost center field on the create page', function () {
    $client = Client::factory()->create();

    $this->actingAs(costCenterUser($client, 'leader'))->withSession(['current_client_id' => $client->getKey()])
        ->get(route('realizations.create'))
        ->assertOk()
        ->assertSee('<span>Cost center</span><select name="cost_center_id"', false)
        ->assertSee(route('realizations.cost-centers.options'), false);
});

it('lets an admin change or clear the cost center but not move it to another client\'s', function () {
    $client = Client::factory()->create();
    $admin = costCenterUser($client, 'admin');
    $old = CostCenter::factory()->create(['client_id' => $client->getKey(), 'status' => 'inactive']);
    $new = CostCenter::factory()->create(['client_id' => $client->getKey()]);
    $foreign = CostCenter::factory()->create(['client_id' => Client::factory()->create()->getKey()]);
    $realization = costCenterRealization($client, $admin, ['cost_center_id' => $old->getKey()]);
    $this->actingAs($admin)->withSession(['current_client_id' => $client->getKey()]);
    $save = fn (mixed $costCenterId) => $this->putJson(route('realizations.admin-update', $realization), [
        'work_date' => '2026-09-09', 'shift_id' => $realization->shift_id, 'product_id' => $realization->product_id, 'cost_center_id' => $costCenterId,
    ]);

    $save($old->getKey())->assertOk();
    $save($foreign->getKey())->assertInvalid(['cost_center_id']);
    expect($realization->fresh()->cost_center_id)->toBe($old->getKey());
    $save($new->getKey())->assertOk();
    expect($realization->fresh()->cost_center_id)->toBe($new->getKey());
    $save('')->assertOk();
    expect($realization->fresh()->cost_center_id)->toBeNull();
});

it('does not let a leader change the cost center of their own realization', function () {
    $client = Client::factory()->create();
    $leader = costCenterUser($client, 'leader');
    $costCenter = CostCenter::factory()->create(['client_id' => $client->getKey()]);
    $realization = costCenterRealization($client, $leader);

    $this->actingAs($leader)->withSession(['current_client_id' => $client->getKey()])
        ->putJson(route('realizations.update', $realization), ['total_output' => 5, 'cost_center_id' => $costCenter->getKey()])
        ->assertForbidden();

    expect($realization->fresh()->cost_center_id)->toBeNull();
});

it('shows the realization cost center and falls back to the product\'s', function () {
    $client = Client::factory()->create();
    $admin = costCenterUser($client, 'admin');
    $own = CostCenter::factory()->create(['client_id' => $client->getKey(), 'name' => 'CC Realisasi']);
    $product = CostCenter::factory()->create(['client_id' => $client->getKey(), 'name' => 'CC Produk']);
    $chosen = costCenterRealization($client, $admin, ['cost_center_id' => $own->getKey(), 'product' => ['cost_center_id' => $product->getKey()]]);
    $fallback = costCenterRealization($client, $admin, ['product' => ['cost_center_id' => $product->getKey()]]);
    $this->actingAs($admin)->withSession(['current_client_id' => $client->getKey()]);

    $this->get(route('realizations.show', $chosen))->assertOk()->assertSee('CC Realisasi')->assertDontSee('CC Produk');
    $this->get(route('realizations.show', $fallback))->assertOk()->assertSee('CC Produk');
    $this->get(route('realizations.edit', $chosen))->assertOk()->assertSee('<option value="'.$own->getKey().'" selected>CC Realisasi</option>', false);
});

it('reports invoices by the realization cost center, then the product\'s', function () {
    $client = Client::factory()->create();
    $admin = User::factory()->superAdmin()->create();
    $own = CostCenter::factory()->create(['client_id' => $client->getKey(), 'name' => 'CC Realisasi']);
    $product = CostCenter::factory()->create(['client_id' => $client->getKey(), 'name' => 'CC Produk']);
    costCenterRealization($client, $admin, ['cost_center_id' => $own->getKey(), 'product' => ['sku' => 'SKU-OWN', 'cost_center_id' => $product->getKey(), 'po_price' => 100]]);
    costCenterRealization($client, $admin, ['product' => ['sku' => 'SKU-FALLBACK', 'cost_center_id' => $product->getKey(), 'po_price' => 100]]);
    costCenterRealization($client, $admin, ['product' => ['sku' => 'SKU-NONE', 'po_price' => 100]]);
    $this->actingAs($admin)->withSession(['current_client_id' => $client->getKey()]);
    $expected = ['SKU-FALLBACK' => 'CC Produk', 'SKU-NONE' => '—', 'SKU-OWN' => 'CC Realisasi'];

    $borongan = collect($this->getJson(route('invoices.index', ['draw' => 1, 'start' => 0, 'length' => 10]))->assertOk()->json('data'));
    $report = collect($this->getJson(route('reports.invoice', ['draw' => 1, 'start' => 0, 'length' => 10]))->assertOk()->json('data'));
    expect($borongan->pluck('cost_center', 'sku')->sortKeys()->all())->toBe($expected)
        ->and($report->pluck('cost_center', 'sku')->sortKeys()->all())->toBe($expected);

    $filtered = fn (CostCenter $costCenter): array => collect($this->getJson(route('invoices.index', ['draw' => 1, 'start' => 0, 'length' => 10, 'cost_center_id' => $costCenter->getKey()]))->json('data'))->pluck('sku')->all();
    expect($filtered($own))->toBe(['SKU-OWN'])
        ->and($filtered($product))->toBe(['SKU-FALLBACK']);
});

it('keeps a cost center that a realization still uses', function () {
    $client = Client::factory()->create();
    $admin = User::factory()->superAdmin()->create();
    $costCenter = CostCenter::factory()->create(['client_id' => $client->getKey()]);
    costCenterRealization($client, $admin, ['cost_center_id' => $costCenter->getKey()]);

    $this->actingAs($admin)->withSession(['current_client_id' => $client->getKey()])
        ->deleteJson(route('cost-centers.destroy', $costCenter))
        ->assertConflict()
        ->assertJsonPath('message', 'Cost center tidak dapat dihapus karena masih dipakai pada produk atau realisasi.');
});

it('lets a super admin save the edit form of a realization outside the session client', function () {
    $admin = User::factory()->superAdmin()->create();
    $sessionClient = Client::factory()->create();
    $client = Client::factory()->create();
    $costCenter = CostCenter::factory()->create(['client_id' => $client->getKey()]);
    $realization = costCenterRealization($client, $admin);
    $this->actingAs($admin)->withSession(['current_client_id' => $sessionClient->getKey()]);

    $this->get(route('realizations.edit', ['realization' => $realization, 'client_id' => $client->getKey()]))
        ->assertOk()
        ->assertSee('<input type="hidden" name="client_id" value="'.$client->getKey().'">', false);
    $this->putJson(route('realizations.admin-update', $realization), [
        'client_id' => $client->getKey(), 'work_date' => '2026-09-09', 'shift_id' => $realization->shift_id, 'product_id' => $realization->product_id, 'cost_center_id' => $costCenter->getKey(),
    ])->assertOk();

    expect($realization->fresh()->cost_center_id)->toBe($costCenter->getKey())
        ->and($realization->fresh()->client_id)->toBe($client->getKey());
});

it('keeps a super admin on the realization\'s client between its detail and edit pages', function () {
    $admin = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $realization = costCenterRealization($client, $admin);
    $this->actingAs($admin)->withSession(['current_client_id' => Client::factory()->create()->getKey()]);
    $edit = route('realizations.edit', ['realization' => $realization, 'client_id' => $client->getKey()]);
    $show = route('realizations.show', ['realization' => $realization, 'client_id' => $client->getKey()]);

    $this->get($show)->assertOk()->assertSee('href="'.e($edit).'"', false);
    expect(substr_count($this->get($edit)->assertOk()->getContent(), 'href="'.e($show).'"'))->toBe(2);
});
