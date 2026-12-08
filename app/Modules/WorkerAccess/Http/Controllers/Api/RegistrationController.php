<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Controllers\Api;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Actions\RegisterAppPhone;
use App\Modules\WorkerAccess\Enums\PhonePlatform;
use App\Modules\WorkerAccess\Exceptions\WorkerApiError;
use App\Modules\WorkerAccess\Http\Requests\Api\RegisterPhoneRequest;
use App\Modules\WorkerAccess\Support\AppChallenges;
use App\Modules\WorkerAccess\Support\AppCompany;
use App\Modules\WorkerAccess\Support\AppInvitations;
use App\Modules\WorkerAccess\Support\AppPerson;
use App\Modules\WorkerAccess\Support\DeviceKeyCrypto;
use App\Modules\WorkerAccess\Support\PortalPeople;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/** Registers the phone of the app with RH's invitation, after the phone proved it holds the key it sends. */
final readonly class RegistrationController
{
    public function __construct(private AppInvitations $invitations, private AppChallenges $challenges, private RegisterAppPhone $register, private Companies $companies, private PortalPeople $people) {}

    public function store(RegisterPhoneRequest $request): JsonResponse
    {
        $link = $this->invitations->find($request->string('token')->toString()) ?? throw new WorkerApiError('invitation_unusable', 410);
        $challenge = $this->challenges->take("register:{$link->id}", $request->string('challenge')->toString()) ?? throw new WorkerApiError('challenge_expired', 422);
        $publicKey = $request->string('publicKey')->toString();
        $key = DeviceKeyCrypto::publicKeyFrom($publicKey) ?? throw new WorkerApiError('public_key_invalid', 422);

        if (! DeviceKeyCrypto::verifies($key, "register:{$challenge}", $request->string('signature')->toString())) {
            throw new WorkerApiError('signature_invalid', 422);
        }

        $deviceKeyId = Str::lower($request->string('deviceKeyId')->toString());
        $registered = $this->register->handle($link, $deviceKeyId, $publicKey, PhonePlatform::from($request->string('device.platform')->toString()), $request->string('device.label')->toString())
            ?? throw new WorkerApiError('invitation_unusable', 410);
        $person = $this->people->find($link->employee_id) ?? throw new WorkerApiError('invitation_unusable', 410);

        return response()->json([
            'company' => AppCompany::of($this->companies->current()),
            'person' => AppPerson::of($person->name),
            'deviceKeyId' => $deviceKeyId,
            'session' => $registered->session,
        ], 201);
    }
}
