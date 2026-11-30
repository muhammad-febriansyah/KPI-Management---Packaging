<?php

use App\Models\Client;
use App\Models\Employee;
use App\Models\User;
use App\Services\PayrollReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function recordGross(Employee $employee, User $user, string $workDate, int $gross): void
{
    $realizationId = DB::table('work_realizations')->insertGetId([
        'client_id' => $employee->client_id, 'work_date' => $workDate, 'created_by' => $user->getKey(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('realization_employees')->insert([
        'client_id' => $employee->client_id, 'work_realization_id' => $realizationId, 'employee_id' => $employee->getKey(),
        'rate_category_snapshot' => 'baru', 'rate_per_unit_snapshot' => 0, 'gross_amount' => $gross, 'created_at' => now(),
    ]);
}

function recordPercentage(Employee $employee, User $user, string $month, int $week, float $percent): int
{
    DB::table('deduction_periods')->insertOrIgnore([
        'client_id' => $employee->client_id, 'month' => $month, 'week_no' => $week, 'status' => 'draft', 'created_by' => $user->getKey(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $periodId = DB::table('deduction_periods')->where(['client_id' => $employee->client_id, 'month' => $month, 'week_no' => $week])->value('id');

    return DB::table('employee_deductions')->insertGetId([
        'client_id' => $employee->client_id, 'deduction_period_id' => $periodId, 'employee_id' => $employee->getKey(), 'bpjs_health_percent' => $percent, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Runs only the data conversion, because the schema change would end the test's transaction. */
function convertBpjsHealthPercentages(): void
{
    $migration = require database_path('migrations/2026_11_30_102021_add_bpjs_health_amount_to_employee_deductions_table.php');
    (fn () => $this->convertPercentages())->call($migration);
}

it('keeps the monthly payroll unchanged when percentages become amounts', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $employee = Employee::factory()->create(['client_id' => $client->getKey()]);
    recordGross($employee, $user, '2026-08-01', 300000);
    recordGross($employee, $user, '2026-08-31', 200000);
    recordGross($employee, $user, '2026-09-10', 700000);
    $weekOne = recordPercentage($employee, $user, '2026-08-01', 1, 1);
    $weekTwo = recordPercentage($employee, $user, '2026-08-01', 2, 1.5);
    $september = recordPercentage($employee, $user, '2026-09-01', 1, 1);

    convertBpjsHealthPercentages();

    $payroll = fn (string $from, string $to): object => (new PayrollReportBuilder)->forClient($client->getKey(), $from, $to)->firstOrFail();
    expect(DB::table('employee_deductions')->orderBy('id')->pluck('bpjs_health_amount', 'id')->all())->toBe([$weekOne => 0, $weekTwo => 7500, $september => 7000])
        ->and(PayrollReportBuilder::bpjsHealth($payroll('2026-08-01', '2026-08-31')))->toBe(7500)
        ->and(PayrollReportBuilder::bpjsHealth($payroll('2026-09-01', '2026-09-30')))->toBe(7000)
        ->and((float) DB::table('employee_deductions')->where('id', $weekTwo)->value('bpjs_health_percent'))->toBe(1.5);
});

it('leaves the amount at zero without a percentage or without pay', function () {
    $user = User::factory()->superAdmin()->create();
    $client = Client::factory()->create();
    $paid = Employee::factory()->create(['client_id' => $client->getKey()]);
    $unpaid = Employee::factory()->create(['client_id' => $client->getKey()]);
    recordGross($paid, $user, '2026-08-10', 500000);
    recordPercentage($paid, $user, '2026-08-01', 1, 0);
    recordPercentage($unpaid, $user, '2026-08-01', 1, 2);

    convertBpjsHealthPercentages();

    expect(DB::table('employee_deductions')->sum('bpjs_health_amount'))->toEqual(0);
});
