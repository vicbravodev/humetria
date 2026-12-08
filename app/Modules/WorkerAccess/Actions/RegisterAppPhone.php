<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Actions;

use App\Actions\RecordAudit;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Enums\KeyKind;
use App\Modules\WorkerAccess\Enums\LinkKind;
use App\Modules\WorkerAccess\Enums\PhonePlatform;
use App\Modules\WorkerAccess\Exceptions\WorkerApiError;
use App\Modules\WorkerAccess\Models\WorkerAccessLink;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Notifications\AppPhoneRegistered;
use App\Modules\WorkerAccess\Support\AppRegistration;
use App\Modules\WorkerAccess\Support\AppSessions;
use App\Modules\WorkerAccess\Support\NotMeLink;
use App\Modules\WorkerAccess\Support\PortalPeople;
use App\Modules\WorkerAccess\Support\StoreReview;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * Registers the phone of the app with an invitation RH issued (criterio 5.1): it spends the invitation, revokes the phone the
 * person had (one in use; the stores' reviewer keeps theirs) and saves the new key, all or nothing. The person is told by
 * email, with «No fui yo». Null, changing nothing, when the invitation can no longer be spent.
 * The session opens inside the same transaction: if it cannot, the invitation stays pending.
 */
final readonly class RegisterAppPhone
{
    public function __construct(private PortalPeople $people, private Companies $companies, private RecordAudit $audit) {}

    /**
     * @param  string  $publicKey  base64url SPKI of the phone's P-256 key
     *
     * @throws WorkerApiError `invalid_request` when the app's id of the phone is already saved; the invitation stays pending
     * @throws InvalidArgumentException for a link the person asked for
     */
    public function handle(WorkerAccessLink $link, string $deviceKeyId, string $publicKey, PhonePlatform $platform, string $label): ?AppRegistration
    {
        if ($link->kind !== LinkKind::Issued) {
            throw new InvalidArgumentException('Only an invitation RH issued registers a phone.');
        }

        try {
            $registered = DB::transaction(function () use ($link, $deviceKeyId, $publicKey, $platform, $label): ?array {
                // Locked on the person: two invitations spent at once leave one phone in use.
                DB::select('select pg_advisory_xact_lock(hashtext(?))', ["worker_credentials:{$link->employee_id}"]);

                if (! $link->spend()) {
                    return null;
                }

                $now = CarbonImmutable::now();
                // The stores' reviewer keeps every phone: a review runs on several at once (StoreReview).
                $replaced = StoreReview::isReviewer($link->employee_id) ? 0 : WorkerCredential::query()->where('employee_id', $link->employee_id)->where('kind', KeyKind::Device)->whereNull('revoked_at')
                    ->update(['revoked_at' => $now, 'revoked_reason' => 'replaced']);
                $key = WorkerCredential::query()->create([
                    'tenant_id' => $link->tenant_id,
                    'employee_id' => $link->employee_id,
                    'kind' => KeyKind::Device,
                    'platform' => $platform,
                    'credential_id' => "device:{$deviceKeyId}",
                    'public_key' => $publicKey,
                    'sign_count' => 0,
                    'backup_eligible' => false,
                    'backup_state' => false,
                    'label' => $label,
                    'registered_via' => 'issued_link',
                    'registered_at' => $now,
                ]);
                $context = ['employee_id' => $link->employee_id, 'phones_replaced' => $replaced];
                $this->audit->handle('worker_access.app_phone_registered', $key, $context);

                return [new AppRegistration($key, AppSessions::open($key)), $context];
            });
        } catch (UniqueConstraintViolationException) {
            throw new WorkerApiError('invalid_request', 422);
        }

        if ($registered === null) {
            return null;
        }

        [$registration, $context] = $registered;
        $key = $registration->key;
        Log::info('worker_access.app_phone_registered', ['key_id' => $key->id, ...$context]);
        // The phone is registered: an email that cannot be queued is reported, never failed back to the person.
        rescue(fn () => $this->tell($key));

        return $registration;
    }

    private function tell(WorkerCredential $key): void
    {
        $person = $this->people->find($key->employee_id);

        if ($person?->email === null) {
            return;
        }

        $company = $this->companies->current();
        Notification::route('mail', $person->email)->notify(new AppPhoneRegistered($key->label, $key->registered_at, $person->name, $company, NotMeLink::for($company, $key->id)));
    }
}
