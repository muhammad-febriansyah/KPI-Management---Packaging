<?php

use App\Models\Client;
use App\Models\CostCenter;
use App\Models\Group;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('keeps the product index responsive on narrow screens', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('products.index'));

    $response->assertOk()
        ->assertSee('data-product-table-wrapper', false)
        ->assertSee('overflow-x-auto', false)
        ->assertSee('min-w-[840px]', false)
        ->assertSee('flex-col', false)
        ->assertSee('w-full', false)
        ->assertSee('data-product-create', false)
        ->assertSee('name="employee_rate"', false)
        ->assertDontSee('name="old_employee_rate"', false)
        ->assertDontSee('name="new_employee_rate"', false)
        ->assertDontSee('data-manage-modal-open="unit"', false)
        ->assertDontSee('data-manage-modal-open="group"', false)
        ->assertDontSee('data-manage-modal-open="cost-center"', false);
});

it('includes related names and rates in detail and edit payloads for the datatable', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create(['name' => 'PT Produk Uji']);
    $unit = Unit::factory()->create(['client_id' => $client->id, 'name' => 'Karton']);
    $group = Group::factory()->create(['client_id' => $client->id, 'name' => 'Group A']);
    $costCenter = CostCenter::factory()->create(['client_id' => $client->id, 'name' => 'CC Produksi']);
    Product::create([
        'client_id' => $client->id,
        'sku' => 'SKU-001',
        'name' => 'Kopi Sachet 25g',
        'unit_id' => $unit->id,
        'group_id' => $group->id,
        'cost_center_id' => $costCenter->id,
        'po_price' => 15000.500,
        'employee_rate' => 550.750,
        'estimated_output_per_hour' => 120,
        'status' => 'active',
    ]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('products.index', ['draw' => 1, 'start' => 0, 'length' => 10]));

    $response->assertOk();
    $response->assertJsonPath('data.0.client_name', $client->name);
    $html = $response->json('data.0.action');

    expect($html)
        ->toContain('data-product-detail=')
        ->toContain('&quot;client_status&quot;:&quot;active&quot;')
        ->toContain('&quot;unit_name&quot;:&quot;Karton&quot;')
        ->toContain('&quot;group_name&quot;:&quot;Group A&quot;')
        ->toContain('&quot;cost_center_name&quot;:&quot;CC Produksi&quot;')
        ->toContain('data-product=')
        ->toContain('&quot;po_price&quot;:&quot;15000.500&quot;')
        ->toContain('&quot;employee_rate&quot;:&quot;550.750&quot;');

    expect(substr_count($html, '&quot;client_code&quot;:&quot;'.$client->code.'&quot;'))
        ->toBe(2)
        ->and(substr_count($html, '&quot;client_name&quot;:&quot;'.$client->name.'&quot;'))
        ->toBe(2);

    expect(substr_count($html, '&quot;unit_name&quot;:&quot;Karton&quot;'))->toBe(2)
        ->and(substr_count($html, '&quot;group_name&quot;:&quot;Group A&quot;'))->toBe(2)
        ->and(substr_count($html, '&quot;cost_center_name&quot;:&quot;CC Produksi&quot;'))->toBe(2);
});

it('shows products from all active clients to super admins', function () {
    $user = User::factory()->superAdmin()->create();
    $currentClient = Client::factory()->create(['name' => 'Client Aktif']);
    $otherClient = Client::factory()->create(['name' => 'Client Lain']);
    Product::factory()->create(['client_id' => $currentClient->getKey(), 'name' => 'Produk Aktif']);
    Product::factory()->create(['client_id' => $otherClient->getKey(), 'name' => 'Cumi']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $currentClient->getKey()])
        ->getJson(route('products.index', ['draw' => 1, 'start' => 0, 'length' => 10]));

    $response->assertOk()
        ->assertJsonFragment(['client_name' => $currentClient->name])
        ->assertJsonFragment(['client_name' => $otherClient->name]);
});

