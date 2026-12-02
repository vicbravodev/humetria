<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Jobs;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\InvitationStatus;
use App\Modules\Surveys\Enums\SurveyMessage;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Events\SurveyInvitationsSent;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Notifications\SurveyInvitation;
use App\Modules\Surveys\Support\InvitationComposer;
use App\Modules\Surveys\Support\SendingStop;
use App\Modules\Surveys\Support\SurveyClock;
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
 * Sends the link of a block of people of an application by roster: each gets a message with their link (the invitation, a
 * reminder or the news of a later last day), the same one any earlier message carried, so a reminder never takes away the
 * link of someone halfway through and a retry never changes it.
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

    public int $maxExceptions = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /**
     * @param  list<string>  $invitationIds
     */
    public function __construct(
        public readonly string $applicationId,
        public readonly string $invitationBatch,
        public readonly array $invitationIds,
        public readonly SurveyMessage $message = SurveyMessage::Invitation,
    ) {}

    /**
     * How this send reaches a person: the one reading of what they get and through where, for the quota held when it is queued
     * and for the message sent.
     *
     * @return array<string, string>
     */
    public static function routes(RosterEntry $person, Invitation $invitation, SurveyMessage $asked, SurveyMode $mode): array
    {
        $message = $asked->for($invitation->invited_at !== null);

        return SurveyInvitation::routes($person, $message !== SurveyMessage::Invitation, $invitation->invited_via, $message->template($mode));
    }

    public function handle(): void
    {
        $application = Application::query()->find($this->applicationId);

        if ($application === null) {
            return;
        }

        // Closed, or past its last day: a link would only open on «cerrada». A blocked company, or one without the module,
        // sends nothing either; who was waiting is marked failed, so a reminder reaches them once it is back.
        if ($application->status !== ApplicationStatus::Open || SurveyClock::hasClosed($application->closes_on) || resolve(SendingStop::class)->reason() !== null) {
            $this->failed(null);

            return;
        }

        $survey = Survey::query()->findOrFail($application->survey_id);
        $waiting = $this->waiting()->get();
        $people = resolve(Roster::class)->findMany(array_values($waiting->map(fn (Invitation $invitation): string => $invitation->employee_id)->all()));
        $composer = resolve(InvitationComposer::class);
        $skippedReminders = 0;

        $sentTo = [];

        // Whoever got a link is told to Notifications on every way out: the end, a wait for the next minute, or a send that fails
        // midway (a retry skips who is already sent, so they would never be told otherwise).
        try {
            foreach ($waiting as $invitation) {
                $person = $people[$invitation->employee_id] ?? null;
                $reminder = $invitation->invited_at !== null;
                $routes = $person === null ? [] : self::routes($person, $invitation, $this->message, $survey->mode);

                if ($person === null || $routes === []) {
                    // A reminder has nobody to go to when the person, invited by mail, is now reached only by WhatsApp: they hold
                    // their link.
                    if ($person !== null && $reminder && SurveyInvitation::channel($person, false) !== null) {
                        $invitation->update(['invitation_status' => InvitationStatus::Sent]);
                        $skippedReminders++;

                        continue;
                    }

                    $invitation->update(['invitation_status' => InvitationStatus::Unreachable]);

                    continue;
                }

                // Counted first and then compared, in one atomic step, so workers sending at once never pass the limit together.
                // Only mail is capped here (the provider's per-minute limit); WhatsApp has its own limiter in its queue.
                if (isset($routes['mail']) && RateLimiter::hit(self::LIMITER) > config()->integer('campaigns.invitations_per_minute')) {
                    $this->release(RateLimiter::availableIn(self::LIMITER));

                    return;
                }

                // The hash and the channel first, the rest once the message left: a retry after a failed send is still the invitation,
                // with the same link. The channel is written before, so a WhatsApp failure that falls back to mail while this one runs
                // (its listener sets mail and rotates the link) is never written over. A first send writes the channel it goes out by
                // now (an attempt that died may have written another); a reminder does not change how the invitation went out.
                $token = $invitation->surveyToken();
                $invitation->update(['token_hash' => Invitation::hashToken($token), 'invited_via' => $reminder ? ($invitation->invited_via ?? array_key_first($routes)) : array_key_first($routes)]);
                Notification::routes($routes)->notify($composer->compose($invitation, $application, $survey, $person, $token, $this->message->for($reminder)));
                $invitation->update(['invited_at' => $invitation->invited_at ?? now(), 'invitation_status' => InvitationStatus::Sent]);
                $sentTo[] = $invitation->employee_id;
            }
        } finally {
            if ($sentTo !== []) {
                event(new SurveyInvitationsSent($application->tenant_id, $application->id, $sentTo));
            }
        }

        Log::info('surveys.invitations_sent', ['application_id' => $application->id, 'sent' => count($sentTo), 'skipped_reminders' => $skippedReminders]);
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
     * Who of this block is still waiting in this job's batch, always in the same order, so a release resumes where it stopped.
     *
     * @return Builder<Invitation>
     */
    private function waiting(): Builder
    {
        return Invitation::query()
            ->whereKey($this->invitationIds)
            ->where('cancelled', false)
            ->where('invitation_status', InvitationStatus::Queued)
            ->where('invitation_batch', $this->invitationBatch)
            ->orderBy('id');
    }
}
