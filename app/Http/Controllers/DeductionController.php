<?php

namespace App\Http\Controllers;

use App\Exports\DeductionExport;
use App\Exports\DeductionTemplateExport;
use App\Http\Requests\StoreDeductionPeriodRequest;
use App\Http\Requests\UpdateEmployeeDeductionRequest;
use App\Imports\DeductionImport;
use App\Models\DeductionPeriod;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Services\CurrentClientService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Yajra\DataTables\Facades\DataTables;

class DeductionController extends Controller
{
    public function index(Request $request, CurrentClientService $client): View|JsonResponse
    {
        abort_unless($request->user()->canAccessMenu('deductions', $client->get()), 403);
        $query = $client->scopeVisibleTo(
            EmployeeDeduction::query(),
            $request->user(),
            $request->filled('client_id') ? $request->integer('client_id') : null,
        )->with(['client:id,code', 'employee', 'deductionPeriod'])
            ->unless($request->filled('order'), fn ($query) => $query->latest('created_at')->latest('id'));
        if ($request->has('draw') || $request->expectsJson()) {
            return DataTables::eloquent($query)
                ->filterColumn('client_code', fn ($query, string $keyword) => $query->whereRaw('(SELECT clients.code FROM clients WHERE clients.id = employee_deductions.client_id) LIKE ?', ["%{$keyword}%"]))
                ->filterColumn('bulan', fn ($query, string $keyword) => $query->whereRaw("(SELECT DATE_FORMAT(deduction_periods.month, '%Y-%m') FROM deduction_periods WHERE deduction_periods.id = employee_deductions.deduction_period_id) LIKE ?", ["%{$keyword}%"]))
                ->filterColumn('no_karyawan', fn ($query, string $keyword) => $query->whereRaw("(SELECT CONCAT_WS(' ', employees.employee_no, employees.sim_id) FROM employees WHERE employees.id = employee_deductions.employee_id) LIKE ?", ["%{$keyword}%"]))
                ->filterColumn('full_name', fn ($query, string $keyword) => $query->whereRaw('(SELECT employees.full_name FROM employees WHERE employees.id = employee_deductions.employee_id) LIKE ?', ["%{$keyword}%"]))
                ->filterColumn('notes', fn ($query, string $keyword) => $query->whereRaw('employee_deductions.notes LIKE ?', ["%{$keyword}%"]))
                ->orderColumn('client_code', '(SELECT clients.code FROM clients WHERE clients.id = employee_deductions.client_id) $1, employee_deductions.id desc')
                ->orderColumn('bulan', '(SELECT deduction_periods.month FROM deduction_periods WHERE deduction_periods.id = employee_deductions.deduction_period_id) $1, employee_deductions.id desc')
                ->orderColumn('minggu', '(SELECT deduction_periods.week_no FROM deduction_periods WHERE deduction_periods.id = employee_deductions.deduction_period_id) $1, employee_deductions.id desc')
                ->orderColumn('no_karyawan', '(SELECT employees.employee_no FROM employees WHERE employees.id = employee_deductions.employee_id) $1, employee_deductions.id desc')
                ->orderColumn('full_name', '(SELECT employees.full_name FROM employees WHERE employees.id = employee_deductions.employee_id) $1, employee_deductions.id desc')
                ->orderColumn('bpjs_health', 'employee_deductions.bpjs_health_amount $1, employee_deductions.id desc')
                ->orderColumn('bpjs_employment', 'employee_deductions.bpjs_employment_percent $1, employee_deductions.id desc')
                ->orderColumn('uniform_amount', 'employee_deductions.uniform_amount $1, employee_deductions.id desc')
                ->orderColumn('equipment_amount', 'employee_deductions.equipment_amount $1, employee_deductions.id desc')
                ->orderColumn('meal_amount', 'employee_deductions.meal_amount $1, employee_deductions.id desc')
                ->orderColumn('salary_advance_type', 'employee_deductions.salary_advance_type $1, employee_deductions.id desc')
                ->orderColumn('salary_advance_value', 'employee_deductions.salary_advance_value $1, employee_deductions.id desc')
                ->orderColumn('correction_minus', 'employee_deductions.correction_minus $1, employee_deductions.id desc')
                ->orderColumn('correction_plus', 'employee_deductions.correction_plus $1, employee_deductions.id desc')
                ->orderColumn('notes', 'employee_deductions.notes $1, employee_deductions.id desc')
                ->editColumn('created_at', fn (EmployeeDeduction $deduction): string => $deduction->created_at?->format('d/m/Y') ?? '—')
                ->addColumn('client_code', fn (EmployeeDeduction $deduction): string => $deduction->client?->code ?? '—')
                ->addColumn('bulan', fn (EmployeeDeduction $deduction): string => $deduction->deductionPeriod?->month?->format('Y-m') ?? '—')
                ->addColumn('minggu', fn (EmployeeDeduction $deduction): string|int => $deduction->deductionPeriod?->week_no ?? '—')
                ->addColumn('no_karyawan', fn (EmployeeDeduction $deduction): string => $deduction->employee?->employee_no ?? '—')
                ->addColumn('periode', fn (EmployeeDeduction $deduction): string => $this->periodLabel($deduction->deductionPeriod))
                ->addColumn('sim_id', fn (EmployeeDeduction $deduction): string => $deduction->employee?->sim_id ?: ($deduction->employee?->employee_no ?? '—'))
                ->addColumn('full_name', fn (EmployeeDeduction $deduction): string => $deduction->employee?->full_name ?? '—')
                ->addColumn('uniform_amount', fn (EmployeeDeduction $deduction): int => (int) $deduction->uniform_amount)
                ->addColumn('equipment_amount', fn (EmployeeDeduction $deduction): int => (int) $deduction->equipment_amount)
                ->addColumn('meal_amount', fn (EmployeeDeduction $deduction): int => (int) $deduction->meal_amount)
                ->addColumn('bpjs_health', fn (EmployeeDeduction $deduction): int => (int) $deduction->bpjs_health_amount)
                ->addColumn('bpjs_employment', fn (EmployeeDeduction $deduction): string => $this->formatPercent($deduction->bpjs_employment_percent))
                ->addColumn('salary_advance_type', fn (EmployeeDeduction $deduction): string => $this->formatSalaryAdvanceType($deduction->salary_advance_type))
                ->addColumn('salary_advance_value', fn (EmployeeDeduction $deduction): float => (float) $deduction->salary_advance_value)
                ->addColumn('notes', fn (EmployeeDeduction $deduction): string => $deduction->notes ?: '—')
                ->addColumn('action', fn (EmployeeDeduction $deduction): string => '<div class="flex justify-end gap-2"><a href="'.route('deductions.edit', ['deduction' => $deduction, 'client_id' => $deduction->client_id]).'" class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-100"><svg aria-hidden="true" class="size-4 fill-none stroke-current"><use href="/images/heroicons.svg#pencil"></use></svg>Edit</a><form method="POST" action="'.route('deductions.destroy', ['deduction' => $deduction, 'client_id' => $deduction->client_id]).'" data-ajax-delete class="inline"><button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-red-50 px-3 py-2 text-xs font-semibold text-red-700 hover:bg-red-100"><svg aria-hidden="true" class="size-4 fill-none stroke-current"><use href="/images/heroicons.svg#trash"></use></svg>Hapus</button></form></div>')
                ->rawColumns(['action'])
                ->toJson();
        }

        return view('deductions.index', ['currentClient' => $client->get(), 'user' => $request->user(), 'employees' => Employee::query()->where('client_id', $client->id())->where('status', 'active')->orderBy('full_name')->get()]);
    }