it('filters product listing by selected client', function () {
    $user = User::factory()->superAdmin()->create();
    $currentClient = Client::factory()->create(['name' => 'Client Aktif']);
    $otherClient = Client::factory()->create(['name' => 'Client Lain']);
    Product::factory()->create(['client_id' => $currentClient->getKey(), 'name' => 'Produk Aktif']);
    Product::factory()->create(['client_id' => $otherClient->getKey(), 'name' => 'Cumi']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $currentClient->getKey()])
        ->getJson(route('products.index', ['draw' => 1, 'start' => 0, 'length' => 10, 'client_id' => $otherClient->getKey()]));

    $response->assertOk()
        ->assertJsonPath('recordsFiltered', 1)
        ->assertJsonFragment(['client_name' => $otherClient->name])
        ->assertJsonMissing(['client_name' => $currentClient->name]);
});

it('shows a searchable client selector in the product form', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create(['name' => 'PT Produk Aktif']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('products.index'));

    $response->assertOk()
        ->assertSee('>Client<', false)
        ->assertSee('name="client_id"', false)
        ->assertSee('data-select2-select', false)
        ->assertSee('data-select2-remote="'.route('clients.options').'"', false)
        ->assertSee('Pilih client...', false)
        ->assertSee('data-product-client-filter', false)
        ->assertSee('data-select2-select', false)
        ->assertSee('data-select2-placeholder="Semua client"', false)
        ->assertSee('placeholder="Contoh: PROD"', false)
        ->assertSee('placeholder="Contoh: Operator Produksi"', false)
        ->assertSee('Pilih status...', false)
        ->assertSee('Kode <span class="text-danger">*</span>', false);
});

it('loads only active units remotely for the product form', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $inactiveUnit = Unit::factory()->create(['client_id' => $client->getKey(), 'name' => 'Lusin', 'status' => 'inactive']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('products.index'));

    $response->assertOk()
        ->assertSee('data-tom-select-remote="'.route('units.options').'"', false)
        ->assertDontSee('value="'.$inactiveUnit->getKey().'"', false)
        ->assertDontSee('>'.$inactiveUnit->name.'<', false);
});

it('renders active product master options in the product form', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $unit = Unit::factory()->create(['client_id' => $client->getKey(), 'name' => 'Box', 'status' => 'active']);
    $group = Group::factory()->create(['client_id' => $client->getKey(), 'name' => 'Produksi', 'status' => 'active']);
    $costCenter = CostCenter::factory()->create(['client_id' => $client->getKey(), 'name' => 'Packing', 'status' => 'active']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('products.index'));

    $response->assertOk()
        ->assertSee('value="'.$unit->getKey().'">'.$unit->name.'</option>', false)
        ->assertSee('value="'.$group->getKey().'">'.$group->name.'</option>', false)
        ->assertSee('value="'.$costCenter->getKey().'">'.$costCenter->name.'</option>', false);
});

it('hides group and cost center when adding a product but keeps them in the edit form', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $html = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('products.index'))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toMatch('/<label data-hidden-on-create hidden[^>]*><span>Group<\/span><select name="group_id"/')
        ->toMatch('/<label data-hidden-on-create hidden[^>]*><span>Cost center<\/span><select name="cost_center_id"/')
        ->and(substr_count($html, 'data-hidden-on-create'))->toBe(2);
});

it('loads product master options for the selected client', function () {
    $user = User::factory()->superAdmin()->create();
    $currentClient = Client::factory()->create();
    $selectedClient = Client::factory()->create();
    $otherUnit = Unit::factory()->create(['client_id' => $currentClient->getKey(), 'name' => 'Other Unit']);
    $otherGroup = Group::factory()->create(['client_id' => $currentClient->getKey(), 'name' => 'Other Group']);
    $otherCostCenter = CostCenter::factory()->create(['client_id' => $currentClient->getKey(), 'name' => 'Other Cost Center']);
    $unit = Unit::factory()->create(['client_id' => $selectedClient->getKey(), 'name' => 'Box']);
    $group = Group::factory()->create(['client_id' => $selectedClient->getKey(), 'name' => 'Produksi']);
    $costCenter = CostCenter::factory()->create(['client_id' => $selectedClient->getKey(), 'name' => 'Packing']);

    $this->actingAs($user)->withSession(['current_client_id' => $currentClient->getKey()]);

    $this->getJson(route('units.options', ['client_id' => $selectedClient->getKey()]))
        ->assertOk()
        ->assertJsonFragment(['id' => $unit->getKey(), 'text' => 'Box'])
        ->assertJsonFragment(['id' => $otherUnit->getKey(), 'text' => 'Other Unit']);
    $this->getJson(route('groups.options', ['client_id' => $selectedClient->getKey()]))
        ->assertOk()
        ->assertJsonFragment(['id' => $group->getKey(), 'text' => 'Produksi'])
        ->assertJsonMissing(['id' => $otherGroup->getKey(), 'text' => 'Other Group']);
    $this->getJson(route('cost-centers.options', ['client_id' => $selectedClient->getKey()]))
        ->assertOk()
        ->assertJsonFragment(['id' => $costCenter->getKey(), 'text' => 'Packing'])
        ->assertJsonMissing(['id' => $otherCostCenter->getKey(), 'text' => 'Other Cost Center']);
});

