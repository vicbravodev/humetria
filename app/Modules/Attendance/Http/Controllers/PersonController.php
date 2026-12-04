<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Http\Requests\PersonRequest;
use App\Modules\Attendance\Support\PersonPages;
use Inertia\Inertia;
use Inertia\Response;

/** RH's page of one person of the registro (board Persona). A person who is not of the company is a 404. */
final readonly class PersonController
{
    public function show(PersonRequest $request, mixed $tenant, string $employee, PersonPages $pages): Response
    {
        return Inertia::render('attendance/person', $pages->show($employee, $request->week(), $request->canManage()));
    }
}
