<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Controllers;

use App\Modules\Onboarding\Actions\SaveBeneficiaries;
use App\Modules\Onboarding\Actions\SaveIdentityData;
use App\Modules\Onboarding\Actions\UploadOnboardingDocument;
use App\Modules\Onboarding\Http\Requests\AppDataRequest;
use App\Modules\Onboarding\Http\Requests\AppDocumentRequest;
use App\Modules\Onboarding\Support\PortalOnboarding;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Mi ingreso» in the app (contract docs/api/jornada.md §5), with the rules of the portal's (MyOnboardingController): the
 * person's documents and their data for the contract while their file is not complete (then a 404). The app's session says who
 * they are; a document of anyone else is a 404. What the module refuses goes back by field, in the words of the portal.
 */
final readonly class AppOnboardingController
{
    public function __construct(private WorkerApp $app) {}

    public function show(PortalOnboarding $page): JsonResponse
    {
        $employeeId = ($this->app->current() ?? abort(404))->employeeId;

        return self::json($page->forApp($employeeId, PortalOnboarding::openFile($employeeId) ?? abort(404)));
    }

    public function upload(AppDocumentRequest $request, UploadOnboardingDocument $upload): JsonResponse
    {
        $file = $request->upload();

        try {
            $upload->handle($request->document(), $file, $file->getClientOriginalName());
        } catch (ValidationException $refused) {
            return self::refused($refused);
        }

        $document = $request->document()->refresh();

        return self::json(['document' => ['id' => $document->id, 'status' => $document->status->value]], 201);
    }

    public function update(AppDataRequest $request, SaveIdentityData $identity, SaveBeneficiaries $beneficiaries): JsonResponse
    {
        $file = $request->onboardingFile();

        try {
            DB::transaction(function () use ($request, $file, $identity, $beneficiaries): void {
                $identity->handle($file, $request->documents(), $request->genderConfirmed(), $request->maritalStatus(), $request->text('nationality'), $request->text('address'));
                $beneficiaries->handle($file, $request->beneficiaries());
            });
        } catch (ValidationException $refused) {
            return self::refused($refused);
        }

        return self::json(['saved' => true]);
    }

    /** What the module refused, by field, in its words («usted»), for the app to show under each field. */
    private static function refused(ValidationException $refused): JsonResponse
    {
        $messages = $refused->validator->errors();
        $fields = [];

        foreach ($messages->keys() as $field) {
            $fields[$field] = $messages->first($field);
        }

        return self::json(['code' => 'onboarding_refused', 'fields' => $fields], 422);
    }

    /** @param  array<string, mixed>  $body */
    private static function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private');
    }
}
