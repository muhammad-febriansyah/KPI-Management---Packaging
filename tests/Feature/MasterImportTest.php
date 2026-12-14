<?php

use App\Exports\ClientTemplateExport;
use App\Exports\CostCenterTemplateExport;
use App\Exports\DeductionTemplateExport;
use App\Exports\EmployeeTemplateExport;
use App\Exports\GroupTemplateExport;
use App\Exports\ProductTemplateExport;
use App\Models\Client;
use App\Models\CostCenter;
use App\Models\Employee;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

function buildMasterImportFile(array $headings, array $rows, string $prefix): UploadedFile
{
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([$headings, ...$rows]);
    $path = tempnam(sys_get_temp_dir(), $prefix).'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return new UploadedFile($path, 'import.xlsx', null, null, true);
}

function readTemplateCellComment(object $export, string $cell): string
{
    $path = tempnam(sys_get_temp_dir(), 'master-template-comment');
    file_put_contents($path, Excel::raw($export, Maatwebsite\Excel\Excel::XLSX));

    try {
        return IOFactory::load($path)->getActiveSheet()->getComment($cell)->getText()->getPlainText();
    } finally {
        unlink($path);
    }
}

it('shows import controls on employee, group, cost center, and client master pages', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()]);
    $this->get(route('employees.index'))->assertOk()->assertSee('data-employee-import-open', false)->assertSee(route('employees.template'), false);
    $this->get(route('groups.index'))->assertOk()->assertSee('data-group-import-open', false)->assertSee(route('groups.template'), false);
    $this->get(route('cost-centers.index'))->assertOk()->assertSee('data-cost-center-import-open', false)->assertSee(route('cost-centers.template'), false);
    $this->get(route('clients.index'))->assertOk()->assertSee('data-client-import-open', false)->assertSee(route('clients.template'), false);
});

it('downloads code-based templates for employee, group, cost center, and client', function () {
    Excel::fake();
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create(['code' => 'CL-MASTER']);
    $group = Group::factory()->create(['client_id' => $client->getKey(), 'code' => 'GRP-01']);
    $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()]);

    $this->get(route('employees.template'))->assertOk();
    $this->get(route('groups.template'))->assertOk();
    $this->get(route('cost-centers.template'))->assertOk();
    $this->get(route('clients.template'))->assertOk();

    Excel::assertDownloaded('template-master-karyawan.xlsx', fn (EmployeeTemplateExport $export): bool => $export->headings()[0] === 'Client Code' && $export->headings()[10] === 'Group Code' && $export->array()[0][10] === $group->code);
    Excel::assertDownloaded('template-master-group.xlsx', fn (GroupTemplateExport $export): bool => $export->headings() === ['Client Code', 'Group Code', 'Nama Group', 'Status']);
    Excel::assertDownloaded('template-master-cost-center.xlsx', fn (CostCenterTemplateExport $export): bool => $export->headings() === ['Client Code', 'Cost Center Code', 'Nama Cost Center', 'Status']);
    Excel::assertDownloaded('template-master-client.xlsx', fn (ClientTemplateExport $export): bool => $export->headings() === ['Client Code', 'Nama Client', 'Timezone', 'Status']);
});

it('instructs master imports to use the client code from master data', function () {
    $client = Client::factory()->create();
    $expectedNote = 'Isi dengan Client Code dari menu Master Data > Client.';
    $exports = [
        new EmployeeTemplateExport($client, null),
        new GroupTemplateExport($client),
        new DeductionTemplateExport($client, null),
    ];

    foreach ($exports as $export) {
        expect(readTemplateCellComment($export, 'A1'))->toBe($expectedNote);
    }
    expect(readTemplateCellComment(new ProductTemplateExport($client, null), 'A1'))->toBe('Wajib diisi dengan Client Code dari menu Master Data > Client.');
});

it('imports clients using client code as upsert key', function () {
    $user = User::factory()->superAdmin()->create();
    $existing = Client::factory()->create(['code' => 'CL-001', 'name' => 'Nama Lama']);
    $file = buildMasterImportFile(['Client Code', 'Nama Client', 'Timezone', 'Status'], [
        ['CL-001', 'Nama Baru', 'Asia/Jakarta', 'active'],
        ['CL-002', 'Client Baru', 'Asia/Makassar', 'active'],
    ], 'client-import');

    $response = $this->actingAs($user)->post(route('clients.import'), ['file' => $file]);

    $response->assertOk()->assertJson(['message' => '2 baris client berhasil diimpor.']);
    $this->assertDatabaseHas('clients', ['id' => $existing->getKey(), 'name' => 'Nama Baru']);
    $this->assertDatabaseHas('clients', ['code' => 'CL-002', 'name' => 'Client Baru', 'timezone' => 'Asia/Makassar']);
});

