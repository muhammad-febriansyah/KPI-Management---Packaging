<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * BPJS Kesehatan becomes a rupiah amount. Percentages already recorded are converted to what
     * the monthly payroll deducted for them, and bpjs_health_percent stays behind unused so the
     * original rates are not lost.
     */
    public function up(): void
    {
        Schema::table('employee_deductions', function (Blueprint $table): void {
            $table->unsignedBigInteger('bpjs_health_amount')->default(0)->after('meal_amount');
        });

        DB::transaction(fn () => $this->convertPercentages());
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employee_deductions', function (Blueprint $table): void {
            $table->dropColumn('bpjs_health_amount');
        });
    }

    /**
     * Payroll charged an employee's highest rate once per month on that month's gross salary,
     * however many deduction rows (weeks) the month had, while amounts are added up. The whole
     * month therefore goes on the row carrying the highest rate and the others stay at zero.
     */
    private function convertPercentages(): void
    {
        $deductions = DB::table('employee_deductions as deduction')
            ->join('deduction_periods as period', 'period.id', '=', 'deduction.deduction_period_id')
            ->where('deduction.bpjs_health_percent', '>', 0)
            ->orderByDesc('deduction.bpjs_health_percent')
            ->orderBy('deduction.id')
            ->get(['deduction.id', 'deduction.client_id', 'deduction.employee_id', 'deduction.bpjs_health_percent', 'period.month'])
            ->unique(fn (object $row): string => $row->client_id.'|'.$row->employee_id.'|'.substr($row->month, 0, 7));

        foreach ($deductions as $deduction) {
            $month = substr($deduction->month, 0, 7);
            $gross = DB::table('realization_employees as assignment')
                ->join('work_realizations as realization', 'realization.id', '=', 'assignment.work_realization_id')
                ->where('assignment.employee_id', $deduction->employee_id)
                ->whereBetween('realization.work_date', [$month.'-01', date('Y-m-t', strtotime($month.'-01'))])
                ->sum('assignment.gross_amount');

            DB::table('employee_deductions')->where('id', $deduction->id)->update([
                'bpjs_health_amount' => (int) round(((float) $gross * (float) $deduction->bpjs_health_percent) / 100),
            ]);
        }
    }
};
