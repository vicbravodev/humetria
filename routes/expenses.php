<?php

declare(strict_types=1);

// Required from routes/company.php, inside the company group: these routes live under /admin/{tenant}/expenses.
// Every name starts with tenant.expenses.

use App\Modules\Expenses\Http\Controllers\CatalogsController;
use App\Modules\Expenses\Http\Controllers\ExpensesController;
use App\Modules\Expenses\Http\Controllers\PoliciesController;
use App\Modules\Expenses\Http\Controllers\ReceiptsController;
use App\Modules\Expenses\Http\Controllers\RequestsController;
use App\Modules\Expenses\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

/** @var string $notReserved */
// RH's dashboard of advances and reimbursements.
Route::get('admin/{tenant:slug}/expenses', [ExpensesController::class, 'index'])->where('tenant', $notReserved)->name('tenant.expenses.index');
// The lines of the dashboard as a CSV, with its filters: only whoever manages Gastos.
Route::get('admin/{tenant:slug}/expenses/export', [ExpensesController::class, 'export'])->where('tenant', $notReserved)->name('tenant.expenses.export');
// The invoices of the dashboard, one row each with their taxes («Facturas para contabilidad»): only whoever manages Gastos.
Route::get('admin/{tenant:slug}/expenses/invoices-export', [ExpensesController::class, 'invoices'])->where('tenant', $notReserved)->name('tenant.expenses.invoices-export');
// Whom the dashboard can be narrowed to: anyone who views expenses searches the people.
Route::get('admin/{tenant:slug}/expenses/people/search', [ExpensesController::class, 'people'])->where('tenant', $notReserved)->name('tenant.expenses.people.search');

// The requests: whoever views expenses reads them; accounting, or the owner in its place, releases or rejects a whole advance.
Route::get('admin/{tenant:slug}/expenses/requests', [RequestsController::class, 'index'])->where('tenant', $notReserved)->name('tenant.expenses.requests.index');
Route::get('admin/{tenant:slug}/expenses/requests/{expenseRequest}', [RequestsController::class, 'show'])->where('tenant', $notReserved)->whereUuid('expenseRequest')->name('tenant.expenses.requests.show');
Route::post('admin/{tenant:slug}/expenses/requests/{expenseRequest}/release', [RequestsController::class, 'release'])->where('tenant', $notReserved)->whereUuid('expenseRequest')->name('tenant.expenses.requests.release');
Route::post('admin/{tenant:slug}/expenses/requests/{expenseRequest}/reject', [RequestsController::class, 'reject'])->where('tenant', $notReserved)->whereUuid('expenseRequest')->name('tenant.expenses.requests.reject');
// Accounting, or the owner who holds it, looks up who has an invoice by its folio fiscal (C-08), a few a minute.
Route::post('admin/{tenant:slug}/expenses/invoices/lookup', [RequestsController::class, 'lookup'])->where('tenant', $notReserved)->middleware('throttle:expenses-invoice-lookup')->name('tenant.expenses.invoices.lookup');
// Accounting reviews what was spent receipt by receipt, confirms the return of what was left over of an advance, and
// records that an approved reimbursement was paid.
Route::post('admin/{tenant:slug}/expenses/requests/{expenseRequest}/lines/{line}/accept', [RequestsController::class, 'accept'])->where('tenant', $notReserved)->whereUuid(['expenseRequest', 'line'])->name('tenant.expenses.lines.accept');
// A receipt over its cap, accepted for the cap where its policy allows it: the rest is the person's.
Route::post('admin/{tenant:slug}/expenses/requests/{expenseRequest}/lines/{line}/accept-up-to-cap', [RequestsController::class, 'acceptUpToCap'])->where('tenant', $notReserved)->whereUuid(['expenseRequest', 'line'])->name('tenant.expenses.lines.accept-up-to-cap');
Route::post('admin/{tenant:slug}/expenses/requests/{expenseRequest}/lines/{line}/reject', [RequestsController::class, 'rejectLine'])->where('tenant', $notReserved)->whereUuid(['expenseRequest', 'line'])->name('tenant.expenses.lines.reject');
Route::post('admin/{tenant:slug}/expenses/requests/{expenseRequest}/returned', [RequestsController::class, 'confirmReturn'])->where('tenant', $notReserved)->whereUuid('expenseRequest')->name('tenant.expenses.requests.returned');
// A receipt of a line, downloaded by whoever views expenses (audited).
Route::get('admin/{tenant:slug}/expenses/requests/{expenseRequest}/lines/{line}/{kind}', [ReceiptsController::class, 'panel'])->where('tenant', $notReserved)->whereUuid(['expenseRequest', 'line'])->whereIn('kind', ['xml', 'pdf', 'photo'])->name('tenant.expenses.lines.file');
// An advance not proven by its day: how it was resolved (returned, deducted from the payroll, or income of the person).
Route::post('admin/{tenant:slug}/expenses/requests/{expenseRequest}/overdue', [RequestsController::class, 'resolveOverdue'])->where('tenant', $notReserved)->whereUuid('expenseRequest')->name('tenant.expenses.requests.overdue');
Route::post('admin/{tenant:slug}/expenses/requests/{expenseRequest}/paid', [RequestsController::class, 'paid'])->where('tenant', $notReserved)->whereUuid('expenseRequest')->name('tenant.expenses.requests.paid');
// Accounting undoes one of its decisions, with its reason, within the term of the company (C-29): never the person's notice.
Route::post('admin/{tenant:slug}/expenses/requests/{expenseRequest}/paid/undo', [RequestsController::class, 'undoPaid'])->where('tenant', $notReserved)->whereUuid('expenseRequest')->name('tenant.expenses.requests.undo-paid');
Route::post('admin/{tenant:slug}/expenses/requests/{expenseRequest}/returned/undo', [RequestsController::class, 'undoReturned'])->where('tenant', $notReserved)->whereUuid('expenseRequest')->name('tenant.expenses.requests.undo-returned');
Route::post('admin/{tenant:slug}/expenses/requests/{expenseRequest}/lines/{line}/undo', [RequestsController::class, 'undoLine'])->where('tenant', $notReserved)->whereUuid(['expenseRequest', 'line'])->name('tenant.expenses.lines.undo');
Route::post('admin/{tenant:slug}/expenses/requests/{expenseRequest}/release/undo', [RequestsController::class, 'undoRelease'])->where('tenant', $notReserved)->whereUuid('expenseRequest')->name('tenant.expenses.requests.undo-release');
Route::post('admin/{tenant:slug}/expenses/requests/{expenseRequest}/reject/undo', [RequestsController::class, 'undoReject'])->where('tenant', $notReserved)->whereUuid('expenseRequest')->name('tenant.expenses.requests.undo-reject');

