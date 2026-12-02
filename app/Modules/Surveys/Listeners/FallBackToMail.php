<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Listeners;

use App\Modules\Billing\Contracts\MailQuota;
use App\Modules\Messaging\Contracts\ChannelPicker;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Messaging\Events\WhatsAppMessageFailed;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\InvitationStatus;
use App\Modules\Surveys\Enums\SurveyMessage;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\InvitationComposer;
use App\Modules\Surveys\Support\SendingStop;
use App\Modules\Surveys\Support\SurveyClock;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * When WhatsApp fails for good the person gets their link by mail, if the application still takes answers, the company may send,
 * has mail on, the person has an address and there is mail quota. The link is rotated first, so the one that went by WhatsApp
 * stops working and nobody has two live links for one invitation. Rotation, quota and channel are one transaction; the mail goes
 * out after it commits. As in the climate surveys.
 */
final class FallBackToMail implements ShouldQueue
{
    private const array TYPES = [InvitationReference::SURVEY_INVITATION_ANONYMOUS, InvitationReference::SURVEY_INVITATION_IDENTIFIED]; // @pest-mutate-ignore: RemoveArrayItem

    /** The templates of the messages that resend a link the person already holds. */
    private const array KEPT_LINK = ['custom_survey_reminder_anonymous_v1', 'custom_survey_reminder_identified_v1', 'custom_survey_extended_v1'];

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function handle(WhatsAppMessageFailed $event): void
    {
        if (! self::ours($event)) {
            return;
        }

        // A reminder, or the news of a later last day, by WhatsApp went to someone the invitation reached there: they still hold
        // that link, which a rotation would kill for a second mail.
        if (in_array($event->invitation->template, self::KEPT_LINK, true)) {
            Log::info('surveys.fallback_unneeded', ['invitation_id' => $event->invitation->id]);

            return;
        }

        resolve(Companies::class)->enter($event->tenantId);

        $invitation = Invitation::query()->with('application')->find($event->invitation->id);
        $application = $invitation?->application;

        if ($invitation === null || $application === null || $invitation->answered || $invitation->cancelled
            || $application->status !== ApplicationStatus::Open || SurveyClock::hasClosed($application->closes_on) || resolve(SendingStop::class)->reason() !== null) {
            $this->unavailable($event);

            return;
        }

        // The mail already carries this very link (the demo sends by mail and WhatsApp at once): rotating it would kill the link in
        // their inbox for a second mail. A real company never has mail first with a WhatsApp message out for the same invitation.
        if ($invitation->invited_via === 'mail' && $invitation->token_version === 0) {
            Log::info('surveys.fallback_unneeded', ['invitation_id' => $invitation->id]);

            return;
        }

        $person = resolve(Roster::class)->find($invitation->employee_id);
        // Mail only: the person's mobile is what just failed, so the picker is asked without it.
        $mail = $person === null || ! $person->active ? [] : resolve(ChannelPicker::class)->route($person->email, null);

        if ($person === null || ! isset($mail['mail'])) {
            $this->unavailable($event);

            return;
        }

        // A retry of the queue (the mail failed after this already held, rotated and marked): the state says it was done, so it
        // reuses the link and the hold instead of taking another of each, and never rotates twice.
        $done = $invitation->invited_via === 'mail' && $invitation->token_version > 0;

        // The hold goes first: if the mail does not fit nothing was written, and the person keeps the link that went by WhatsApp.
        $token = $done ? $invitation->surveyToken() : DB::transaction(function () use ($invitation): ?string {
            if (! resolve(MailQuota::class)->tryReserve(1)) {
                return null;
            }

            $token = $invitation->rotateToken();
            $invitation->update(['invited_via' => 'mail']);

            return $token;
        });

        if ($token === null) {
            Log::info('surveys.fallback_without_quota', ['invitation_id' => $invitation->id]);

            return;
        }

        $survey = Survey::query()->findOrFail($application->survey_id);
        Notification::routes(['mail' => $mail['mail']])->notify(resolve(InvitationComposer::class)->compose($invitation, $application, $survey, $person, $token, SurveyMessage::Invitation));
        Log::info('surveys.fallback_sent', ['invitation_id' => $invitation->id, 'cause' => $event->cause->value]);
    }

    /** The tries ran out and the mail never went out: the person is left as failed, which RH sees and reaches with a reminder. */
    public function failed(WhatsAppMessageFailed $event, Throwable $exception): void
    {
        if (! self::ours($event)) {
            return;
        }

        resolve(Companies::class)->enter($event->tenantId);
        Invitation::query()->whereKey($event->invitation->id)->update(['invitation_status' => InvitationStatus::Failed]);

        // The class only: a mail error's message can carry the address.
        Log::warning('surveys.fallback_failed', ['invitation_id' => $event->invitation->id, 'exception' => $exception::class]);
    }

    private static function ours(WhatsAppMessageFailed $event): bool
    {
        return $event->fallsBackToMail() && in_array($event->invitation->type, self::TYPES, true);
    }

    private function unavailable(WhatsAppMessageFailed $event): void
    {
        Log::info('surveys.fallback_unavailable', ['invitation_id' => $event->invitation->id, 'cause' => $event->cause->value]);
    }
}
