<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Jobs;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\InvitationStatus;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Notifications\SurveyInvitation;
use App\Modules\Surveys\Support\InvitationComposer;
use App\Modules\Surveys\Support\SurveyClock;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\CompanyModules;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Sends the link of a block of people of an application by roster: each gets an email with their link, the same one any
 * earlier email carried, so a reminder never takes away the link of someone halfway through and a retry never changes it.
 * It runs in the company that queued it (its id travels in the job's Context). Every attempt checks again that the
 * application is open and not past its last day, and sends only to who is still waiting in this job's batch and was not
 * cancelled, so running it again, or late after a newer batch, never sends a link twice; it can only happen if the worker
 * dies between sending an email and writing it down. It waits for the next minute when the emails per minute are used up,
 * and gives up after a day, marking who was left as failed.
 */
final class SendInvitations implements ShouldQueue
{
    use Batchable, Queueable;

    /** The same bucket as the NOM-035 and climate invitations: the cap is the mail provider's, not a module's. */
    private const string LIMITER = 'survey-invitations';

    private const string MODULE = 'custom_surveys';

    public int $maxExceptions = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /**
     * @param  list<string>  $invitationIds
     */
    public function __construct(
        public readonly string $applicationId,
        public readonly string $invitationBatch,
        public readonly array $invitationIds,
    ) {}

    public function handle(): void
    {
        $application = Application::query()->find($this->applicationId);

        if ($application === null) {
            return;
        }

        // Closed, or past its last day: a link would only open on «cerrada». A blocked company, or one without the module,
        // sends nothing either; who was waiting is marked failed, so a reminder reaches them once it is back.
        if ($application->status !== ApplicationStatus::Open || SurveyClock::hasClosed($application->closes_on) || $this->stopped()) {
            $this->failed(null);

            return;
        }

        $survey = Survey::query()->findOrFail($application->survey_id);
        $waiting = $this->waiting()->get();
        $people = resolve(Roster::class)->findMany(array_values($waiting->map(fn (Invitation $invitation): string => $invitation->employee_id)->all()));
        $composer = resolve(InvitationComposer::class);
        $skippedReminders = 0;

        foreach ($waiting as $invitation) {
            $person = $people[$invitation->employee_id] ?? null;
            $reminder = $invitation->invited_at !== null;
            $channel = $person === null ? null : SurveyInvitation::channel($person, $reminder);

            if ($person === null || $channel !== 'mail') {
                // A reminder has nobody to go to when the person is reached only by WhatsApp: they already hold their link.
                if ($person !== null && $reminder && SurveyInvitation::channel($person, false) !== null) {
                    $invitation->update(['invitation_status' => InvitationStatus::Sent]);
                    $skippedReminders++;

                    continue;
                }

                $invitation->update(['invitation_status' => InvitationStatus::Unreachable]);

                continue;
            }

            // Counted first and then compared, in one atomic step, so workers sending at once never pass the limit together.
            if (RateLimiter::hit(self::LIMITER) > config()->integer('campaigns.invitations_per_minute')) {
                $this->release(RateLimiter::availableIn(self::LIMITER));

                return;
            }

            // The hash first, the rest once the email left: a retry after a failed send is still the invitation, with the same link.
            $token = $invitation->surveyToken();
            $invitation->update(['token_hash' => Invitation::hashToken($token)]);
            Notification::route('mail', (string) $person->email)->notify($composer->compose($application, $survey, $person, $token, $reminder));
            // A reminder does not change how the invitation went out: invited_via is the channel of the invitation.
            $invitation->update(['invited_at' => $invitation->invited_at ?? now(), 'invited_via' => $invitation->invited_via ?? $channel, 'invitation_status' => InvitationStatus::Sent]);
        }

        Log::info('surveys.invitations_sent', ['application_id' => $application->id, 'sent' => $waiting->count() - $skippedReminders, 'skipped_reminders' => $skippedReminders]);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function retryUntil(): CarbonImmutable
    {
        return CarbonImmutable::now()->addDay();
    }

    public function failed(?Throwable $exception): void
    {
        $failed = $this->waiting()->update(['invitation_status' => InvitationStatus::Failed]);
        // The exception's class only: a mail error's message can carry the address.
        Log::warning('surveys.invitations_failed', ['application_id' => $this->applicationId, 'failed' => $failed, 'exception' => $exception === null ? null : $exception::class]);
    }

    /**
     * Whether the company is blocked or lost the module. Asked to the modules themselves: a company with no plan reads as
     * unrestricted in its summary, yet this module is only had by grant.
     */
    private function stopped(): bool
    {
        $company = resolve(Companies::class)->current();

        return $company->blocked || ! resolve(CompanyModules::class)->enabled($company->id, self::MODULE);
    }

    /**
     * Who of this block is still waiting in this job's batch.
     *
     * @return Builder<Invitation>
     */
    private function waiting(): Builder
    {
        return Invitation::query()
            ->whereKey($this->invitationIds)
            ->where('cancelled', false)
            ->where('invitation_status', InvitationStatus::Queued)
            ->where('invitation_batch', $this->invitationBatch);
    }
}