it('imports groups and employees by client and group codes', function () {
    $user = User::factory()->superAdmin()->create();
    $currentClient = Client::factory()->create(['code' => 'CL-CURRENT']);
    $targetClient = Client::factory()->create(['code' => 'CL-TARGET']);
    $groupFile = buildMasterImportFile(['Client Code', 'Group Code', 'Nama Group', 'Status'], [
        [$targetClient->code, 'PACK', 'Packing', 'active'],
    ], 'group-import');

    $this->actingAs($user)->withSession(['current_client_id' => $currentClient->getKey()])
        ->post(route('groups.import'), ['file' => $groupFile])
        ->assertOk()->assertJson(['message' => '1 baris group berhasil diimpor.']);

    $group = Group::query()->withoutGlobalScopes()->where('client_id', $targetClient->getKey())->where('code', 'PACK')->firstOrFail();
    $employeeFile = buildMasterImportFile(['Client Code', 'SIM ID', 'Nama Lengkap', 'Email', 'Nomor Telepon', 'Tanggal Masuk', 'Tanggal Lahir', 'Jenis Kelamin', 'Status Karyawan', 'Status Perkawinan', 'Group Code', 'Status'], [
        [$targetClient->code, 'SIM-001', 'Karyawan Satu', 'karyawan.satu@example.com', '081234567890', '2026-09-01', '1995-01-01', 'male', 'permanent', 'single', $group->code, 'active'],
    ], 'employee-import');

    $this->post(route('employees.import'), ['file' => $employeeFile])
        ->assertOk()->assertJson(['message' => '1 baris karyawan berhasil diimpor.']);

    $employee = Employee::query()->withoutGlobalScopes()->where('client_id', $targetClient->getKey())->where('sim_id', 'SIM-001')->firstOrFail();
    expect($employee->group_id)->toBe($group->getKey());
    expect($employee->employee_no)->toBe('ID'.now()->format('Ym').'001');
    $this->assertDatabaseHas('users', ['id' => $employee->user_id, 'username' => $employee->employee_no, 'email' => 'karyawan.satu@example.com']);
    $this->assertDatabaseHas('client_user', ['client_id' => $targetClient->getKey(), 'user_id' => $employee->user_id, 'status' => 'active']);
});

it('imports cost centers by client code and upserts by cost center code', function () {
    $user = User::factory()->superAdmin()->create();
    $currentClient = Client::factory()->create(['code' => 'CL-CURRENT']);
    $targetClient = Client::factory()->create(['code' => 'CL-TARGET']);
    CostCenter::factory()->create(['client_id' => $targetClient->getKey(), 'code' => 'OPS', 'name' => 'Nama Lama']);
    $file = buildMasterImportFile(['Client Code', 'Cost Center Code', 'Nama Cost Center', 'Status'], [
        [$targetClient->code, 'OPS', 'Biaya Operasional', 'active'],
        [$targetClient->code, 'WH', 'Warehouse', 'inactive'],
        ['UNKNOWN', 'XX', 'Client Salah', 'active'],
        [$targetClient->code, 'wh', 'Duplikat', 'active'],
    ], 'cost-center-import');

    $response = $this->actingAs($user)->withSession(['current_client_id' => $currentClient->getKey()])
        ->post(route('cost-centers.import'), ['file' => $file]);

    $response->assertStatus(207)->assertJsonPath('message', '2 baris berhasil diimpor, 2 baris gagal. Perbaiki lalu import ulang baris yang gagal.');
    expect(collect($response->json('failures'))->pluck('row')->all())->toBe([4, 5]);
    expect($response->json('failures.0.errors.0'))->toContain('Client dengan kode "UNKNOWN"');
    expect($response->json('failures.1.errors.0'))->toContain('duplikat');
    $this->assertDatabaseHas('cost_centers', ['client_id' => $targetClient->getKey(), 'code' => 'OPS', 'name' => 'Biaya Operasional', 'status' => 'active']);
    $this->assertDatabaseHas('cost_centers', ['client_id' => $targetClient->getKey(), 'code' => 'WH', 'name' => 'Warehouse', 'status' => 'inactive']);
    expect(CostCenter::query()->withoutGlobalScopes()->where('client_id', $targetClient->getKey())->count())->toBe(2);
});

