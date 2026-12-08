<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Requests;

use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Support\PortalOnboarding;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * A document the person hands in from the app (contract docs/api/jornada.md §5.2): only one of their own file in progress.
 * Anyone else's, and one of another company, is a 404 before the file is read. What it holds is checked by its content
 * (OnboardingFiles), as in the portal.
 */
final class AppDocumentRequest extends FormRequest
{
    private ?OnboardingDocument $document = null;

    public function authorize(WorkerApp $app): bool
    {
        $file = PortalOnboarding::openFile(($app->current() ?? abort(404))->employeeId) ?? abort(404);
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
