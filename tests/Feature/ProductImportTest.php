<?php

use App\Exports\ProductTemplateExport;
use App\Imports\ProductImport;
use App\Models\Client;
use App\Models\CostCenter;
use App\Models\Group;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

it('shows product import controls', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('products.index'))
        ->assertOk()
        ->assertSee('data-product-import-open', false)
        ->assertSee('data-product-import-form', false)
        ->assertSee(route('products.template'), false);
});

/**
 * @param  array<int, array<int, mixed>>  $rows
 * @param  array<int, string>  $headings
 */
function buildProductImportFile(array $rows, array $headings = ['Client Code *', 'SKU', 'Nama Produk', 'Kode Satuan', 'Harga PO', 'Tarif Karyawan', 'Output per Jam', 'Status']): UploadedFile
{
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([$headings, ...$rows]);
    $path = tempnam(sys_get_temp_dir(), 'product-import').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return new UploadedFile($path, 'import.xlsx', null, null, true);
}

it('downloads a product import template with code-based master columns', function () {
    Excel::fake();
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create(['code' => 'CL-PROD']);
    $unit = Unit::factory()->create(['client_id' => $client->getKey(), 'code' => 'PCS']);
    Group::factory()->create(['client_id' => $client->getKey(), 'code' => 'FOOD']);
    CostCenter::factory()->create(['client_id' => $client->getKey(), 'code' => 'PACK']);

    $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('products.template'))
        ->assertOk();

    Excel::assertDownloaded('template-master-produk.xlsx', function (ProductTemplateExport $export) use ($client, $unit): bool {
        return $export->headings() === ['Client Code *', 'SKU', 'Nama Produk', 'Kode Satuan', 'Harga PO', 'Tarif Karyawan', 'Output per Jam', 'Status']
            && $export->array()[0] === [$client->code, 'SKU-CONTOH-001', 'Nama Produk Contoh', $unit->code, 0, 0, 0, 'active'];
    });
});

it('imports products by resolving client and master codes', function () {
    $user = User::factory()->superAdmin()->create();
    $currentClient = Client::factory()->create(['code' => 'CL-CURRENT']);
    $targetClient = Client::factory()->create(['code' => 'CL-TARGET']);
    $unit = Unit::factory()->create(['client_id' => $targetClient->getKey(), 'code' => 'PCS']);
    $file = buildProductImportFile([
        [$targetClient->code, 'SKU-001', 'Kopi Sachet', $unit->code, 15000, 550.75, 120, 'active'],
    ]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $currentClient->getKey()])
        ->post(route('products.import'), ['file' => $file]);

    $response->assertOk()->assertJson(['message' => '1 baris produk berhasil diimpor.']);
    $this->assertDatabaseHas('products', [
        'client_id' => $targetClient->getKey(),
        'sku' => 'SKU-001',
        'unit_id' => $unit->getKey(),
        'group_id' => null,
        'cost_center_id' => null,
        'employee_rate' => 550.750,
    ]);
});

it('imports a product using an active unit from another client', function () {
    $user = User::factory()->superAdmin()->create();
    $currentClient = Client::factory()->create(['code' => 'CL-CURRENT']);
    $targetClient = Client::factory()->create(['code' => 'CST236']);
    $sharedUnit = Unit::factory()->create([
        'client_id' => $currentClient->getKey(),
        'code' => 'KRT',
        'name' => 'Karton',
    ]);
    $file = buildProductImportFile([
        [$targetClient->code, 'SKU-SHARED-UNIT', 'Produk Karton', 'KRT', 0, 0, 0, 'active'],
    ]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $currentClient->getKey()])
        ->post(route('products.import'), ['file' => $file]);

    $response->assertOk()->assertJson(['message' => '1 baris produk berhasil diimpor.']);
    $this->assertDatabaseHas('products', [
        'client_id' => $targetClient->getKey(),
        'sku' => 'SKU-SHARED-UNIT',
        'unit_id' => $sharedUnit->getKey(),
    ]);
});