it('imports cost centers into the active client when the client code is blank', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create(['code' => 'CL-ACTIVE']);
    $file = buildMasterImportFile(['Client Code', 'Cost Center Code', 'Nama Cost Center', 'Status'], [
        ['', 'QC', 'Quality Control', ''],
    ], 'cost-center-default-import');

    $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()])
        ->post(route('cost-centers.import'), ['file' => $file])
        ->assertOk()->assertJson(['message' => '1 baris cost center berhasil diimpor.']);

    $this->assertDatabaseHas('cost_centers', ['client_id' => $client->getKey(), 'code' => 'QC', 'name' => 'Quality Control', 'status' => 'active']);
});

it('imports groups when the name column uses Group or Group Name headers', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create(['code' => 'CL-GRP-HDR']);

    $groupHeaderFile = buildMasterImportFile(['Client Code', 'Group Code', 'Group', 'Status'], [
        [$client->code, 'GRP-A', 'Line Packing A', 'active'],
    ], 'group-header-import');

    $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()])
        ->post(route('groups.import'), ['file' => $groupHeaderFile])
        ->assertOk()->assertJson(['message' => '1 baris group berhasil diimpor.']);

    $groupNameHeaderFile = buildMasterImportFile(['Client Code', 'Group Code', 'Group Name', 'Status'], [
        [$client->code, 'GRP-B', 'Line Packing B', 'active'],
    ], 'group-name-header-import');

    $this->post(route('groups.import'), ['file' => $groupNameHeaderFile])
        ->assertOk()->assertJson(['message' => '1 baris group berhasil diimpor.']);

    $this->assertDatabaseHas('groups', ['client_id' => $client->getKey(), 'code' => 'GRP-A', 'name' => 'Line Packing A']);
    $this->assertDatabaseHas('groups', ['client_id' => $client->getKey(), 'code' => 'GRP-B', 'name' => 'Line Packing B']);
});

it('imports employees whose group column carries the group name instead of the code', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create(['code' => 'CL-NAME']);
    $group = Group::factory()->create(['client_id' => $client->getKey(), 'code' => 'PACK', 'name' => 'Operator Packing']);
    $file = buildMasterImportFile(['Client Code', 'SIM ID', 'Nama Lengkap', 'Email', 'Nomor Telepon', 'Tanggal Masuk', 'Tanggal Lahir', 'Jenis Kelamin', 'Status Karyawan', 'Status Perkawinan', 'Nama Group', 'Status'], [
        [$client->code, 'SIM-NAMA', 'Karyawan Nama', '', '081234567890', '2026-09-01', '1995-01-01', 'male', 'permanent', 'single', 'Operator Packing', 'active'],
    ], 'employee-group-name-import');

    $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()])
        ->post(route('employees.import'), ['file' => $file])
        ->assertOk()->assertJson(['message' => '1 baris karyawan berhasil diimpor.']);

    $employee = Employee::query()->withoutGlobalScopes()->where('client_id', $client->getKey())->where('sim_id', 'SIM-NAMA')->firstOrFail();
    expect($employee->group_id)->toBe($group->getKey());
});

it('reports invalid group codes without discarding valid employee rows', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create(['code' => 'CL-MASTER']);
    $file = buildMasterImportFile(['Client Code', 'SIM ID', 'Nama Lengkap', 'Email', 'Nomor Telepon', 'Tanggal Masuk', 'Tanggal Lahir', 'Jenis Kelamin', 'Status Karyawan', 'Status Perkawinan', 'Group Code', 'Status'], [
        [$client->code, 'SIM-VALID', 'Karyawan Valid', 'valid@example.com', '081234567890', '2026-09-01', '1995-01-01', 'male', 'permanent', 'single', '', 'active'],
        [$client->code, 'SIM-INVALID', 'Karyawan Invalid', 'invalid@example.com', '081234567891', '2026-09-01', '1995-01-01', 'male', 'permanent', 'single', 'UNKNOWN', 'active'],
    ], 'employee-invalid-import');

    $response = $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()])->post(route('employees.import'), ['file' => $file]);

    $response->assertStatus(207)->assertJsonPath('failures.0.row', 3);
    expect($response->json('failures.0.errors.0'))->toContain('Group dengan kode atau nama "UNKNOWN"');
    $this->assertDatabaseHas('employees', ['client_id' => $client->getKey(), 'sim_id' => 'SIM-VALID']);
    $this->assertDatabaseMissing('employees', ['client_id' => $client->getKey(), 'sim_id' => 'SIM-INVALID']);
});

