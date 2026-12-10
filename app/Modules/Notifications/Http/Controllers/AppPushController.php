<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers;

use App\Modules\Notifications\Actions\ForgetAppPushTokens;
use App\Modules\Notifications\Actions\StoreAppPushToken;
use App\Modules\Notifications\Http\Requests\StoreAppPushTokenRequest;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use App\Modules\WorkerAccess\Data\WorkerAppSigner;
use Illuminate\Http\Response;
use LogicException;

/**
 * The installed app allows the notices or gives them up (contract docs/api/avisos.md), with the app's session as the only
 * credential: whose the token is, and which phone, always come from the session, never from the body.
 */
final readonly class AppPushController
{
    public function __construct(private WorkerApp $app) {}

    public function store(StoreAppPushTokenRequest $request, StoreAppPushToken $store): Response
    {
        $phone = $this->phone();
        $store->handle($phone->employeeId, $phone->credentialId, $request->platform(), $request->token());

        return response()->noContent();
    }

    /** 204 whether or not it had one: it only touches the token of this phone. */
    public function destroy(ForgetAppPushTokens $forget): Response
    {
        $phone = $this->phone();
        $forget->handle($phone->employeeId, $phone->credentialId, 'unsubscribed');

        return response()->noContent();
    }

    private function phone(): WorkerAppSigner
    {
        return $this->app->current() ?? throw new LogicException('This route takes no session of the app.');
    }
}
