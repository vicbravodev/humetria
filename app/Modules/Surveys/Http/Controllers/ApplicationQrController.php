<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Http\Requests\ApplicationQrRequest;
use App\Modules\Surveys\Support\QrCode;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;

/** The QR of an open link that launched, to print or show: the exact address people answer at. Kept from the browser's cache. */
final class ApplicationQrController extends Controller
{
    public function __invoke(ApplicationQrRequest $request, mixed $tenant, string $survey, string $application, QrCode $qr): Response
    {
        $found = $request->survey()->applications()->where('entry', EntryChannel::OpenLink)->findOrFail($application);
        // A draft has no token yet.
        $token = Crypt::decryptString($found->public_token_encrypted ?? abort(404));

        return response($qr->svg(route('surveys.open.show', $token)), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'no-store, private']);
    }
}
