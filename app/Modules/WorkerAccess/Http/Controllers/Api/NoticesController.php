<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Controllers\Api;

use App\Modules\WorkerAccess\Http\Requests\UpdateNoticePreferencesRequest;
use App\Modules\WorkerAccess\Support\AppSession;
use App\Modules\WorkerAccess\Support\NoticePreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * «Mis avisos» in the app (contract docs/api/firmas.md §3), as in the portal (NoticePreferences): reading takes the session,
 * saving a recent proof, and both give back what the person reads.
 */
final readonly class NoticesController
{
    public function __construct(private NoticePreferences $preferences) {}

    public function show(Request $request): JsonResponse
    {
        return self::json($this->preferences->of(AppSession::of($request)->identity));
    }

    public function update(UpdateNoticePreferencesRequest $request): JsonResponse
    {
        $identity = AppSession::of($request)->identity;
        $this->preferences->save($identity, $request->muted());

        return self::json($this->preferences->of($identity));
    }

    /** @param  array<string, mixed>  $body */
    private static function json(array $body): JsonResponse
    {
        return response()->json($body)->header('Cache-Control', 'no-store, private');
    }
}
