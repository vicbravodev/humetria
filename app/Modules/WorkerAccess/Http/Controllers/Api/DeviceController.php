<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Controllers\Api;

use App\Modules\WorkerAccess\Actions\RemoveAppPhone;
use App\Modules\WorkerAccess\Support\AppSession;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The phone of the session. */
final class DeviceController
{
    public function destroy(Request $request, RemoveAppPhone $remove): Response
    {
        $remove->handle(AppSession::of($request)->keyId);

        return response()->noContent();
    }
}
