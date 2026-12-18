<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Log;

/**
 * The company's employer registration with the IMSS (Disposiciones de la STPS, Cuarta II), the one its work centers use
 * unless they have their own; null takes it away. Already written as a letter and ten digits: the database refuses any other.
 */
final readonly class SetEmployerRegistration
{
    public function handle(Tenant $tenant, ?string $registration): void
    {
        if ($tenant->employer_registration === $registration) {
            return;
        }

        $tenant->employer_registration = $registration;
        $tenant->save();

        Log::info('tenant.employer_registration_changed', ['tenant_id' => $tenant->id]);
    }
}
