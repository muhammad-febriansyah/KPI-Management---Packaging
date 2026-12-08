<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\CostCenterController;
use App\Http\Controllers\CurrentClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeductionController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceReportController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PayrollReportController;
use App\Http\Controllers\PayslipController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\WorkRealizationController;
use App\Http\Controllers\WorkReportController;
use App\Models\Employee;
use App\Models\Product;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'dashboard' : 'login');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::middleware(['auth', 'audit'])->group(function (): void {
    Route::bind('product', function (string $value): Product {
        $query = Product::query();

        if (request()->user()?->is_super_admin) {
            $query->withoutGlobalScopes();
        }

        return $query->findOrFail($value);
    });

    Route::bind('employee', function (string $value): Employee {
        $query = Employee::query();

        if (request()->user()?->is_super_admin) {
            $query->withoutGlobalScopes();
        }

        return $query->findOrFail($value);
    });

    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');

    Route::put('/current-client', [CurrentClientController::class, 'update'])
        ->name('current-client.update');

    Route::get('/search', [SearchController::class, 'index'])->name('search')->middleware('client');

    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');

    Route::resource('units', UnitController::class)->except(['show'])->middleware('client');
    Route::get('/units/options', [UnitController::class, 'options'])->name('units.options')->middleware('client');
    Route::resource('groups', GroupController::class)->except(['show'])->middleware('client');
    Route::get('/groups/options', [GroupController::class, 'options'])->name('groups.options')->middleware('client');
    Route::get('/groups/template', [GroupController::class, 'template'])->name('groups.template')->middleware('client');
    Route::post('/groups/import', [GroupController::class, 'import'])->name('groups.import')->middleware('client');
    Route::resource('shifts', ShiftController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('client');
    Route::get('/shifts/options', [WorkRealizationController::class, 'shiftOptions'])->name('shifts.options')->middleware('client');
    Route::resource('cost-centers', CostCenterController::class)->except(['show'])->middleware('client');
    Route::get('/cost-centers/options', [CostCenterController::class, 'options'])->name('cost-centers.options')->middleware('client');
    Route::get('/cost-centers/template', [CostCenterController::class, 'template'])->name('cost-centers.template')->middleware('client');
    Route::post('/cost-centers/import', [CostCenterController::class, 'import'])->name('cost-centers.import')->middleware('client');
    Route::resource('employees', EmployeeController::class)->except(['show', 'create', 'edit'])->middleware('client');
    Route::get('/employees/group-options', [EmployeeController::class, 'groupOptions'])->name('employees.group-options')->middleware('client');
    Route::get('/employees/next-employee-number', [EmployeeController::class, 'nextEmployeeNumber'])->name('employees.next-employee-number')->middleware('client');
    Route::get('/employees/{employee}/realizations', [EmployeeController::class, 'realizations'])->name('employees.realizations')->middleware('client');
    Route::get('/employees/export', [EmployeeController::class, 'export'])->name('employees.export')->middleware('client');
    Route::get('/employees/template', [EmployeeController::class, 'template'])->name('employees.template')->middleware('client');
    Route::post('/employees/import', [EmployeeController::class, 'import'])->name('employees.import')->middleware('client');
    Route::resource('products', ProductController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('client');
    Route::get('/products/options', [ProductController::class, 'options'])->name('products.options')->middleware('client');
    Route::get('/products/template', [ProductController::class, 'template'])->name('products.template')->middleware('client');
    Route::post('/products/import', [ProductController::class, 'import'])->name('products.import')->middleware('client');
    Route::get('/clients/options', [ClientController::class, 'options'])->name('clients.options')->middleware('client');
    Route::get('/realizations', [WorkRealizationController::class, 'index'])->name('realizations.index')->middleware('client');
    Route::get('/realizations/create', [WorkRealizationController::class, 'create'])->name('realizations.create')->middleware('client');
    Route::get('/realizations/cost-centers/options', [WorkRealizationController::class, 'costCenterOptions'])->name('realizations.cost-centers.options')->middleware('client');
    Route::get('/batches/options', [WorkRealizationController::class, 'batchOptions'])->name('batches.options')->middleware('client');
    Route::get('/batches/next-number', [WorkRealizationController::class, 'nextBatchNumber'])->name('batches.next-number')->middleware('client');
    Route::delete('/realizations/bulk', [WorkRealizationController::class, 'bulkDestroy'])->name('realizations.bulk-destroy')->middleware('client');
    Route::get('/realizations/{realization}', [WorkRealizationController::class, 'show'])->name('realizations.show')->middleware('client');
    Route::get('/realizations/{realization}/edit', [WorkRealizationController::class, 'edit'])->name('realizations.edit')->middleware('client');
    Route::post('/realizations', [WorkRealizationController::class, 'store'])->name('realizations.store')->middleware('client');
    Route::put('/realizations/{realization}', [WorkRealizationController::class, 'update'])->name('realizations.update')->middleware('client');
    Route::put('/realizations/{realization}/admin-update', [WorkRealizationController::class, 'adminUpdate'])->name('realizations.admin-update')->middleware('client');
    Route::post('/realizations/{realization}/assign', [WorkRealizationController::class, 'assign'])->name('realizations.assign')->middleware('client');
    Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index')->middleware('client');
    Route::get('/invoices/shifts/options', [InvoiceController::class, 'shiftOptions'])->name('invoices.shifts.options')->middleware('client');
    Route::get('/invoices/cost-centers/options', [InvoiceController::class, 'costCenterOptions'])->name('invoices.cost-centers.options')->middleware('client');
    Route::get('/invoices/export/excel', [InvoiceController::class, 'exportExcel'])->name('invoices.export.excel')->middleware('client');
    Route::get('/deductions', [DeductionController::class, 'index'])->name('deductions.index')->middleware('client');
    Route::get('/deductions/create', [DeductionController::class, 'create'])->name('deductions.create')->middleware('client');
    Route::get('/deductions/employee-options', [DeductionController::class, 'employeeOptions'])->name('deductions.employee-options')->middleware('client');
    Route::get('/deductions/export', [DeductionController::class, 'export'])->name('deductions.export')->middleware('client');
    Route::get('/deductions/template', [DeductionController::class, 'template'])->name('deductions.template')->middleware('client');
    Route::post('/deductions/import', [DeductionController::class, 'import'])->name('deductions.import')->middleware('client');
    Route::post('/deductions', [DeductionController::class, 'store'])->name('deductions.store')->middleware('client');
    Route::get('/deductions/{deduction}/edit', [DeductionController::class, 'edit'])->name('deductions.edit')->middleware('client');
    Route::put('/deductions/{deduction}', [DeductionController::class, 'update'])->name('deductions.update')->middleware('client');
    Route::delete('/deductions/{deduction}', [DeductionController::class, 'destroy'])->name('deductions.destroy')->middleware('client');
    Route::get('/reports/payroll', PayrollReportController::class)->name('reports.payroll')->middleware('client');
    Route::get('/reports/payroll/export/excel', [PayrollReportController::class, 'exportExcel'])->name('reports.payroll.export.excel')->middleware('client');
    Route::get('/reports/payroll/export/pdf', [PayrollReportController::class, 'exportPdf'])->name('reports.payroll.export.pdf')->middleware('client');
    Route::get('/reports/payroll/payslip', [PayslipController::class, 'bulk'])->name('reports.payroll.payslip.bulk')->middleware('client');
    Route::get('/reports/payroll/payslip/{employee}', [PayslipController::class, 'show'])->name('reports.payroll.payslip')->middleware('client');
    Route::get('/reports/invoice', [InvoiceReportController::class, 'index'])->name('reports.invoice')->middleware('client');
    Route::get('/reports/invoice/export/excel', [InvoiceReportController::class, 'exportExcel'])->name('reports.invoice.export.excel')->middleware('client');
    Route::get('/reports/work', WorkReportController::class)->name('reports.work')->middleware('client');
    Route::get('/reports/work/export/excel', [WorkReportController::class, 'exportExcel'])->name('reports.work.export.excel')->middleware('client');
    Route::get('/settings/access', [AccessController::class, 'index'])->name('settings.access')->middleware('client');
    Route::get('/settings/access/employee-options', [AccessController::class, 'employeeOptions'])->name('settings.access.employee-options')->middleware('client');
    Route::post('/settings/access/employee-accounts', [AccessController::class, 'storeEmployeeAccount'])->name('settings.access.employee-accounts.store')->middleware('client');
    Route::put('/settings/access/employee-accounts/{user}', [AccessController::class, 'updateEmployeeAccount'])->name('settings.access.employee-accounts.update')->middleware('client');
    Route::post('/settings/access/admin-accounts', [AccessController::class, 'storeAdminAccount'])->name('settings.access.admin-accounts.store')->middleware('client');
    Route::put('/settings/access/admin-accounts/{user}', [AccessController::class, 'updateAdminAccount'])->name('settings.access.admin-accounts.update')->middleware('client');
    Route::get('/settings/access/client-options', [AccessController::class, 'clientOptions'])->name('settings.access.client-options')->middleware('client');
    Route::post('/settings/access/client-accounts', [AccessController::class, 'storeClientAccount'])->name('settings.access.client-accounts.store')->middleware('client');
    Route::put('/settings/access/roles/{role}', [AccessController::class, 'updateRolePermissions'])->name('settings.access.roles.update');
    Route::post('/settings/access/super-admins', [AccessController::class, 'storeSuperAdmin'])->name('settings.access.super-admins.store');
    Route::put('/settings/access/super-admins/{user}', [AccessController::class, 'updateSuperAdmin'])->name('settings.access.super-admins.update');
    Route::put('/settings/access/users/{user}/status', [AccessController::class, 'toggleUserStatus'])->name('settings.access.users.status')->middleware('client');
    Route::put('/settings/access/users/{user}/promote-leader', [AccessController::class, 'promoteToLeader'])->name('settings.access.users.promote-leader')->middleware('client');
    Route::put('/settings/access/users/{user}/password', [AccessController::class, 'resetPassword'])->name('settings.access.users.password')->middleware('client');
    Route::delete('/settings/access/users/{user}', [AccessController::class, 'destroy'])->name('settings.access.users.destroy')->middleware('client');
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit.index')->middleware('client');
    Route::get('/clients/template', [ClientController::class, 'template'])->name('clients.template');
    Route::post('/clients/import', [ClientController::class, 'import'])->name('clients.import');
    Route::resource('clients', ClientController::class)->only(['index', 'store', 'update', 'destroy'])->withoutMiddleware('client');
});

if (app()->environment(['local', 'testing'])) {
    Route::get('/design-system', function () {
        return redirect()->route(auth()->check() ? 'dashboard' : 'login');
    })->name('design-system');
}