it('rejects product master options for an inactive client', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $inactiveClient = Client::factory()->inactive()->create();

    $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()]);

    $this->getJson(route('groups.options', ['client_id' => $inactiveClient->getKey()]))->assertForbidden();
    $this->getJson(route('cost-centers.options', ['client_id' => $inactiveClient->getKey()]))->assertForbidden();
});

it('rejects an inactive unit when storing a product', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $inactiveUnit = Unit::factory()->create(['client_id' => $client->getKey(), 'status' => 'inactive']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('products.store'), [
            'client_id' => $client->getKey(),
            'unit_id' => $inactiveUnit->getKey(),
            'sku' => 'SKU-INACTIVE-UNIT',
            'name' => 'Produk Unit Nonaktif',
            'status' => 'active',
        ]);

    $response->assertUnprocessable()->assertJsonValidationErrors('unit_id');
    $this->assertDatabaseMissing('products', ['sku' => 'SKU-INACTIVE-UNIT']);
});

it('creates a product for the selected client', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $otherClient = Client::factory()->create();

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('products.store'), [
            'client_id' => $otherClient->getKey(),
            'sku' => 'SKU-CREATE-001',
            'name' => 'Produk Baru',
            'po_price' => 12500,
            'employee_rate' => 300,
            'estimated_output_per_hour' => 120,
            'status' => 'active',
        ]);

    $response->assertCreated()->assertJsonPath('message', 'Produk berhasil ditambahkan.');
    $this->assertDatabaseHas('products', [
        'client_id' => $otherClient->getKey(),
        'sku' => 'SKU-CREATE-001',
        'name' => 'Produk Baru',
        'employee_rate' => 300,
    ]);
});

it('uses global units and selected-client groups and cost centers when storing a product', function () {
    $user = User::factory()->superAdmin()->create();
    $currentClient = Client::factory()->create();
    $selectedClient = Client::factory()->create();
    $unit = Unit::factory()->create(['client_id' => $currentClient->getKey(), 'name' => 'Global Box']);
    $group = Group::factory()->create(['client_id' => $selectedClient->getKey(), 'name' => 'Produksi']);
    $costCenter = CostCenter::factory()->create(['client_id' => $selectedClient->getKey(), 'name' => 'Packing']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $currentClient->getKey()])
        ->postJson(route('products.store'), [
            'client_id' => $selectedClient->getKey(),
            'unit_id' => $unit->getKey(),
            'group_id' => $group->getKey(),
            'cost_center_id' => $costCenter->getKey(),
            'sku' => 'SKU-CLIENT-MASTER',
            'name' => 'Produk Client Master',
            'status' => 'active',
        ]);

    $response->assertCreated()->assertJsonPath('message', 'Produk berhasil ditambahkan.');
    $this->assertDatabaseHas('products', [
        'client_id' => $selectedClient->getKey(),
        'unit_id' => $unit->getKey(),
        'group_id' => $group->getKey(),
        'cost_center_id' => $costCenter->getKey(),
    ]);
});

