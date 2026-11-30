<?php

use App\Exports\DeductionExport;
use App\Exports\DeductionTemplateExport;
use App\Models\Client;
use App\Models\DeductionPeriod;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

function buildDeductionImportFile(array $rows): UploadedFile
{
    $headings = count($rows[0] ?? []) === 15
        ? ['Kode Klien', 'Bulan', 'Minggu', 'No Karyawan', 'Nama Lengkap', 'Potongan Seragam', 'Potongan Perlengkapan Kerja', 'Potongan Uang Makan', 'BPJS Kesehatan', 'BPJS Ketenagakerjaan Persen', 'Tipe DP Gaji', 'Nilai DP Gaji', 'Koreksi Pengurangan', 'Koreksi Penambahan', 'Catatan']
        : ['Bulan', 'Minggu', 'No Karyawan', 'Nama Lengkap', 'Potongan Seragam', 'Potongan Perlengkapan', 'Potongan Uang Makan', 'BPJS Kesehatan', 'BPJS Ketenagakerjaan Persen', 'Tipe DP Gaji', 'Nilai DP Gaji', 'Koreksi Pengurangan', 'Koreksi Penambahan', 'Catatan'];

    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([$headings, ...$rows]);
    $path = tempnam(sys_get_temp_dir(), 'deduction-import').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return new UploadedFile($path, 'import.xlsx', null, null, true);
}

function buildTableDeductionImportFile(array $rows): UploadedFile
{
    $headings = ['Tanggal Input', 'Periode', 'SIM ID', 'Nama Lengkap', 'BPJS Kesehatan', 'BPJS Ketenagakerjaan', 'Koreksi Pengurangan', 'Koreksi Penambahan'];

    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([$headings, ...$rows]);
    $path = tempnam(sys_get_temp_dir(), 'deduction-table-import').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return new UploadedFile($path, 'import-table.xlsx', null, null, true);
}

it('downloads a deduction export file', function () {
    Excel::fake();
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('deductions.export'))
        ->assertOk();

    Excel::matchByRegex();
    Excel::assertDownloaded('/^potongan-gaji-.*\.xlsx$/', fn (DeductionExport $export): bool => true);
});

it('downloads a deduction import template', function () {
    Excel::fake();
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP001', 'full_name' => 'Ananda Julian']);

    $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('deductions.template'))
        ->assertOk();

    Excel::assertDownloaded('template-potongan-gaji.xlsx', function (DeductionTemplateExport $export): bool {
        return $export->headings() === ['Kode Klien', 'Bulan', 'Minggu', 'No Karyawan', 'Nama Lengkap', 'Potongan Seragam', 'Potongan Perlengkapan Kerja', 'Potongan Uang Makan', 'BPJS Kesehatan', 'BPJS Ketenagakerjaan Persen', 'Tipe DP Gaji', 'Nilai DP Gaji', 'Koreksi Pengurangan', 'Koreksi Penambahan', 'Catatan'];
    });
});

it('imports deduction rows for the client code in the template', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $targetClient = Client::factory()->create();
    $employee = Employee::factory()->create([
        'client_id' => $targetClient->getKey(),
        'employee_no' => 'EMPTAR001',
        'full_name' => 'Karyawan Target',
    ]);

    $file = buildDeductionImportFile([
        [$targetClient->code, '2026-09', 1, 'EMPTAR001', 'Karyawan Target', 50000, 25000, 10000, 30000, 2, '', 0, 0, 0, 'Import client target'],
    ]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('deductions.import'), ['file' => $file]);

    $response->assertOk()->assertJson(['message' => '1 baris potongan gaji berhasil diimpor.']);
    $periodId = DB::table('deduction_periods')->where('client_id', $targetClient->getKey())->value('id');
    $this->assertDatabaseHas('employee_deductions', [
        'client_id' => $targetClient->getKey(),
        'deduction_period_id' => $periodId,
        'employee_id' => $employee->getKey(),
        'uniform_amount' => 50000,
        'equipment_amount' => 25000,
        'meal_amount' => 10000,
        'bpjs_health_amount' => 30000,
    ]);
});

it('imports deduction rows using the visible table format', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create([
        'client_id' => $client->getKey(),
        'employee_no' => 'EMP001',
        'sim_id' => 'SIM-EMP001',
        'full_name' => 'Ananda Julian',
    ]);

    $file = buildTableDeductionImportFile([
        ['21/09/2026', 'September 2026 (Minggu 1)', 'SIM-EMP001', 'Ananda Julian', 'Rp 30.000', '2%', 'Rp 25.000', 'Rp 0'],
    ]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('deductions.import'), ['file' => $file]);

    $response->assertOk()->assertJson(['message' => '1 baris potongan gaji berhasil diimpor.']);

    $period = DeductionPeriod::query()->where('client_id', $client->getKey())->where('week_no', 1)->firstOrFail();
    expect($period->month->format('Y-m'))->toBe('2026-09');

    $this->assertDatabaseHas('employee_deductions', [
        'deduction_period_id' => $period->getKey(),
        'employee_id' => $employee->getKey(),
        'bpjs_health_amount' => 30000,
        'bpjs_employment_percent' => 2,
        'correction_minus' => 25000,
    ]);
});