// What whoever manages Gastos sets: the rules, the centers where it is on and who approves for a person.
Route::get('admin/{tenant:slug}/expenses/settings', [SettingsController::class, 'show'])->where('tenant', $notReserved)->name('tenant.expenses.settings.show');
Route::put('admin/{tenant:slug}/expenses/settings', [SettingsController::class, 'update'])->where('tenant', $notReserved)->name('tenant.expenses.settings.update');
Route::put('admin/{tenant:slug}/expenses/centers/{workCenter}', [SettingsController::class, 'updateCenter'])->where('tenant', $notReserved)->whereUuid('workCenter')->name('tenant.expenses.centers.update');
Route::put('admin/{tenant:slug}/expenses/approvers', [SettingsController::class, 'updateApprover'])->where('tenant', $notReserved)->name('tenant.expenses.approvers.update');
Route::post('admin/{tenant:slug}/expenses/approvers/remove', [SettingsController::class, 'removeApprover'])->where('tenant', $notReserved)->name('tenant.expenses.approvers.remove');
Route::get('admin/{tenant:slug}/expenses/people/options', [SettingsController::class, 'people'])->where('tenant', $notReserved)->name('tenant.expenses.people.options');

// The catalogs: categories and projects, archived and never deleted.
Route::get('admin/{tenant:slug}/expenses/catalogs', [CatalogsController::class, 'show'])->where('tenant', $notReserved)->name('tenant.expenses.catalogs.show');
Route::post('admin/{tenant:slug}/expenses/categories', [CatalogsController::class, 'storeCategory'])->where('tenant', $notReserved)->name('tenant.expenses.categories.store');
Route::put('admin/{tenant:slug}/expenses/categories/{category}', [CatalogsController::class, 'updateCategory'])->where('tenant', $notReserved)->whereUuid('category')->name('tenant.expenses.categories.update');
Route::post('admin/{tenant:slug}/expenses/categories/{category}/archive', [CatalogsController::class, 'archiveCategory'])->where('tenant', $notReserved)->whereUuid('category')->name('tenant.expenses.categories.archive');
Route::post('admin/{tenant:slug}/expenses/projects', [CatalogsController::class, 'storeProject'])->where('tenant', $notReserved)->name('tenant.expenses.projects.store');
Route::put('admin/{tenant:slug}/expenses/projects/{project}', [CatalogsController::class, 'updateProject'])->where('tenant', $notReserved)->whereUuid('project')->name('tenant.expenses.projects.update');
Route::post('admin/{tenant:slug}/expenses/projects/{project}/archive', [CatalogsController::class, 'archiveProject'])->where('tenant', $notReserved)->whereUuid('project')->name('tenant.expenses.projects.archive');

// The policies: caps per line of each category and without invoice, for the whole company, a staff group or a job grade;
// those of a staff group or a job grade are deleted, the general one never.
Route::get('admin/{tenant:slug}/expenses/policies', [PoliciesController::class, 'index'])->where('tenant', $notReserved)->name('tenant.expenses.policies.index');
Route::post('admin/{tenant:slug}/expenses/policies', [PoliciesController::class, 'store'])->where('tenant', $notReserved)->name('tenant.expenses.policies.store');
Route::put('admin/{tenant:slug}/expenses/policies/{policy}', [PoliciesController::class, 'update'])->where('tenant', $notReserved)->whereUuid('policy')->name('tenant.expenses.policies.update');
Route::delete('admin/{tenant:slug}/expenses/policies/{policy}', [PoliciesController::class, 'destroy'])->where('tenant', $notReserved)->whereUuid('policy')->name('tenant.expenses.policies.destroy');
Route::get('admin/{tenant:slug}/expenses/grades/options', [PoliciesController::class, 'grades'])->where('tenant', $notReserved)->name('tenant.expenses.grades.options');
