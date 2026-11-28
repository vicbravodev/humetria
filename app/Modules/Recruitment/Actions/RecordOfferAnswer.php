<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Support\OfferAnswerData;
use App\Modules\Recruitment\Support\RecruitmentFiles;
use App\Modules\Recruitment\Support\StoredFile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * RH's fallback (design §6.6): the candidate answered an offer sent by phone or on paper, and RH records it with the day and,
 * if there is one, the signed letter, kept as a file of the candidate. The audit trail says who recorded it. The day goes
 * from the one it was sent to its last day to answer; a letter that does not fit the plan's storage is a field error.
 */
final readonly class RecordOfferAnswer
{
    public function __construct(private RecruitmentFiles $files, private RecordAudit $audit) {}

    /** @throws ValidationException on `answered_on` and `letter`, and on `offer` when it is not sent or it was replaced. */
    public function handle(Offer $offer, OfferAnswerData $answer, int $by): void
    {
        $stored = $answer->letter === null ? null : $this->store($answer, $offer->tenant_id);

        try {
            DB::transaction(function () use ($offer, $answer, $by, $stored): void {
                $locked = Offer::query()->lockForUpdate()->findOrFail($offer->id);
                $zone = config()->string('app.display_timezone');

                if ($locked->status !== OfferStatus::Sent || $locked->sent_at === null) {
                    throw ValidationException::withMessages(['offer' => 'Solo se registra la respuesta de una oferta enviada que nadie ha respondido.']);
                }

                $application = Application::query()->whereKey($locked->application_id)->lockForUpdate()->firstOrFail();

                if ($application->disposition !== Disposition::Active) {
                    throw ValidationException::withMessages(['offer' => 'La postulación ya no sigue en el proceso.']);
                }

                $day = $answer->answeredOn->setTimezone($zone)->startOfDay();

                if ($day->lessThan($locked->sent_at->setTimezone($zone)->startOfDay()) || ($locked->expires_at !== null && $day->greaterThan($locked->expires_at))) {
                    throw ValidationException::withMessages(['answered_on' => 'Elige un día entre el envío de la oferta y su vencimiento.']);
                }

                $letter = $stored === null ? null : CandidateFile::query()->create([
                    'tenant_id' => $locked->tenant_id, 'candidate_id' => $application->candidate_id,
                    'application_id' => $locked->application_id, 'kind' => 'offer_letter', 'path' => $stored->path, 'mime' => $stored->mime,
                    'bytes' => $stored->bytes, 'original_name' => $stored->originalName, 'text_status' => 'unreadable',
                ]);
                $today = $day->isSameDay(CarbonImmutable::now($zone));
                $locked->update([
                    'status' => $answer->accept ? OfferStatus::Accepted : OfferStatus::Declined,
                    'answered_at' => $today ? CarbonImmutable::now() : $day->utc()->max($locked->sent_at), 'answered_by' => "user:{$by}",
                    'signed_letter_file_id' => $letter?->id,
                ]);

                if ($answer->accept && $locked->answered_at !== null) {
                    StageTransition::accepted($application, "user:{$by}", $locked->answered_at);
                }
                $this->audit->handle('recruitment.offer_answer_recorded', $locked, [
                    'application_id' => $locked->application_id, 'version' => $locked->version, 'status' => $locked->status->value, 'signed_letter' => $letter !== null,
                ]);
            });
        } catch (Throwable $exception) {
            if ($stored !== null) {
                $this->files->delete($stored->path);
            }

            throw $exception;
        }

        Log::info('recruitment.offer_answer_recorded', ['offer_id' => $offer->id, 'accepted' => $answer->accept, 'by' => $by]);
    }

    private function store(OfferAnswerData $answer, string $tenantId): ?StoredFile
    {
        if ($answer->letter === null) {
            return null;
        }

        try {
            return $this->files->put($answer->letter, $tenantId, 'offer_letter', 'letter');
        } catch (RuntimeException) {
            Log::warning('recruitment.candidate_file_refused', ['reason' => 'storage']);

            throw ValidationException::withMessages(['letter' => 'Tu plan no tiene espacio para esta carta. Libera espacio o mejora tu plan.']);
        }
    }
}