it('imports deduction rows and creates the period and employee deduction', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP001', 'full_name' => 'Ananda Julian']);

    $file = buildDeductionImportFile([
        ['2026-08', 2, 'EMP001', 'Ananda Julian', 50000, 25000, 10000, 1, 2, 'fixed', 100000, 0, 0, 'Catatan uji'],
    ]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('deductions.import'), ['file' => $file]);

    $response->assertOk()->assertJson(['message' => '1 baris potongan gaji berhasil diimpor.']);

    $period = DeductionPeriod::query()->where('client_id', $client->getKey())->where('week_no', 2)->firstOrFail();
    expect($period->month->format('Y-m'))->toBe('2026-08');

    $this->assertDatabaseHas('employee_deductions', [
        'deduction_period_id' => $period->getKey(),
        'employee_id' => $employee->getKey(),
        'uniform_amount' => 50000,
        'salary_advance_type' => 'fixed',
        'notes' => 'Catatan uji',
    ]);
});

it('rejects deduction import rows beyond week two', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP001', 'full_name' => 'Ananda Julian']);

    $file = buildDeductionImportFile([
        ['2026-08', 3, 'EMP001', 'Ananda Julian', 0, 0, 0, 0, 0, '', 0, 0, 0, ''],
    ]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('deductions.import'), ['file' => $file]);

    $response->assertStatus(422)
        ->assertJsonPath('failures.0.row', 2);
    expect(DeductionPeriod::query()->where('client_id', $client->getKey())->exists())->toBeFalse();
});

it('reports per-row failures for unknown employees without failing the whole import', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP001', 'full_name' => 'Ananda Julian']);

    $file = buildDeductionImportFile([
        ['2026-08', '', 'EMP001', 'Ananda Julian', 0, 0, 0, 0, 0, '', 0, 0, 0, ''],
        ['2026-08', '', 'EMP999', 'Karyawan Tidak Ada', 0, 0, 0, 0, 0, '', 0, 0, 0, ''],
    ]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('deductions.import'), ['file' => $file]);

    $response->assertStatus(207);
    $response->assertJsonPath('failures.0.row', 3);
    expect(EmployeeDeduction::query()->where('employee_id', $employee->getKey())->exists())->toBeTrue();
    expect(EmployeeDeduction::query()->count())->toBe(1);
});

it('names the period and employee ID when an imported deduction already exists', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP001', 'full_name' => 'Ananda Julian']);
    $import = fn () => $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('deductions.import'), ['file' => buildDeductionImportFile([
            ['2026-08', 2, 'EMP001', 'Ananda Julian', 50000, 0, 0, 0, 0, '', 0, 0, 0, ''],
        ])]);

    $import()->assertOk();
    $import()->assertUnprocessable()
        ->assertJsonPath('failures.0.errors.0', 'Karyawan sudah memiliki potongan pada kombinasi periode bulan, minggu, dan ID karyawan tersebut.');

    expect(EmployeeDeduction::query()->count())->toBe(1);
});

it('reads the BPJS Kesehatan amount of an imported row', function (mixed $value, int $expected) {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP001', 'full_name' => 'Ananda Julian']);

    $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('deductions.import'), ['file' => buildDeductionImportFile([
            ['2026-08', 2, 'EMP001', 'Ananda Julian', 0, 0, 0, $value, 2, '', 0, 0, 0, ''],
        ])])
        ->assertOk();

    expect(EmployeeDeduction::query()->firstOrFail()->bpjs_health_amount)->toBe($expected);
})->with([
    'number' => [25000, 25000],
    'dotted thousands' => ['Rp 25.000', 25000],
    'millions' => ['1.250.000', 1250000],
    'blank' => [null, 0],
]);

it('rejects a BPJS Kesehatan percentage in an imported row', function (mixed $value) {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP001', 'full_name' => 'Ananda Julian']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('deductions.import'), ['file' => buildDeductionImportFile([
            ['2026-08', 2, 'EMP001', 'Ananda Julian', 0, 0, 0, $value, 2, '', 0, 0, 0, ''],
        ])]);

    $response->assertUnprocessable()
        ->assertJsonPath('failures.0.errors.0', 'BPJS Kesehatan harus berupa nominal rupiah bulat, bukan persen.');
    expect(EmployeeDeduction::query()->count())->toBe(0);
})->with(['percent text' => '1%', 'percent-formatted cell' => 0.01, 'decimal rate' => 1.5]);

