<?php

declare(strict_types=1);

use App\Modules\Organization\Http\Controllers\AreaOptionsController;
use App\Modules\Organization\Http\Controllers\EmployeeController;
use App\Modules\Organization\Http\Controllers\EmployeeImportController;
use App\Modules\Organization\Http\Controllers\JobGradeOptionsController;
use App\Modules\Organization\Http\Controllers\OrgChartController;
use App\Modules\Organization\Http\Controllers\OrgChartPeopleController;
use App\Modules\Organization\Http\Controllers\OrgChartQualityController;
use App\Modules\Organization\Http\Controllers\SignupLinkCenterOptionsController;
use App\Modules\Organization\Http\Controllers\SignupLinkController;
use App\Modules\Organization\Http\Controllers\SignupPosterController;
use App\Modules\Organization\Http\Controllers\SignupRequestController;
use Illuminate\Support\Facades\Route;

// Required from routes/company.php, inside the company group: these routes live under /admin/{tenant}.
/** @var string $notReserved */
Route::get('admin/{tenant:slug}/employees', [EmployeeController::class, 'index'])->where('tenant', $notReserved)->name('tenant.employees.index');
Route::post('admin/{tenant:slug}/employees', [EmployeeController::class, 'store'])->where('tenant', $notReserved)->name('tenant.employees.store');
Route::put('admin/{tenant:slug}/employees/{employee}', [EmployeeController::class, 'update'])->where('tenant', $notReserved)->whereUuid('employee')->name('tenant.employees.update');
Route::post('admin/{tenant:slug}/employees/{employee}/deactivate', [EmployeeController::class, 'deactivate'])->where('tenant', $notReserved)->whereUuid('employee')->name('tenant.employees.deactivate');
Route::post('admin/{tenant:slug}/employees/{employee}/reactivate', [EmployeeController::class, 'reactivate'])->where('tenant', $notReserved)->whereUuid('employee')->name('tenant.employees.reactivate');
Route::get('admin/{tenant:slug}/employees/import', [EmployeeImportController::class, 'create'])->where('tenant', $notReserved)->name('tenant.employees.import.create');
Route::get('admin/{tenant:slug}/employees/import/template', [EmployeeImportController::class, 'template'])->where('tenant', $notReserved)->name('tenant.employees.import.template');
Route::post('admin/{tenant:slug}/employees/import', [EmployeeImportController::class, 'store'])->where('tenant', $notReserved)->name('tenant.employees.import.store');
Route::get('admin/{tenant:slug}/areas/options', AreaOptionsController::class)->where('tenant', $notReserved)->name('tenant.areas.options');
Route::get('admin/{tenant:slug}/job-grades/{field}/options', JobGradeOptionsController::class)->where('tenant', $notReserved)->whereIn('field', ['category', 'level'])->name('tenant.job-grades.options');
Route::get('admin/{tenant:slug}/org-chart/people/options', [OrgChartPeopleController::class, 'options'])->where('tenant', $notReserved)->name('tenant.org-chart.people.options');
Route::get('admin/{tenant:slug}/org-chart', [OrgChartController::class, 'index'])->where('tenant', $notReserved)->name('tenant.org-chart.index');
Route::get('admin/{tenant:slug}/org-chart/people/search', [OrgChartPeopleController::class, 'search'])->where('tenant', $notReserved)->name('tenant.org-chart.people.search');
Route::get('admin/{tenant:slug}/org-chart/people/unassigned', [OrgChartPeopleController::class, 'unassigned'])->where('tenant', $notReserved)->name('tenant.org-chart.people.unassigned');
Route::get('admin/{tenant:slug}/org-chart/people/{employee}/reports', [OrgChartController::class, 'reports'])->where('tenant', $notReserved)->whereUuid('employee')->name('tenant.org-chart.reports');
Route::get('admin/{tenant:slug}/org-chart/quality', [OrgChartQualityController::class, 'index'])->where('tenant', $notReserved)->name('tenant.org-chart.quality');
Route::get('admin/{tenant:slug}/org-chart/quality/export', [OrgChartQualityController::class, 'export'])->where('tenant', $notReserved)->name('tenant.org-chart.quality.export');
Route::put('admin/{tenant:slug}/org-chart/people/{employee}/manager', [OrgChartQualityController::class, 'update'])->where('tenant', $notReserved)->whereUuid('employee')->name('tenant.org-chart.manager.update');
// «Enlaces de alta»: under Empleados, so its permission and its tools are theirs.
Route::get('admin/{tenant:slug}/employees/signup-links', [SignupLinkController::class, 'index'])->where('tenant', $notReserved)->name('tenant.employees.signup-links.index');
Route::post('admin/{tenant:slug}/employees/signup-links', [SignupLinkController::class, 'store'])->where('tenant', $notReserved)->name('tenant.employees.signup-links.store');
Route::get('admin/{tenant:slug}/employees/signup-links/centers', SignupLinkCenterOptionsController::class)->where('tenant', $notReserved)->name('tenant.employees.signup-links.centers');
Route::get('admin/{tenant:slug}/employees/signup-links/{link}/poster', [SignupPosterController::class, 'show'])->where('tenant', $notReserved)->whereUuid('link')->name('tenant.employees.signup-links.poster');
Route::get('admin/{tenant:slug}/employees/signup-links/{link}/poster/print', [SignupPosterController::class, 'print'])->where('tenant', $notReserved)->whereUuid('link')->name('tenant.employees.signup-links.poster.print');
Route::post('admin/{tenant:slug}/employees/signup-links/{link}/pause', [SignupLinkController::class, 'pause'])->where('tenant', $notReserved)->whereUuid('link')->name('tenant.employees.signup-links.pause');
Route::post('admin/{tenant:slug}/employees/signup-links/{link}/resume', [SignupLinkController::class, 'resume'])->where('tenant', $notReserved)->whereUuid('link')->name('tenant.employees.signup-links.resume');
Route::post('admin/{tenant:slug}/employees/signup-links/{link}/close', [SignupLinkController::class, 'close'])->where('tenant', $notReserved)->whereUuid('link')->name('tenant.employees.signup-links.close');
Route::post('admin/{tenant:slug}/employees/signup-links/{link}/renew', [SignupLinkController::class, 'renew'])->where('tenant', $notReserved)->whereUuid('link')->name('tenant.employees.signup-links.renew');
Route::get('admin/{tenant:slug}/employees/signup-requests', [SignupRequestController::class, 'index'])->where('tenant', $notReserved)->name('tenant.employees.signup-requests.index');
Route::post('admin/{tenant:slug}/employees/signup-requests/approve', [SignupRequestController::class, 'approveMany'])->where('tenant', $notReserved)->name('tenant.employees.signup-requests.approve-many');
Route::post('admin/{tenant:slug}/employees/signup-requests/reject', [SignupRequestController::class, 'rejectMany'])->where('tenant', $notReserved)->name('tenant.employees.signup-requests.reject-many');
Route::post('admin/{tenant:slug}/employees/signup-requests/{signupRequest}/approve', [SignupRequestController::class, 'approve'])->where('tenant', $notReserved)->whereUuid('signupRequest')->name('tenant.employees.signup-requests.approve');
Route::post('admin/{tenant:slug}/employees/signup-requests/{signupRequest}/reject', [SignupRequestController::class, 'reject'])->where('tenant', $notReserved)->whereUuid('signupRequest')->name('tenant.employees.signup-requests.reject');
