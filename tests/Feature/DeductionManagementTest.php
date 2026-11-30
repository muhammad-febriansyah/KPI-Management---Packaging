<?php

use App\Models\Client;
use App\Models\DeductionPeriod;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeEmployeeDeduction(Client $client, User $user, array $overrides = []): EmployeeDeduction
{
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMP001', 'sim_id' => 'PEG1234', 'full_name' => 'Ananda Julian']);
    $period = DeductionPeriod::query()->create(['client_id' => $client->getKey(), 'month' => '2026-08-01', 'week_no' => 2, 'status' => 'draft', 'created_by' => $user->getKey()]);

    return $period->deductions()->create([...['client_id' => $client->getKey(), 'employee_id' => $employee->getKey(), 'uniform_amount' => 50000, 'bpjs_health_amount' => 30000, 'bpjs_employment_percent' => 2], ...$overrides]);
}

it('renders the deduction create page for the current client', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    Employee::factory()->create(['client_id' => $client->getKey(), 'status' => 'active']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('deductions.create'));

    $response->assertOk();
    $response->assertSee('Tambah Potongan Gaji');
    $response->assertSee('data-deduction-create-form', false);
    $response->assertSee('name="client_id"', false);
    $response->assertSee('data-deduction-client', false);
    $response->assertSee('data-deduction-employee-count', false);
    $response->assertSee('type="month" name="month"', false);
    $response->assertSee(route('deductions.store'), false);
});

it('only offers deduction weeks one and two', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('deductions.create'));

    $response->assertOk()
        ->assertSee('Minggu 1')
        ->assertSee('Minggu 2')
        ->assertDontSee('Minggu 3')
        ->assertDontSee('Minggu 4')
        ->assertDontSee('Minggu 5');
});

it('rejects deduction weeks beyond week two', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'status' => 'active']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('deductions.store'), [
            'month' => '2026-09',
            'week_no' => '3',
            'employee_ids' => [$employee->getKey()],
        ]);

    $response->assertSessionHasErrors('week_no');
    expect(DeductionPeriod::query()->where('client_id', $client->getKey())->exists())->toBeFalse();
});

it('stores deductions from the create page and redirects to the index', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'status' => 'active']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('deductions.store'), [
            'month' => '2026-09',
            'week_no' => '2',
            'uniform_amount' => '50000',
            'employee_ids' => [$employee->getKey()],
        ]);

    $response->assertRedirect(route('deductions.index'));
    $this->assertDatabaseHas('deduction_periods', ['client_id' => $client->getKey(), 'month' => '2026-09-01 00:00:00', 'week_no' => 2]);
    $this->assertDatabaseHas('employee_deductions', ['client_id' => $client->getKey(), 'employee_id' => $employee->getKey(), 'uniform_amount' => 50000]);
});

it('rejects a duplicate deduction period before inserting', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'status' => 'active']);
    $period = DeductionPeriod::query()->create([
        'client_id' => $client->getKey(),
        'month' => '2026-09-01',
        'week_no' => null,
        'status' => 'locked',
        'created_by' => $user->getKey(),
    ]);
    $period->deductions()->create(['client_id' => $client->getKey(), 'employee_id' => $employee->getKey()]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('deductions.store'), ['month' => '2026-09', 'employee_ids' => [$employee->getKey()]]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['employee_ids' => 'Karyawan terpilih sudah memiliki potongan pada kombinasi periode bulan, minggu, dan ID karyawan tersebut.']);
    expect(DeductionPeriod::query()->where('client_id', $client->getKey())->count())->toBe(1)
        ->and(EmployeeDeduction::query()->where('employee_id', $employee->getKey())->count())->toBe(1);
});

it('allows different employees in the same deduction period', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employees = Employee::factory()->count(2)->create(['client_id' => $client->getKey(), 'status' => 'active']);

    foreach ($employees as $employee) {
        $response = $this->actingAs($user)
            ->withSession(['current_client_id' => $client->getKey()])
            ->postJson(route('deductions.store'), [
                'client_id' => $client->getKey(),
                'month' => '2026-09',
                'week_no' => 1,
                'employee_ids' => [$employee->getKey()],
            ]);

        $response->assertCreated();
    }

    expect(DeductionPeriod::query()->where('client_id', $client->getKey())->count())->toBe(1)
        ->and(EmployeeDeduction::query()->where('client_id', $client->getKey())->count())->toBe(2);
});

it('returns employees only for the selected client', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $otherClient = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'employee_no' => 'EMPCUR001', 'status' => 'active']);
    $otherEmployee = Employee::factory()->create(['client_id' => $otherClient->getKey(), 'employee_no' => 'EMPTAR001', 'status' => 'active']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('deductions.employee-options', ['client_id' => $otherClient->getKey()]));

    $response->assertOk()->assertJsonCount(1, 'results')->assertJsonPath('results.0.id', $otherEmployee->getKey());
    expect($response->json('results'))->not->toContain(['id' => $employee->getKey(), 'text' => "{$employee->employee_no} — {$employee->full_name}"]);
});

it('limits salary advance percentages to 100', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'status' => 'active']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->post(route('deductions.store'), [
            'month' => '2026-09',
            'salary_advance_type' => 'percentage',
            'salary_advance_value' => 100.001,
            'employee_ids' => [$employee->getKey()],
        ]);

    $response->assertSessionHasErrors('salary_advance_value');
});

