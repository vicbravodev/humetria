<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Controllers;

use App\Modules\Onboarding\Actions\OpenOnboardingFile;
use App\Modules\Onboarding\Http\Requests\OpenFileRequest;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\DocumentCurp;
use App\Modules\Onboarding\Support\FilePages;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Organization\Data\NewcomerEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Ingresos» and «Expediente»: the files of the company for whoever sees onboarding, and opening one by hand for whoever
 * reviews the documents. A file of another company is a 404.
 */
final readonly class FileController
{
    public const int EMPLOYEES = 20;

    public function index(Request $request, FilePages $pages): Response
    {
        return Inertia::render('onboarding/index', [
            ...$pages->index($request->string('tab')->toString(), $request->string('q')->trim()->limit(100, '')->toString()),
            'canReview' => Gate::allows('review-onboarding-documents'),
        ]);
    }

    public function show(mixed $tenant, string $file, FilePages $pages, DocumentCurp $curp): Response
    {
        return Inertia::render('onboarding/file', [
            ...$pages->show($found = OnboardingFile::query()->findOrFail($file)),
            'canReview' => Gate::allows('review-onboarding-documents'),
            // The CURP read from its PDF, next to the one on file: as the contract, only for whoever reviews the documents.
            'curpReading' => Gate::allows('review-onboarding-documents') ? $curp->reading($found) : null,
            // The contract holds the person's CURP, RFC and address: only whoever reviews the documents opens it.
            'contractUrl' => Gate::allows('review-onboarding-documents') ? route('tenant.onboarding.contract.show', [$tenant, $found->id]) : null,
        ]);
    }

    /** «Abrir expediente a mano». A person who already has one in progress is taken to it. */
    public function store(OpenFileRequest $request, mixed $tenant, OpenOnboardingFile $open): RedirectResponse
    {
        $file = $open->handle($request->employeeId(), $request->userId())
            ?? throw ValidationException::withMessages(['employee_id' => 'Elige a una persona activa de la empresa.']);
        Inertia::flash('toast', ['type' => 'success', 'message' => $file->wasRecentlyCreated ? 'Expediente abierto.' : 'Ya tenía un expediente en curso: es este.']);

        return to_route('tenant.onboarding.files.show', [$tenant, $file->id]);
    }

    /**
     * The active people of the company by name, a few at a time, for «Abrir expediente a mano»: the name only.
     *
     * @return list<array{value: string, label: string}>
     */
    public function employees(Request $request, Newcomers $people): array
    {
        $found = $people->active($request->string('q')->trim()->limit(100, '')->toString(), self::EMPLOYEES);

        return array_map(fn (NewcomerEntry $person): array => ['value' => $person->id, 'label' => $person->name ?? 'Sin nombre'], $found);
    }
}