it('resolves shared units outside the import user client list', function () {
    $targetClient = Client::factory()->create(['code' => 'CST236']);
    $unitOwnerClient = Client::factory()->create();
    $sharedUnit = Unit::factory()->create([
        'client_id' => $unitOwnerClient->getKey(),
        'code' => 'KRT',
        'name' => 'Karton',
    ]);
    $file = buildProductImportFile([
        [$targetClient->code, 'SKU-SHARED-UNIT-RESTRICTED', 'Produk Karton', 'KRT', 0, 0, 0, 'active'],
    ]);
    $import = new ProductImport($targetClient->getKey(), [$targetClient->getKey()]);

    Excel::import($import, $file);

    expect($import->failures)->toBe([]);
    $this->assertDatabaseHas('products', [
        'client_id' => $targetClient->getKey(),
        'sku' => 'SKU-SHARED-UNIT-RESTRICTED',
        'unit_id' => $sharedUnit->getKey(),
    ]);
});

it('reports invalid master codes while importing valid product rows', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create(['code' => 'CL-PROD']);
    $unit = Unit::factory()->create(['client_id' => $client->getKey(), 'code' => 'PCS']);
    $file = buildProductImportFile([
        [$client->code, 'SKU-VALID', 'Produk Valid', $unit->code, 0, 0, 0, 'active'],
        [$client->code, 'SKU-INVALID', 'Produk Invalid', 'UNKNOWN', 0, 0, 0, 'active'],
    ]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('products.import'), ['file' => $file]);

    $response->assertStatus(207)->assertJsonPath('failures.0.row', 3);
    expect($response->json('failures.0.errors.0'))->toContain('Kode satuan "UNKNOWN"');
    $this->assertDatabaseHas('products', ['client_id' => $client->getKey(), 'sku' => 'SKU-VALID']);
    $this->assertDatabaseMissing('products', ['client_id' => $client->getKey(), 'sku' => 'SKU-INVALID']);
});

it('rejects product rows when client code is blank', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create(['code' => 'CL-PROD']);
    $unit = Unit::factory()->create(['client_id' => $client->getKey(), 'code' => 'PCS']);
    $file = buildProductImportFile([
        ['', 'SKU-ACTIVE', 'Produk Client Aktif', $unit->code, 0, 0, 0, 'active'],
    ]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('products.import'), ['file' => $file]);

    $response->assertUnprocessable()
        ->assertJsonPath('failures.0.row', 2);
    expect($response->json('failures.0.errors.0'))->toContain('Client Code wajib diisi.');
    $this->assertDatabaseMissing('products', ['client_id' => $client->getKey(), 'sku' => 'SKU-ACTIVE']);
});

it('ignores group and cost center columns from an older template', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create(['code' => 'CL-PROD']);
    $unit = Unit::factory()->create(['client_id' => $client->getKey(), 'code' => 'PCS']);
    Group::factory()->create(['client_id' => $client->getKey(), 'code' => 'FOOD']);
    $file = buildProductImportFile(
        [[$client->code, 'SKU-OLD', 'Produk Template Lama', $unit->code, 'FOOD', 'TIDAK-ADA', 0, 0, 0, 'active']],
        ['Client Code *', 'SKU', 'Nama Produk', 'Kode Satuan', 'Kode Group', 'Kode Cost Center', 'Harga PO', 'Tarif Karyawan', 'Output per Jam', 'Status'],
    );

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('products.import'), ['file' => $file]);

    $response->assertOk()->assertJson(['message' => '1 baris produk berhasil diimpor.']);
    $this->assertDatabaseHas('products', ['sku' => 'SKU-OLD', 'group_id' => null, 'cost_center_id' => null]);
});

it('rejects a re-imported SKU that is already registered for the client', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create(['code' => 'CL-PROD']);
    $unit = Unit::factory()->create(['client_id' => $client->getKey(), 'code' => 'PCS']);
    $group = Group::factory()->create(['client_id' => $client->getKey()]);
    $costCenter = CostCenter::factory()->create(['client_id' => $client->getKey()]);
    $product = Product::factory()->create([
        'client_id' => $client->getKey(),
        'sku' => 'SKU-EXISTING',
        'name' => 'Nama Lama',
        'group_id' => $group->getKey(),
        'cost_center_id' => $costCenter->getKey(),
    ]);
    $file = buildProductImportFile([
        [$client->code, 'SKU-EXISTING', 'Nama Baru', $unit->code, 0, 0, 0, 'active'],
        [$client->code, 'SKU-BARU', 'Produk Baru', $unit->code, 0, 0, 0, 'active'],
    ]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('products.import'), ['file' => $file]);

    $response->assertStatus(207);
    expect($response->json('failures.0.row'))->toBe(2);
    expect($response->json('failures.0.errors.0'))->toContain('SKU "SKU-EXISTING" sudah terdaftar pada client ini.');
    $this->assertDatabaseHas('products', [
        'id' => $product->getKey(),
        'name' => 'Nama Lama',
        'group_id' => $group->getKey(),
        'cost_center_id' => $costCenter->getKey(),
    ]);
    $this->assertDatabaseHas('products', ['client_id' => $client->getKey(), 'sku' => 'SKU-BARU']);
});

