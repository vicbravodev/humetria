<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Requests;

use App\Models\User;
use App\Modules\Signatures\Data\Signer;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Signing a document in the panel with the account's key: the account of the session, a member of the company (ResolveTenant
 * already closed the company to anyone else). Which documents it may sign is the module's to say (`SignableSource::find`).
 */
final class PanelSignRequest extends FormRequest
{
    use SignsDocument;

    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    public function account(): User
    {
        $user = $this->user();

        return $user instanceof User ? $user : abort(404);
    }

    public function signer(): Signer
    {
        return Signer::account($this->account()->id);
    }
}
