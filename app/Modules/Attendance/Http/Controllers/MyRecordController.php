<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Support\MyRecord;
use App\Modules\WorkerAccess\Contracts\WorkerSignIn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * «Descargar mi registro» of «Mi semana»: the person downloads their own record as a PDF (MyRecord). Only with a session
 * opened with their key, as their week; a period it does not offer is a 404. Kept by no cache.
 */
final readonly class MyRecordController
{
    public function __invoke(Request $request, WorkerSignIn $signIn, MyRecord $record): Response
    {
        $person = $signIn->withKey() ?? abort(403);
        $period = $request->query('period');

        if (! in_array($period, MyRecord::PERIODS, true)) {
            abort(404);
        }

        $file = $record->render($person->employeeId, $period) ?? abort(403);
        Log::info('attendance.my_record_downloaded', ['employee_id' => $person->employeeId, 'period' => $period, 'centers' => $file['centers']]);

        return response($file['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename={$file['filename']}",
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
