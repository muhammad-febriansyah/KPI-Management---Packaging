<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class WorkReportQuery
{
    /**
     * One row per employee assigned to a realization. Output and prices are the employee's
     * equal share of the realization; a shift ending past midnight counts into the next day.
     */
    public function build(int $clientId, ?string $dateFrom = null, ?string $dateTo = null, ?int $employeeUserId = null, bool $ordered = true): Builder
    {
        $employeeCounts = DB::table('realization_employees')
            ->select(['work_realization_id', DB::raw('COUNT(*) AS employee_count')])
            ->where('client_id', $clientId)
            ->groupBy('work_realization_id');

        $query = DB::table('work_realizations as realization')
            ->join('realization_employees as assignment', function ($join): void {
                $join->on('assignment.work_realization_id', '=', 'realization.id')
                    ->on('assignment.client_id', '=', 'realization.client_id');
            })
            ->joinSub($employeeCounts, 'employee_counts', 'employee_counts.work_realization_id', '=', 'realization.id')
            ->join('employees', 'employees.id', '=', 'assignment.employee_id')
            ->join('shifts', 'shifts.id', '=', 'realization.shift_id')
            ->join('products', function ($join): void {
                $join->on('products.id', '=', 'realization.product_id')
                    ->on('products.client_id', '=', 'realization.client_id');
            })
            ->where('realization.client_id', $clientId)
            ->select([
                'assignment.id as assignment_id',
                'realization.id as realization_id',
                'realization.work_date',
                'employees.employee_no',
                DB::raw('COALESCE(employees.sim_id, employees.employee_no) AS sim_id'),
                'employees.full_name',
                'shifts.name as shift_name',
                'realization.sku_snapshot',
                'realization.product_name_snapshot as product_name',
                DB::raw('MOD(TIME_TO_SEC(realization.end_time) - TIME_TO_SEC(realization.start_time) + 86400, 86400) DIV 60 AS duration_minutes'),
                'realization.total_output as qty_total',
                DB::raw('realization.total_output / employee_counts.employee_count AS qty'),
                DB::raw('realization.total_output * products.po_price / employee_counts.employee_count AS po_amount'),
                DB::raw('realization.total_output * assignment.rate_per_unit_snapshot / employee_counts.employee_count AS employee_amount'),
                DB::raw("COALESCE(realization.report, '') AS description"),
            ]);

        if ($dateFrom !== null) {
            $query->where('realization.work_date', '>=', $dateFrom);
        }

        if ($dateTo !== null) {
            $query->where('realization.work_date', '<=', $dateTo);
        }

        if ($employeeUserId !== null) {
            $query->where('employees.user_id', $employeeUserId);
        }

        // A DataTable adds the column the user clicked, so it asks for the unordered query.
        return $ordered
            ? $query->orderByDesc('realization.work_date')->orderByDesc('realization.id')->orderBy('assignment.id')
            : $query;
    }
}