it('refuses an old template that still carries a BPJS Kesehatan percentage', function (mixed $value, bool $accepted) {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP001', 'full_name' => 'Ananda Julian']);
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['Bulan', 'Minggu', 'No Karyawan', 'Nama Lengkap', 'BPJS Kesehatan Persen'],
        ['2026-08', 2, 'EMP001', 'Ananda Julian', $value],
    ], null, 'A1', true);
    $path = tempnam(sys_get_temp_dir(), 'deduction-old-template').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('deductions.import'), ['file' => new UploadedFile($path, 'import.xlsx', null, null, true)]);

    $accepted
        ? $response->assertOk()
        : $response->assertUnprocessable()->assertJsonPath('failures.0.errors.0', 'Kolom "BPJS Kesehatan Persen" sudah diganti menjadi "BPJS Kesehatan" dalam nominal rupiah. Gunakan template terbaru.');
    expect(EmployeeDeduction::query()->count())->toBe($accepted ? 1 : 0);
})->with(['with a rate' => [1, false], 'with percent text' => ['1%', false], 'zero' => [0, true], 'blank' => [null, true]]);

it('exports the BPJS Kesehatan amount', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey()]);
    $period = DeductionPeriod::query()->create(['client_id' => $client->getKey(), 'month' => '2026-08-01', 'week_no' => 1, 'status' => 'draft', 'created_by' => $user->getKey()]);
    $period->deductions()->create(['client_id' => $client->getKey(), 'employee_id' => $employee->getKey(), 'bpjs_health_amount' => 30000]);

    $export = new DeductionExport($client->getKey());
    $row = array_combine($export->headings(), $export->map($export->query()->firstOrFail()));

    expect($row['BPJS Kesehatan'])->toBe(30000)
        ->and($row)->not->toHaveKey('BPJS Kesehatan Persen');
});

/**
 * Builds a template file whose value is a text cell, the way Excel stores "25.000" typed as text.
 *
 * @param  array<string, string>  $values
 */
function buildTextCellDeductionFile(string $clientCode, string $employeeNo, array $values): UploadedFile
{
    $headings = (new DeductionTemplateExport(null, null))->headings();
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray([$headings]);
    foreach (['Kode Klien' => $clientCode, 'Bulan' => '2026-08', 'No Karyawan' => $employeeNo, ...$values] as $heading => $value) {
        $sheet->setCellValueExplicit([array_search($heading, $headings, true) + 1, 2], $value, DataType::TYPE_STRING);
    }
    $path = tempnam(sys_get_temp_dir(), 'deduction-text').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return new UploadedFile($path, 'import.xlsx', null, null, true);
}

it('reads rupiah typed as text in every amount column', function (string $heading, string $column, string $typed) {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP001']);
    $values = [$heading => $typed] + ($heading === 'Nilai DP Gaji' ? ['Tipe DP Gaji' => 'fixed'] : []);

    $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()])
        ->post(route('deductions.import'), ['file' => buildTextCellDeductionFile($client->code, 'EMP001', $values)])
        ->assertOk();

    expect((int) EmployeeDeduction::query()->firstOrFail()->{$column})->toBe(25000);
})->with([
    'seragam' => ['Potongan Seragam', 'uniform_amount'],
    'perlengkapan' => ['Potongan Perlengkapan Kerja', 'equipment_amount'],
    'uang makan' => ['Potongan Uang Makan', 'meal_amount'],
    'bpjs kesehatan' => ['BPJS Kesehatan', 'bpjs_health_amount'],
    'dp gaji' => ['Nilai DP Gaji', 'salary_advance_value'],
    'koreksi pengurangan' => ['Koreksi Pengurangan', 'correction_minus'],
    'koreksi penambahan' => ['Koreksi Penambahan', 'correction_plus'],
])->with(['25000', '25.000', 'Rp 25.000', 'Rp25.000,00']);

it('reads percentages typed as text', function (string $typed, float $expected) {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP001']);

    $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()])
        ->post(route('deductions.import'), ['file' => buildTextCellDeductionFile($client->code, 'EMP001', ['BPJS Ketenagakerjaan Persen' => $typed, 'Tipe DP Gaji' => 'percentage', 'Nilai DP Gaji' => $typed])])
        ->assertOk();

    $deduction = EmployeeDeduction::query()->firstOrFail();
    expect((float) $deduction->bpjs_employment_percent)->toBe($expected)
        ->and((float) $deduction->salary_advance_value)->toBe($expected);
})->with([['2', 2.0], ['2%', 2.0], ['2,5 %', 2.5], ['10.5%', 10.5]]);

it('rejects amounts and percentages it cannot read instead of guessing', function (array $values) {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP001']);

    $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()])
        ->post(route('deductions.import'), ['file' => buildTextCellDeductionFile($client->code, 'EMP001', $values)])
        ->assertUnprocessable();

    expect(EmployeeDeduction::query()->count())->toBe(0);
})->with([
    'words' => [['Potongan Seragam' => 'dua puluh lima ribu']],
    'comma as thousands separator' => [['Potongan Seragam' => '25,000']],
    'dot as decimal point' => [['Potongan Seragam' => '25000.5']],
    'mixed separators' => [['Koreksi Penambahan' => '25.00.000']],
    'negative' => [['Potongan Uang Makan' => '-25000']],
    'percentage as amount' => [['Potongan Seragam' => '2%']],
    'unreadable percentage' => [['BPJS Ketenagakerjaan Persen' => 'dua']],
    'salary advance above 100 percent' => [['Tipe DP Gaji' => 'percentage', 'Nilai DP Gaji' => '150']],
]);