it('rejects another client group and cost center when storing a product', function () {
    $user = User::factory()->superAdmin()->create();
    $activeClient = Client::factory()->create();
    $selectedClient = Client::factory()->create();
    $foreignGroup = Group::factory()->create(['client_id' => $activeClient->getKey()]);
    $foreignCostCenter = CostCenter::factory()->create(['client_id' => $activeClient->getKey()]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $activeClient->getKey()])
        ->postJson(route('products.store'), [
            'client_id' => $selectedClient->getKey(),
            'group_id' => $foreignGroup->getKey(),
            'cost_center_id' => $foreignCostCenter->getKey(),
            'sku' => 'SKU-WRONG-CLIENT-MASTER',
            'name' => 'Produk invalid',
            'status' => 'active',
        ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['group_id', 'cost_center_id'])
        ->assertJsonPath('errors.group_id.0', 'Group yang dipilih tidak aktif atau bukan milik client ini.')
        ->assertJsonPath('errors.cost_center_id.0', 'Cost center yang dipilih tidak aktif atau bukan milik client ini.');
    $this->assertDatabaseMissing('products', ['sku' => 'SKU-WRONG-CLIENT-MASTER']);
});

it('rejects another client group and cost center when updating a product', function () {
    $user = User::factory()->superAdmin()->create();
    $activeClient = Client::factory()->create();
    $selectedClient = Client::factory()->create();
    $product = Product::factory()->create([
        'client_id' => $activeClient->getKey(),
        'sku' => 'SKU-UPDATE-CLIENT-MASTER',
    ]);
    $foreignGroup = Group::factory()->create(['client_id' => $activeClient->getKey()]);
    $foreignCostCenter = CostCenter::factory()->create(['client_id' => $activeClient->getKey()]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $activeClient->getKey()])
        ->putJson(route('products.update', $product), [
            'client_id' => $selectedClient->getKey(),
            'group_id' => $foreignGroup->getKey(),
            'cost_center_id' => $foreignCostCenter->getKey(),
            'sku' => 'SKU-UPDATE-CLIENT-MASTER',
            'name' => 'Produk invalid',
            'status' => 'active',
        ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['group_id', 'cost_center_id'])
        ->assertJsonPath('errors.group_id.0', 'Group yang dipilih tidak aktif atau bukan milik client ini.')
        ->assertJsonPath('errors.cost_center_id.0', 'Cost center yang dipilih tidak aktif atau bukan milik client ini.');
    $this->assertDatabaseHas('products', [
        'id' => $product->getKey(),
        'client_id' => $activeClient->getKey(),
        'sku' => 'SKU-UPDATE-CLIENT-MASTER',
    ]);
});

it('updates a product without changing its client ownership', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $otherClient = Client::factory()->create();
    $product = Product::factory()->create([
        'client_id' => $client->getKey(),
        'sku' => 'SKU-UPDATE-001',
        'name' => 'Nama Lama',
    ]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->putJson(route('products.update', $product), [
            'client_id' => $otherClient->getKey(),
            'sku' => 'SKU-UPDATE-001-REV',
            'name' => 'Nama Baru',
            'status' => 'inactive',
        ]);

    $response->assertOk()->assertJsonPath('message', 'Produk berhasil diperbarui.');
    $this->assertDatabaseHas('products', [
        'id' => $product->getKey(),
        'client_id' => $otherClient->getKey(),
        'sku' => 'SKU-UPDATE-001-REV',
        'name' => 'Nama Baru',
        'status' => 'inactive',
    ]);
});

it('stores and updates a product whose prices are left blank', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $blank = ['client_id' => $client->getKey(), 'sku' => 'SKU-BLANK', 'name' => 'Harga Kosong', 'po_price' => '', 'employee_rate' => '', 'estimated_output_per_hour' => '', 'status' => 'active'];
    $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()]);

    $this->postJson(route('products.store'), $blank)->assertCreated();
    $product = Product::query()->where('sku', 'SKU-BLANK')->firstOrFail();
    expect((float) $product->po_price)->toBe(0.0)
        ->and((float) $product->employee_rate)->toBe(0.0);

    $product->update(['po_price' => 500]);
    $this->putJson(route('products.update', $product), $blank)->assertOk();
    expect((float) $product->fresh()->po_price)->toBe(0.0);
});
