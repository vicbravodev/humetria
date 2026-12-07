<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Requests;

use App\Modules\Signatures\Data\Signer;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Signing a document in the person's pages with their key. There is no account to ask: RequireWorkerSession already sent a
 * visitor to enter, and which documents the person signs is the module's to say (`SignableSource::find`).
 */
final class PortalSignRequest extends FormRequest
{
    use SignsDocument;

    public function authorize(): bool
    {
        return true;
    }

    public function person(): WorkerIdentity
    {
        return resolve(WorkerSession::class)->current() ?? abort(404);
    }

    public function signer(): Signer
    {
        return Signer::person($this->person()->employeeId);
    }
}
