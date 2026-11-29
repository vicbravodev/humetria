<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Requests;

use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Support\PortalOnboarding;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * A document the person hands in from «Mi ingreso»: only one of their own file in progress. Anyone else's, and one of
 * another company, is a 404 before the file is read. What it holds is checked by its content (OnboardingFiles).
 */
final class PortalDocumentRequest extends FormRequest
{
    private ?OnboardingDocument $document = null;

    public function authorize(WorkerSession $session): bool
    {
        $file = PortalOnboarding::openFile(($session->current() ?? abort(404))->employeeId) ?? abort(404);
        $id = $this->route('document');
        $this->document = (is_string($id) ? OnboardingDocument::query()->where('onboarding_file_id', $file->id)->find($id) : null) ?? abort(404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['file' => ['required', 'file']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['file.required' => 'Tome una foto o elija el archivo.', 'file.file' => 'Tome una foto o elija el archivo.'];
    }

    public function document(): OnboardingDocument
    {
        return $this->document ?? abort(404);
    }

    public function upload(): UploadedFile
    {
        $file = $this->file('file');

        return $file instanceof UploadedFile ? $file : abort(422);
    }
}
