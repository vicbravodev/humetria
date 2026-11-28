<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use App\Modules\Onboarding\Models\DocumentRequirement;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The documents a company asks of every new person. The first time it is needed the catalog gets the usual ones (design
 * §7); after that it is the company's: a default it renamed, archived or deleted never comes back.
 */
final readonly class RequirementCatalog
{
    /** The usual ones, in order, with whether they are required: the Infonavit notice only applies to whoever has a credit. */
    private const array DEFAULTS = [
        'Identificación oficial (INE)' => true,
        'CURP' => true,
        'Constancia de situación fiscal' => true,
        'Número de seguridad social (NSS)' => true,
        'Comprobante de domicilio' => true,
        'Acta de nacimiento' => true,
        'Cuenta para nómina' => true,
        'Aviso de retención Infonavit' => false,
    ];

    /** Seeds the catalog of the current company when it has never had one. Two first times at once: the unique name keeps one of each. */
    public function ensure(string $tenantId): void
    {
        if (DocumentRequirement::query()->exists()) {
            return;
        }

        $now = now();
        $rows = [];

        foreach (array_keys(self::DEFAULTS) as $position => $name) {
            $rows[] = ['id' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'name' => $name, 'required' => self::DEFAULTS[$name], 'position' => $position, 'created_at' => $now, 'updated_at' => $now];
        }

        if (DocumentRequirement::query()->insertOrIgnore($rows) > 0) {
            Log::info('onboarding.requirements_seeded');
        }
    }
}
