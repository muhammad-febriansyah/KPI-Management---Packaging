<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class InvoiceReportQuery
{
    private const GROUP_COLUMNS = [
        'realization.client_id',
        'realization.work_date',
        'realization.sku_snapshot',
        'cost_centers.name',
        'shifts.name',
    ];

    /**
     * Realizations of the given clients grouped by client, work date, SKU, cost center, and
     * shift, priced at the product's master PO price. Super admins pass every client they can
     * reach, so a realization recorded under another client still shows up; the client id in
     * the grouping keeps two clients' rows apart.
     *
     * @param  array<int, int>  $clientIds
     */
    public function build(array $clientIds, ?string $periodFrom = null, ?string $periodTo = null, bool $ordered = true): Builder
    {
        $query = $this->filtered($clientIds, $periodFrom, $periodTo)
            ->leftJoinSub($this->employeeCounts($clientIds, $periodFrom, $periodTo), 'employee_counts', function (JoinClause $join): void {
                $join->on('employee_counts.client_id', '=', 'realization.client_id')
                    ->on('employee_counts.work_date', '<=>', 'realization.work_date')
                    ->on('employee_counts.sku', '<=>', 'realization.sku_snapshot')
                    ->on('employee_counts.cost_center', '<=>', 'cost_centers.name')
                    ->on('employee_counts.shift', '<=>', 'shifts.name');
            })
            ->select([
                'realization.client_id',
                'realization.work_date',
                'realization.sku_snapshot AS sku',
                'cost_centers.name AS cost_center',
                'shifts.name AS shift',
                DB::raw('MAX(realization.unit_name_snapshot) AS unit'),
                DB::raw('SUM(COALESCE(realization.total_output, 0)) AS qty'),
                DB::raw('MAX(COALESCE(products.po_price, 0)) AS po_price'),
                DB::raw('MAX(COALESCE(employee_counts.employee_count, 0)) AS employee_count'),
            ])
            ->groupBy(self::GROUP_COLUMNS);

        // A DataTable adds the column the user clicked, so it asks for the unordered query.
        return $ordered
            ? $query->orderByDesc('realization.work_date')->orderBy('sku')->orderBy('cost_center')->orderBy('shift')
            : $query;
    }

    /**
     * Headcount per report row: someone assigned to several realizations of the same row counts
     * once. Counted apart from the output, which joining the assignments would multiply.
     *
     * @param  array<int, int>  $clientIds
     */
    private function employeeCounts(array $clientIds, ?string $periodFrom, ?string $periodTo): Builder
    {
        return $this->filtered($clientIds, $periodFrom, $periodTo)
            ->join('realization_employees as assignment', function (JoinClause $join): void {
                $join->on('assignment.work_realization_id', '=', 'realization.id')
                    ->on('assignment.client_id', '=', 'realization.client_id');
            })
            ->select([
                'realization.client_id',
                'realization.work_date',
                'realization.sku_snapshot AS sku',
                'cost_centers.name AS cost_center',
                'shifts.name AS shift',
                DB::raw('COUNT(DISTINCT assignment.employee_id) AS employee_count'),
            ])
            ->groupBy(self::GROUP_COLUMNS);
    }

    /** @param array<int, int> $clientIds */
    private function filtered(array $clientIds, ?string $periodFrom, ?string $periodTo): Builder
    {
        $query = DB::table('work_realizations as realization')
            ->join('products', function (JoinClause $join): void {
                $join->on('products.id', '=', 'realization.product_id')
                    ->on('products.client_id', '=', 'realization.client_id');
            })
            ->leftJoin('cost_centers', function (JoinClause $join): void {
                $join->on('cost_centers.id', '=', DB::raw('COALESCE(realization.cost_center_id, products.cost_center_id)'))
                    ->on('cost_centers.client_id', '=', 'realization.client_id');
            })
            ->leftJoin('shifts', 'shifts.id', '=', 'realization.shift_id')
            ->whereIn('realization.client_id', $clientIds);

        if ($periodFrom !== null) {
            $query->where('realization.work_date', '>=', Carbon::createFromFormat('!Y-m', $periodFrom)->startOfMonth()->toDateString());
        }

        if ($periodTo !== null) {
            $query->where('realization.work_date', '<=', Carbon::createFromFormat('!Y-m', $periodTo)->endOfMonth()->toDateString());
        }

        return $query;
    }
}