it('lists employee deduction rows per employee for the current client', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    makeEmployeeDeduction($client, $user);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('deductions.index').'?draw=1&start=0&length=10');

    $response->assertOk();
    $response->assertJsonPath('data.0.client_code', $client->code);
    $response->assertJsonPath('data.0.bulan', '2026-08');
    $response->assertJsonPath('data.0.minggu', 2);
    $response->assertJsonPath('data.0.no_karyawan', 'EMP001');
    $response->assertJsonPath('data.0.sim_id', 'PEG1234');
    $response->assertJsonPath('data.0.full_name', 'Ananda Julian');
    $response->assertJsonPath('data.0.uniform_amount', 50000);
    $response->assertJsonPath('data.0.periode', 'Agustus 2026 (Minggu 2)');
    $response->assertJsonPath('data.0.bpjs_health', 30000);
});

it('keeps decimals in the BPJS Ketenagakerjaan percentage only when the rate actually has one', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    makeEmployeeDeduction($client, $user, ['bpjs_employment_percent' => 1.5]);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('deductions.index').'?draw=1&start=0&length=10');

    $response->assertOk();
    $response->assertJsonPath('data.0.bpjs_employment', '1.5%');
});

it('updates a single employee deduction row', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $deduction = makeEmployeeDeduction($client, $user);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->putJson(route('deductions.update', $deduction), [
            'uniform_amount' => 75000,
            'correction_plus' => 10000,
        ]);

    $response->assertOk();
    $this->assertDatabaseHas('employee_deductions', ['id' => $deduction->getKey(), 'uniform_amount' => 75000, 'correction_plus' => 10000]);
});

it('deletes a single employee deduction row', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $deduction = makeEmployeeDeduction($client, $user);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->deleteJson(route('deductions.destroy', $deduction));

    $response->assertOk();
    $this->assertDatabaseMissing('employee_deductions', ['id' => $deduction->getKey()]);
});

it('prevents updating a deduction row belonging to another client', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $otherClient = Client::factory()->create();
    $deduction = makeEmployeeDeduction($otherClient, $user);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->putJson(route('deductions.update', $deduction), ['uniform_amount' => 1000]);

    $response->assertNotFound();
});

it('stores and updates BPJS Kesehatan as a rupiah amount', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey(), 'status' => 'active']);
    $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()]);

    $this->postJson(route('deductions.store'), ['month' => '2026-09', 'bpjs_health_amount' => '35000', 'employee_ids' => [$employee->getKey()]])
        ->assertCreated();
    $deduction = EmployeeDeduction::query()->firstOrFail();
    expect($deduction->bpjs_health_amount)->toBe(35000);

    $this->putJson(route('deductions.update', $deduction), ['bpjs_health_amount' => '40000'])->assertOk();
    expect($deduction->fresh()->bpjs_health_amount)->toBe(40000);

    $this->putJson(route('deductions.update', $deduction), ['bpjs_health_amount' => '-1'])->assertInvalid(['bpjs_health_amount']);
});

it('renders BPJS Kesehatan as a rupiah field on the deduction forms', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $deduction = makeEmployeeDeduction($client, $user);
    $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()]);

    $this->get(route('deductions.create'))->assertOk()
        ->assertSee('name="bpjs_health_amount" data-rupiah-raw', false)
        ->assertDontSee('BPJS Kesehatan (%)');
    $this->get(route('deductions.edit', $deduction))->assertOk()
        ->assertSee('name="bpjs_health_amount" data-rupiah-raw value="30000"', false)
        ->assertDontSee('BPJS Kesehatan (%)')
        ->assertSee('BPJS Ketenagakerjaan (%)');
});

it('lets a super admin open, save, and delete a listed deduction of another client', function () {
    $user = User::factory()->superAdmin()->create();
    $sessionClient = Client::factory()->create();
    $client = Client::factory()->create();
    $deduction = makeEmployeeDeduction($client, $user);
    $this->actingAs($user)->withSession(['current_client_id' => $sessionClient->getKey()]);

    $row = $this->getJson(route('deductions.index').'?draw=1&start=0&length=10')->assertOk()->json('data.0');
    expect($row['client_code'])->toBe($client->code);
    preg_match('/href="([^"]+)"/', $row['action'], $edit);
    preg_match('/action="([^"]+)"/', $row['action'], $destroy);

    $html = $this->get($edit[1])->assertOk()->getContent();
    preg_match('/data-deduction-edit-wizard[^>]* action="([^"]+)"/', $html, $update);
    $this->putJson(html_entity_decode($update[1]), ['bpjs_health_amount' => 45000])->assertOk();
    expect($deduction->fresh()->bpjs_health_amount)->toBe(45000);
    $this->deleteJson($destroy[1])->assertOk();
    $this->assertDatabaseMissing('employee_deductions', ['id' => $deduction->getKey()]);
});

it('rejects a deduction without any employee instead of creating an empty period', function (array $payload) {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();

    $this->actingAs($user)->withSession(['current_client_id' => $client->getKey()])
        ->postJson(route('deductions.store'), ['month' => '2026-09', 'uniform_amount' => 1000] + $payload)
        ->assertJsonValidationErrors(['employee_ids' => 'Pilih minimal satu karyawan pada tab Karyawan.']);

    expect(DeductionPeriod::query()->count())->toBe(0);
})->with(['missing' => [[]], 'empty' => [['employee_ids' => []]]]);
