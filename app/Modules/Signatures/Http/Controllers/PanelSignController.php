<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Controllers;

use App\Models\User;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\ActaPrint;
use App\Modules\Signatures\Support\SignPages;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * An account signs a document in the panel (the Comisión, whoever declares): read it, draw the signature, confirm with the
 * account's passkey. An account without one is sent to create it in Seguridad: a password is not a signature. Signed, the
 * same page shows the acta's date, method and folio.
 */
final readonly class PanelSignController
{
    /** The acta printed: the account's own, or any of the module's with its permission (RH, the Comisión). Audited. */
    public function print(mixed $tenant, string $acta, ActaPrint $print, #[CurrentUser] User $user): View
    {
        $found = Signature::query()->find($acta) ?? abort(404);
        abort_unless($found->signer_user_id === $user->id || Gate::allows(SignPages::source($found->kind)->ability()), 403);

        return $print->view($found, $user);
    }
}
