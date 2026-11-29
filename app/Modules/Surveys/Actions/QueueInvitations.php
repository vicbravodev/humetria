<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Modules\Billing\Contracts\MailQuota;
use App\Modules\Billing\Contracts\WhatsAppQuota;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Surveys\Enums\InvitationStatus;
use App\Modules\Surveys\Jobs\SendInvitations;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Notifications\SurveyInvitation;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Leaves to the queue the links of whoever of an open application has not answered and was not cancelled: those reached by
 * mail or WhatsApp wait in a new batch of jobs, one per block of people, dispatched once the surrounding transaction commits;
 * those no channel reaches, and with no link from before, are marked so. Each channel is held from the company's monthly quota
 * first (all or none): what does not fit sends nothing and, unless it `$mustFit`, is marked failed instead of refused, while the
 * other channel still goes out. The request that does it sends nothing. Whoever already holds a link keeps it: a reminder sends
 * the same one, and never through WhatsApp.
 */
final readonly class QueueInvitations
{
    public const int BLOCK = 50; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private Roster $roster, private MailQuota $mail, private WhatsAppQuota $whatsApp) {}

    /**
     * @return int how many links were queued.
     *
     * @throws \App\Modules\Billing\Exceptions\MailQuotaExceeded when `$mustFit` and the mail does not fit.
     * @throws \App\Modules\Billing\Exceptions\WhatsAppQuotaExceeded when `$mustFit` and the WhatsApp messages do not fit.
     */
    public function handle(Application $application, bool $mustFit = true): int
    {
        $invitations = Invitation::query()->where('application_id', $application->id)->where('answered', false)->where('cancelled', false)->get(['id', 'employee_id', 'token_hash', 'invited_at']);
        $people = $this->roster->findMany(array_values($invitations->map(fn (Invitation $invitation): string => $invitation->employee_id)->all()));
        $channels = $invitations->mapWithKeys(fn (Invitation $invitation): array => [$invitation->id => isset($people[$invitation->employee_id]) ? SurveyInvitation::channel($people[$invitation->employee_id], $invitation->invited_at !== null) : null]);

        // Who already holds a link keeps it: it works again as soon as they are reached.
        $unreached = $invitations->filter(fn (Invitation $invitation): bool => $channels[$invitation->id] === null && $invitation->token_hash === null);
        $byWhatsApp = $channels->filter(fn (?string $channel): bool => $channel === 'whatsapp')->count();
        $ids = [];

        // Held before anything is marked or queued: if they do not all fit, nothing goes out and the person is told how many are missing.
        foreach (['mail' => $this->mail, 'whatsapp' => $this->whatsApp] as $channel => $quota) {
            $reached = $invitations->filter(fn (Invitation $invitation): bool => $channels[$invitation->id] === $channel);

            if ($mustFit) {
                $quota->reserve($reached->count());
            } elseif (! $quota->tryReserve($reached->count())) {
                $failed = Invitation::query()->whereKey($reached->modelKeys())->update(['invitation_status' => InvitationStatus::Failed, 'invitation_batch' => null]);
                Log::warning('surveys.invitations_failed', ['application_id' => $application->id, 'failed' => $failed, 'reason' => "{$channel}_quota"]);

                continue;
            }

            $ids = [...$ids, ...array_map(strval(...), $reached->modelKeys())];
        }

        if ($unreached->isNotEmpty()) {
            Invitation::query()->whereKey($unreached->modelKeys())->update(['invitation_status' => InvitationStatus::Unreachable, 'invitation_batch' => null]);
        }

        Log::info('surveys.invitations_queued', ['application_id' => $application->id, 'queued' => count($ids), 'unreachable' => $unreached->count(), 'by_whatsapp' => $byWhatsApp]);

        if ($ids === []) {
            return 0;
        }

        $batch = (string) Str::uuid();
        Invitation::query()->whereKey($ids)->update(['invitation_status' => InvitationStatus::Queued, 'invitation_batch' => $batch]);
        $jobs = array_map(fn (array $block): SendInvitations => new SendInvitations($application->id, $batch, $block), array_chunk($ids, self::BLOCK));

        DB::afterCommit(fn () => Bus::batch($jobs)->name("surveys-invitations:{$application->id}")->allowFailures()->dispatch());

        return count($ids);
    }
}