it('allows the same SKU on a different client', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create(['code' => 'CL-PROD']);
    $otherClient = Client::factory()->create(['code' => 'CL-LAIN']);
    Unit::factory()->create(['client_id' => $client->getKey(), 'code' => 'PCS']);
    Product::factory()->create(['client_id' => $client->getKey(), 'sku' => 'SKU-SHARED']);
    $file = buildProductImportFile([
        [$otherClient->code, 'SKU-SHARED', 'Produk Client Lain', 'PCS', 0, 0, 0, 'active'],
    ]);

    $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('products.import'), ['file' => $file])
        ->assertOk()->assertJson(['message' => '1 baris produk berhasil diimpor.']);

    $this->assertDatabaseHas('products', ['client_id' => $otherClient->getKey(), 'sku' => 'SKU-SHARED']);
});

it('rejects product rows for a client the user cannot access', function () {
    $client = Client::factory()->create(['code' => 'CL-PROD']);
    $otherClient = Client::factory()->create(['code' => 'CL-LAIN']);
    $unit = Unit::factory()->create(['client_id' => $client->getKey(), 'code' => 'PCS']);
    $file = buildProductImportFile([
        [$otherClient->code, 'SKU-FOREIGN', 'Produk Client Lain', $unit->code, 0, 0, 0, 'active'],
    ]);
    $import = new ProductImport($client->getKey(), [$client->getKey()]);

    Excel::import($import, $file);

    expect($import->failures[0]['errors'][0])->toContain('Client dengan kode "CL-LAIN"');
    $this->assertDatabaseMissing('products', ['sku' => 'SKU-FOREIGN']);
});

/**
 * Builds a template file whose prices are text cells, the way Excel stores "15.000" typed as text.
 */
function buildTextPriceProductFile(string $clientCode, string $unitCode, string $poPrice, string $employeeRate, string $output = '120'): UploadedFile
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray([['Client Code *', 'SKU', 'Nama Produk', 'Kode Satuan', 'Harga PO', 'Tarif Karyawan', 'Output per Jam', 'Status']]);
    foreach ([$clientCode, 'SKU-TEXT', 'Produk Teks', $unitCode, $poPrice, $employeeRate, $output, 'active'] as $index => $value) {
        $sheet->setCellValueExplicit([$index + 1, 2], $value, DataType::TYPE_STRING);
    }
    $path = tempnam(sys_get_temp_dir(), 'product-text').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return new UploadedFile($path, 'import.xlsx', null, null, true);
}

it('reads a dot as thousands and a comma as decimals in product prices', function (string $typed, float $expected) {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $unit = Unit::factory()->create(['client_id' => $client->getKey()]);

    $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()])
        ->post(route('products.import'), ['file' => buildTextPriceProductFile($client->code, $unit->code, $typed, $typed, '1.200')])
        ->assertOk();

    $product = Product::query()->where('sku', 'SKU-TEXT')->firstOrFail();
    expect((float) $product->po_price)->toBe($expected)
        ->and((float) $product->employee_rate)->toBe($expected)
        ->and($product->estimated_output_per_hour)->toBe(1200);
})->with([
    ['15000', 15000.0], ['15.000', 15000.0], ['Rp 15.000', 15000.0], ['1.250.000', 1250000.0], ['550.750', 550750.0],
    ['550,75', 550.75], ['550,750', 550.75], ['15.000,5', 15000.5], ['Rp15.000,500', 15000.5],
]);

it('rejects product prices it cannot read instead of guessing', function (string $typed) {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $unit = Unit::factory()->create(['client_id' => $client->getKey()]);

    $response = $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()])
        ->post(route('products.import'), ['file' => buildTextPriceProductFile($client->code, $unit->code, $typed, '100')]);

    $response->assertUnprocessable();
    expect($response->json('failures.0.errors.0'))->toContain('Titik untuk ribuan, koma untuk desimal');
    $this->assertDatabaseMissing('products', ['sku' => 'SKU-TEXT']);
})->with(['550.75', '15000.5', '15.00.000', '15,0000', 'lima belas ribu', '-15.000']);
