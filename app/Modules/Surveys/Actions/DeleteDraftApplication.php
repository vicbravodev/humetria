<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Models\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Deletes a draft application: nothing went out and nobody answered it. One that launched is never deleted. */
final readonly class DeleteDraftApplication
{
    public const string NOT_DRAFT = 'Solo se elimina una aplicación en borrador.';

    /**
     * @throws ValidationException when it launched
     */
    public function handle(Application $draft): void
    {
        DB::transaction(function () use ($draft): void {
            $locked = Application::query()->lockForUpdate()->findOrFail($draft->id);
            if ($locked->status !== ApplicationStatus::Draft) {
                throw ValidationException::withMessages(['status' => self::NOT_DRAFT]);
            }

            $locked->delete();
            Log::info('surveys.application_deleted', ['survey_id' => $locked->survey_id, 'application_id' => $locked->id]);
        });
    }
}