it('rejects employee import rows with a missing, repeated, or already registered SIM ID', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create(['code' => 'CL-SIM']);
    $otherClient = Client::factory()->create(['code' => 'CL-OTHER']);
    Employee::factory()->create(['client_id' => $client->getKey(), 'sim_id' => 'SIM-TAKEN']);
    $headings = ['Client Code', 'SIM ID', 'Nama Lengkap', 'Email', 'Nomor Telepon', 'Tanggal Masuk', 'Tanggal Lahir', 'Jenis Kelamin', 'Status Karyawan', 'Status Perkawinan', 'Group Code', 'Status'];
    $row = fn (string $clientCode, string $simId, string $name): array => [$clientCode, $simId, $name, str_replace(' ', '.', strtolower($name)).'@example.com', '081234567890', '2026-09-01', '1995-01-01', 'male', 'permanent', 'single', '', 'active'];
    $file = buildMasterImportFile($headings, [
        $row($client->code, '', 'Tanpa SIM'),
        $row($client->code, 'SIM-TAKEN', 'Sudah Terdaftar'),
        $row($client->code, 'SIM-NEW', 'Baru Satu'),
        $row($client->code, 'sim-new', 'Baru Dua'),
        $row($otherClient->code, 'SIM-TAKEN', 'Client Lain'),
    ], 'employee-sim-import');

    $response = $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()])->post(route('employees.import'), ['file' => $file]);

    $response->assertStatus(207);
    expect(collect($response->json('failures'))->pluck('row')->all())->toBe([2, 3, 5]);
    expect($response->json('failures.0.errors.0'))->toContain('SIM ID');
    expect($response->json('failures.1.errors.0'))->toContain('sudah terdaftar');
    expect($response->json('failures.2.errors.0'))->toContain('duplikat');
    expect(Employee::query()->withoutGlobalScopes()->where('client_id', $client->getKey())->where('sim_id', 'SIM-TAKEN')->count())->toBe(1);
    $this->assertDatabaseHas('employees', ['client_id' => $client->getKey(), 'sim_id' => 'SIM-NEW']);
    $this->assertDatabaseHas('employees', ['client_id' => $otherClient->getKey(), 'sim_id' => 'SIM-TAKEN']);
});

it('imports employees without an email and still rejects malformed, repeated, or used ones', function () {
    $user = User::factory()->superAdmin()->create(['email' => 'terpakai@example.com']);
    $client = Client::factory()->create(['code' => 'CL-EMAIL']);
    $headings = ['Client Code', 'SIM ID', 'Nama Lengkap', 'Email', 'Nomor Telepon', 'Tanggal Masuk', 'Tanggal Lahir', 'Jenis Kelamin', 'Status Karyawan', 'Status Perkawinan', 'Group Code', 'Status'];
    $row = fn (string $simId, string $email): array => [$client->code, $simId, 'Karyawan '.$simId, $email, '081234567890', '2026-09-01', '1995-01-01', 'male', 'permanent', 'single', '', 'active'];
    $file = buildMasterImportFile($headings, [
        $row('SIM-KOSONG-1', ''),
        $row('SIM-KOSONG-2', ''),
        $row('SIM-FORMAT', 'bukan-email'),
        $row('SIM-BARU', 'baru@example.com'),
        $row('SIM-DUPLIKAT', 'BARU@example.com'),
        $row('SIM-TERPAKAI', 'terpakai@example.com'),
    ], 'employee-email-import');

    $response = $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()])->post(route('employees.import'), ['file' => $file]);

    $response->assertStatus(207);
    expect(collect($response->json('failures'))->pluck('row')->all())->toBe([4, 6, 7]);

    $employees = Employee::query()->withoutGlobalScopes()->with('user')->where('client_id', $client->getKey())->orderBy('id')->get();
    expect($employees->pluck('email', 'sim_id')->all())->toBe(['SIM-KOSONG-1' => null, 'SIM-KOSONG-2' => null, 'SIM-BARU' => 'baru@example.com'])
        ->and($employees->map(fn (Employee $employee): ?string => $employee->user->username)->all())->toBe($employees->pluck('employee_no')->all())
        ->and($employees[0]->user->email)->toBeNull();
});