    public function create(Request $request, CurrentClientService $client): View
    {
        abort_unless($request->user()->canAccessMenu('deductions', $client->get()), 403);

        return view('deductions.create', [
            'currentClient' => $client->get(),
            'user' => $request->user(),
            'employees' => Employee::query()->where('client_id', $client->id())->where('status', 'active')->orderBy('full_name')->get(),
        ]);
    }

    public function edit(Request $request, EmployeeDeduction $deduction, CurrentClientService $client): View
    {
        abort_unless($deduction->client_id === $client->id(), 404);
        abort_unless($request->user()->canAccessMenu('deductions', $client->get()), 403);
        $deduction->load(['employee', 'deductionPeriod']);

        return view('deductions.edit', [
            'currentClient' => $client->get(),
            'user' => $request->user(),
            'deduction' => $deduction,
        ]);
    }

    public function employeeOptions(Request $request, CurrentClientService $client): JsonResponse
    {
        abort_unless($request->user()->canAccessMenu('deductions', $client->get()), 403);
        $targetClient = $client->availableFor($request->user())->firstWhere('id', $request->integer('client_id'));
        abort_unless($targetClient !== null, 403);
        $search = trim($request->string('q')->toString());

        $employees = $client->runAs($targetClient, fn () => Employee::query()
            ->where('client_id', $targetClient->getKey())
            ->where('status', 'active')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('employee_no', 'like', "%{$search}%")
                ->orWhere('full_name', 'like', "%{$search}%")))
            ->orderBy('full_name')
            ->limit(100)
            ->get(['id', 'employee_no', 'full_name']));

        return response()->json(['results' => $employees->map(fn (Employee $employee): array => [
            'id' => $employee->getKey(),
            'text' => "{$employee->employee_no} — {$employee->full_name}",
        ])]);
    }

    /**
     * "1.00%" is harder to scan than "1%". Keeps decimals only when they matter
     * (e.g. "2.5%"), so whole-number rates read as plain "2%" / "1%".
     */
    private function formatPercent(float|string $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2), '0'), '.').'%';
    }

    private function formatSalaryAdvanceType(?string $type): string
    {
        return match ($type) {
            'fixed' => 'Fixed',
            'percentage' => 'Percentage',
            default => '—',
        };
    }

    private function periodLabel(?DeductionPeriod $period): string
    {
        if (! $period) {
            return '—';
        }

        $label = $period->month?->locale('id')->translatedFormat('F Y') ?? '—';

        return $period->week_no ? "{$label} (Minggu {$period->week_no})" : $label;
    }

    public function store(StoreDeductionPeriodRequest $request, CurrentClientService $client): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->canAccessMenu('deductions', $client->get()), 403);
        $data = $request->validated();
        $targetClient = $client->availableFor($request->user())->firstWhere('id', $data['client_id']);
        abort_unless($targetClient !== null, 403);
        $targetClientId = (int) $data['client_id'];
        $employeeIds = $data['employee_ids'] ?? [];
        unset($data['client_id'], $data['employee_ids']);
        $deductionData = collect($data)->except(['month', 'week_no'])->all();

        $period = $client->runAs($targetClient, fn (): DeductionPeriod => DB::transaction(function () use ($data, $deductionData, $employeeIds, $targetClientId, $request): DeductionPeriod {
            $period = DeductionPeriod::query()->firstOrCreate(
                ['client_id' => $targetClientId, 'month' => $data['month'].'-01', 'week_no' => $data['week_no'] ?? null],
                ['status' => 'draft', 'created_by' => $request->user()->id],
            );
            foreach ($employeeIds as $employeeId) {
                $period->deductions()->create([...$deductionData, 'client_id' => $targetClientId, 'employee_id' => $employeeId]);
            }

            return $period;
        }));

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['message' => 'Potongan gaji berhasil disimpan.', 'id' => $period->id], 201);
        }

        return to_route('deductions.index')->with('status', 'Potongan gaji berhasil disimpan.');
    }

    public function update(UpdateEmployeeDeductionRequest $request, EmployeeDeduction $deduction, CurrentClientService $client): RedirectResponse|JsonResponse
    {
        abort_unless($deduction->client_id === $client->id(), 404);
        abort_unless($request->user()->canAccessMenu('deductions', $client->get()), 403);
        $deduction->update($request->validated());

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['message' => 'Potongan gaji berhasil diperbarui.']);
        }

        return to_route('deductions.index')->with('status', 'Potongan gaji berhasil diperbarui.');
    }

    public function destroy(Request $request, EmployeeDeduction $deduction, CurrentClientService $client): JsonResponse
    {
        abort_unless($deduction->client_id === $client->id(), 404);
        abort_unless($request->user()->canAccessMenu('deductions', $client->get()), 403);
        $deduction->delete();

        return response()->json(['message' => 'Potongan gaji berhasil dihapus.']);
    }

    public function export(Request $request, CurrentClientService $client): BinaryFileResponse
    {
        abort_unless($request->user()->canAccessMenu('deductions', $client->get()), 403);

        return Excel::download(new DeductionExport($client->id()), 'potongan-gaji-'.now()->format('Ymd-His').'.xlsx');
    }

    public function template(Request $request, CurrentClientService $client): BinaryFileResponse
    {
        abort_unless($request->user()->canAccessMenu('deductions', $client->get()), 403);
        $exampleEmployee = Employee::query()->where('client_id', $client->id())->where('status', 'active')->orderBy('full_name')->first();

        return Excel::download(new DeductionTemplateExport($client->get(), $exampleEmployee), 'template-potongan-gaji.xlsx');
    }

    public function import(Request $request, CurrentClientService $client): JsonResponse
    {
        abort_unless($request->user()->canAccessMenu('deductions', $client->get()), 403);
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls']]);

        $import = new DeductionImport($client->id(), $client->availableFor($request->user())->modelKeys(), $request->user()->id);
        Excel::import($import, $request->file('file'));

        if ($import->failures !== []) {
            return response()->json([
                'message' => $import->imported > 0
                    ? "{$import->imported} baris berhasil diimpor, ".count($import->failures).' baris gagal. Perbaiki lalu import ulang baris yang gagal.'
                    : 'Import gagal, tidak ada baris yang berhasil disimpan.',
                'failures' => $import->failures,
            ], $import->imported > 0 ? 207 : 422);
        }

        return response()->json(['message' => "{$import->imported} baris potongan gaji berhasil diimpor."]);
    }
}
