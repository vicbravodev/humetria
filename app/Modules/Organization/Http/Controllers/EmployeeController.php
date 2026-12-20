<?php

declare(strict_types=1);

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Contracts\CurpDeadline;
use App\Modules\Organization\Actions\CountEmployees;
use App\Modules\Organization\Actions\CreateEmployee;
use App\Modules\Organization\Actions\DeactivateEmployee;
use App\Modules\Organization\Actions\ListEmployees;
use App\Modules\Organization\Actions\ReactivateEmployee;
use App\Modules\Organization\Actions\UpdateEmployee;
use App\Modules\Organization\Contracts\SignupInbox;
use App\Modules\Organization\Data\EmployeeFilters;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Enums\StaffGroup;
use App\Modules\Organization\Http\Requests\DeactivateEmployeeRequest;
use App\Modules\Organization\Http\Requests\EmployeeRequest;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\CompanyLimits;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Empleados»: the company's people. Their names and contact data are for those who manage the organization only.
 */
final class EmployeeController extends Controller
{
    public function __construct(private readonly WorkCenters $workCenters, private readonly CompanyLimits $limits, private readonly CurrentTenant $currentTenant) {}

    public function index(Request $request, ListEmployees $listEmployees, CountEmployees $countEmployees, SignupInbox $signups, CurpDeadline $curpDeadline): Response
    {
        Gate::authorize('manage-organization');

        $filters = $this->filters($request);
        $centers = $this->workCenters->all();
        $curpDue = $curpDeadline->current();
        $centerNames = array_column(array_map(fn (WorkCenterSummary $center): array => ['id' => $center->id, 'name' => $center->name], $centers), 'name', 'id');

        return Inertia::render('organization/employees', [
            // Of the whole company: the filters narrow the list, never the tabs or the sentence above it.
            'counts' => $countEmployees->handle(),
            // What the plan covers and how much of it the company uses; null for a company without a plan.
            'plan_limit' => $this->limits->limit($this->currentTenant->id(), CompanyLimits::SEATS)?->toArray(),
            // The requests by link that wait for review, for the header's button to them (a union has no links: the page hides it).
            'signup_waiting' => $signups->waiting(),
            'employees' => $listEmployees->handle($filters)->through(fn (Employee $employee): array => [
                'id' => $employee->id,
                // A person a union loaded may have no name: the company's employee number identifies them.
                'name' => $employee->name ?? $employee->employee_number ?? '',
                'email' => $employee->email,
                'mobile' => $employee->mobile,
                'gender' => $employee->gender->value ?? '',
                'gender_label' => $employee->gender?->label() ?? '',
                'work_center_id' => $employee->work_center_id ?? '',
                'work_center' => $centerNames[$employee->work_center_id ?? ''] ?? '',
                'area' => $employee->area->name ?? '',
                'job_title' => $employee->job_title ?? '',
                'employee_number' => $employee->employee_number,
                'job_category' => $employee->getAttributeValue('job_category') ?? '',
                'job_level' => $employee->getAttributeValue('job_level') ?? '',
                'hired_on' => $employee->hired_on?->toDateString(),
                'staff_group' => $employee->staff_group->value ?? '',
                'state' => $employee->state ?? '',
                'deactivated_on' => ($employee->terminated_on ?? $employee->deactivated_at?->setTimezone(config()->string('app.display_timezone')))?->isoFormat('D MMM YYYY'),
                'deactivation_reason' => $employee->deactivation_reason?->label(),
                'seniority_on' => $employee->seniority_on?->toDateString(),
                'manager' => $employee->manager === null ? null : ['value' => $employee->manager->id, 'label' => $employee->manager->label()],
                'direct_reports' => $employee->getAttributeValue('direct_reports'),
                // Only whether there is a CURP and its last four characters, to recognize it: never the CURP.
                'curp_tail' => $employee->curp === null ? null : mb_substr($employee->curp, -4),
            ]),
            // Each chosen filter with its name, for the fields that search them on the server.
            'filters' => [
                'q' => $filters->search,
                'work_center' => $filters->workCenterId === null ? null : ['value' => $filters->workCenterId, 'label' => $centerNames[$filters->workCenterId] ?? ''],
                'area' => $filters->areaId === null ? null : ['value' => $filters->areaId, 'label' => Area::query()->find($filters->areaId, ['id', 'name'])->name ?? ''],
                'status' => $filters->active ? 'active' : 'inactive',
                'without_email' => $filters->withoutEmail,
                'without_curp' => $filters->withoutCurp,
            ],
            // The day the record for the authority asks each person's CURP (Disposiciones de la STPS, Cuarta III and
            // Transitorio Segundo); null for a company of up to ten people.
            'curp_due' => $curpDue === null ? null : ['day' => $curpDue->day, 'daysLeft' => $curpDue->daysLeft],
            'genders' => array_map(fn (Gender $gender): array => ['value' => $gender->value, 'label' => $gender->label()], Gender::cases()),
            'staff_groups' => array_map(fn (StaffGroup $group): array => ['value' => $group->value, 'label' => $group->label()], StaffGroup::cases()),
            'states' => array_map(fn (string $code, string $label): array => ['value' => $code, 'label' => $label], array_keys($states = $this->workCenters->states()), $states),
        ]);
    }

    public function store(EmployeeRequest $request, CreateEmployee $createEmployee): RedirectResponse
    {
        Gate::authorize('manage-organization');
        $createEmployee->handle($request->toData());

        return $this->done('Empleado dado de alta.');
    }

    public function update(EmployeeRequest $request, mixed $tenant, string $employee, UpdateEmployee $updateEmployee): RedirectResponse
    {
        Gate::authorize('manage-organization');
        $updateEmployee->handle($this->find($employee, active: true), $request->toData());

        return $this->done('Empleado actualizado.');
    }

    public function deactivate(DeactivateEmployeeRequest $request, mixed $tenant, string $employee, DeactivateEmployee $deactivateEmployee): RedirectResponse
    {
        Gate::authorize('manage-organization');
        $deactivateEmployee->handle($this->find($employee, active: true), $request->reassignTo(), $request->terminatedOn(), $request->reason());

        return $this->done('Empleado dado de baja.');
    }

    public function reactivate(mixed $tenant, string $employee, ReactivateEmployee $reactivateEmployee): RedirectResponse
    {
        Gate::authorize('manage-organization');
        $reactivateEmployee->handle($this->find($employee, active: false));

        return $this->done('Empleado reactivado.');
    }

    // The $tenant parameters receive the company Tenancy resolved from the URL; they are only there to keep the route
    // parameters in order.

    private function filters(Request $request): EmployeeFilters
    {
        $uuid = fn (string $key): ?string => Str::isUuid($request->string($key)->toString()) ? $request->string($key)->toString() : null;

        return new EmployeeFilters(
            search: $request->string('q')->trim()->limit(100, '')->toString(),
            workCenterId: $uuid('work_center'),
            areaId: $uuid('area'),
            active: $request->string('status')->toString() !== 'inactive',
            withoutEmail: $request->boolean('without_email'),
            withoutCurp: $request->boolean('without_curp'),
        );
    }

    /**
     * Another company's employee is not found: the same 404 as one that does not exist. One that is not in the
     * expected state is a 409: a deactivated employee is not edited.
     */
    private function find(string $id, bool $active): Employee
    {
        $employee = Employee::query()->findOrFail($id);

        abort_if(($employee->deactivated_at === null) !== $active, 409);

        return $employee;
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
