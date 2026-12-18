<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Controllers;

use App\Actions\RecordAudit;
use App\Modules\Onboarding\Actions\ReviewDocument;
use App\Modules\Onboarding\Actions\UseDocumentCurp;
use App\Modules\Onboarding\Http\Requests\DocumentCurpRequest;
use App\Modules\Onboarding\Http\Requests\DocumentReviewRequest;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Support\OnboardingFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A document of a file, for whoever reviews the documents: opening it (it stays in the audit trail: they are a person's
 * identity papers), accepting it or rejecting it with its reason, and saving the CURP read from it as the person's. One of another company, or not handed in, is a 404.
 */
final readonly class DocumentController
{
    public function file(mixed $tenant, string $document, OnboardingFiles $files, RecordAudit $audit): StreamedResponse
    {
        $model = OnboardingDocument::query()->whereNotNull('path')->findOrFail($document);
        $audit->handle('onboarding.document_viewed', $model, ['file_id' => $model->onboarding_file_id]);

        return $files->stream($model->path ?? abort(404), $model->original_name ?? $model->name, $model->mime ?? 'application/octet-stream');
    }

    public function accept(DocumentReviewRequest $request, ReviewDocument $review): RedirectResponse
    {
        return $this->reviewed($review->handle($request->document(), null, null, $request->userId()), 'Documento aceptado.');
    }

    public function reject(DocumentReviewRequest $request, ReviewDocument $review): RedirectResponse
    {
        return $this->reviewed($review->handle($request->document(), $request->rejection(), $request->note(), $request->userId()), 'Documento rechazado. Le avisamos por correo para que suba otro.');
    }

    public function useCurp(DocumentCurpRequest $request, UseDocumentCurp $use): RedirectResponse
    {
        $use->handle($request->document());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'CURP guardada en su ficha.']);

        return back();
    }

    private function reviewed(bool $reviewed, string $message): RedirectResponse
    {
        if (! $reviewed) {
            throw ValidationException::withMessages(['document' => 'Este documento ya no espera revisión: recarga la página.']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
